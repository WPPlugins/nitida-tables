/* Nitida Tables: admin UI (list, settings and the spreadsheet-style table editor). No dependencies except wp.i18n. */
(function () {
	'use strict';

	var i18n = (window.wp && window.wp.i18n) || {};
	var __ = i18n.__ || function (s) { return s; };
	var _n = i18n._n || function (a, b, n) { return n === 1 ? a : b; };
	var sprintf = i18n.sprintf || function (f) {
		var args = Array.prototype.slice.call(arguments, 1), i = 0;
		return String(f).replace(/%(\d+\$)?[ds]/g, function (m, pos) { return pos ? args[parseInt(pos, 10) - 1] : args[i++]; });
	};

	var C = window.nitidaTablesAdmin || {};
	var TYPES = ['auto', 'text', 'number', 'date', 'link', 'key', 'image', 'button'];
	var SHOWS = ['all', 'wide', 'phone'];

	function q(s, r) { return (r || document).querySelector(s); }
	function qa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
	function h(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text != null) { e.textContent = text; }
		return e;
	}

	function typeLabel(t) {
		switch (t) {
			case 'text': return __('Text', 'nitida-tables');
			case 'number': return __('Number', 'nitida-tables');
			case 'date': return __('Date', 'nitida-tables');
			case 'link': return __('Link', 'nitida-tables');
			case 'key': return __('Key value', 'nitida-tables');
			case 'image': return __('Image', 'nitida-tables');
			case 'button': return __('Button', 'nitida-tables');
			default: return __('Auto', 'nitida-tables');
		}
	}

	function showLabel(t) {
		switch (t) {
			case 'wide': return __('Table only', 'nitida-tables');
			case 'phone': return __('Phone cards only', 'nitida-tables');
			default: return __('Table and phone cards', 'nitida-tables');
		}
	}

	/* ---------------------------------------------------------------- shared: copy, confirm */

	function copyText(text, btn) {
		var done = function () {
			if (!btn) { return; }
			var old = btn.getAttribute('data-label') || btn.textContent;
			btn.setAttribute('data-label', old);
			btn.textContent = __('Copied', 'nitida-tables');
			setTimeout(function () { btn.textContent = old; }, 1200);
		};
		function fallback() {
			var ta = h('textarea');
			ta.value = text;
			ta.setAttribute('aria-hidden', 'true');
			ta.className = 'tt-offscreen';
			document.body.appendChild(ta);
			ta.select();
			try { document.execCommand('copy'); } catch (e) { /* ignore */ }
			document.body.removeChild(ta);
			done();
		}
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, fallback);
		} else { fallback(); }
	}

	document.addEventListener('click', function (e) {
		var t = e.target;
		if (!t || !t.closest) { return; }
		var b = t.closest('[data-tt-copy]');
		if (b) {
			e.preventDefault();
			copyText(b.getAttribute('data-tt-copy'), b);
			return;
		}
		var a = t.closest('[data-tt-confirm]');
		if (a && !window.confirm(a.getAttribute('data-tt-confirm'))) { e.preventDefault(); }
	});

	/* ---------------------------------------------------------------- settings screen */

	var darkField = q('#tt-dark-selector-field');
	if (darkField) {
		var syncDark = function () {
			var on = q('input[name="dark_mode"]:checked');
			darkField.hidden = !(on && on.value === 'selector');
		};
		qa('input[name="dark_mode"]').forEach(function (r) { r.addEventListener('change', syncDark); });
		syncDark();
	}

	/* ---------------------------------------------------------------- editor */

	var root = q('#tt-editor');
	if (root && C.table) { initEditor(root, C.table); }

	function colLabel(i) {
		var s = '';
		i = i + 1;
		while (i > 0) {
			var m = (i - 1) % 26;
			s = String.fromCharCode(65 + m) + s;
			i = Math.floor((i - 1) / 26);
		}
		return s;
	}

	/* ---------------------------------------------------------------- paste box (Add new, Import) */

	[].forEach.call(document.querySelectorAll('[data-tt-paste]'), function (box) {
		var ta = box.querySelector('textarea'), hidden = box.querySelector('input[name="tt_html"]'), status = box.querySelector('.tt-paste-status');
		if (!ta || !hidden) { return; }
		ta.addEventListener('paste', function (e) {
			var cd = e.clipboardData || window.clipboardData, html = (cd.getData && cd.getData('text/html')) || '';
			if (!/<table[\s>]/i.test(html)) { hidden.value = ''; if (status) { status.textContent = ''; } return; }
			e.preventDefault();
			var doc = new DOMParser().parseFromString(html, 'text/html'), tbl = doc.querySelector('table');
			var rows = tbl ? tbl.rows.length : 0, cols = 0, links = tbl ? tbl.querySelectorAll('a[href]').length : 0;
			if (tbl) { [].forEach.call(tbl.rows, function (r) { var n = 0; [].forEach.call(r.cells, function (c) { n += Math.max(1, +c.colSpan || 1); }); cols = Math.max(cols, n); }); }
			hidden.value = html;
			ta.value = cd.getData('text/plain') || cd.getData('text') || '';
			if (status) {
				status.textContent = sprintf(__('Table detected: %1$d rows, %2$d columns. Links, bold and italic text and line breaks are kept.', 'nitida-tables'), rows, cols)
					+ (links ? ' ' + sprintf(_n('%d link found.', '%d links found.', links, 'nitida-tables'), links) : '');
				status.classList.add('is-ok');
			}
		});
		// Typing over the pasted text means the user wants that text, not the copied table.
		ta.addEventListener('input', function (e) {
			if (e.inputType && e.inputType.indexOf('insertFromPaste') === 0) { return; }
			if (hidden.value) { hidden.value = ''; if (status) { status.textContent = ''; status.classList.remove('is-ok'); } }
		});
	});

	/** Parses tab-separated text (Excel and Sheets clipboard), including quoted multi-line cells. */
	function parseTSV(text) {
		var rows = [], row = [], cell = '', inq = false, i, ch;
		text = text.replace(/\r\n?/g, '\n');
		for (i = 0; i < text.length; i++) {
			ch = text.charAt(i);
			if (inq) {
				if (ch === '"') {
					if (text.charAt(i + 1) === '"') { cell += '"'; i++; } else { inq = false; }
				} else { cell += ch; }
			} else if (ch === '"' && cell === '') {
				inq = true;
			} else if (ch === '\t') {
				row.push(cell); cell = '';
			} else if (ch === '\n') {
				row.push(cell); rows.push(row); row = []; cell = '';
			} else { cell += ch; }
		}
		row.push(cell);
		rows.push(row);
		if (rows.length > 1) {
			var l = rows[rows.length - 1];
			if (l.length === 1 && l[0] === '') { rows.pop(); }
		}
		return rows;
	}

	function escHtml(s) {
		return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
	}
	function escAttr(s) {
		return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
	}

	function initEditor(root, T) {
		var host = q('#tt-grid', root);
		var menu = q('#tt-menu', root);
		var statusEl = q('#tt-status', root);
		var saveBtn = q('#tt-save', root);
		var undoBtn = q('#tt-undo', root);
		var redoBtn = q('#tt-redo', root);
		var banner = q('#tt-banner', root);
		var pop = q('#tt-linkpop', root);
		var linkBtn = q('#tt-link-btn', root);

		var S = {
			name: T.name || '',
			description: T.description || '',
			data: T.data.map(function (r) { return r.map(function (x) { return x == null ? '' : String(x); }); }),
			vis: {
				rows: (T.visibility && T.visibility.rows ? T.visibility.rows : []).slice(),
				columns: (T.visibility && T.visibility.columns ? T.visibility.columns : []).slice()
			},
			options: {},
			modified: T.modified
		};
		var k;
		for (k in (T.options || {})) { if (Object.prototype.hasOwnProperty.call(T.options, k)) { S.options[k] = T.options[k]; } }
		S.options.column_types = Array.isArray(S.options.column_types) ? S.options.column_types.slice() : [];
		S.options.column_show = Array.isArray(S.options.column_show) ? S.options.column_show.slice() : [];

		var undo = [], redo = [];
		var committed = '';
		var typing = false, typingTimer = null;
		var dirty = false, version = 0, saving = false, conflict = false;
		var cur = null;       // last focused cell {r, c}
		var sel = null;       // last selection {r, c, start, end}
		var menuBtn = null;   // button that opened the menu
		var rng = null;       // cell range {ar, ac, fr, fc}: anchor and focus corner (multi-cell selection)
		var dragA = null;     // cell where a mouse drag started
		var mergeBtn = q('#tt-merge-btn', root);
		var unmergeBtn = q('#tt-unmerge-btn', root);

		/* ---- model ---- */

		/** Makes the grid rectangular and keeps visibility and column_types the same length as the data. */
		function fixModel() {
			var rows = S.data.length, cols = 1, r, c;
			for (r = 0; r < rows; r++) { if (S.data[r].length > cols) { cols = S.data[r].length; } }
			for (r = 0; r < rows; r++) { while (S.data[r].length < cols) { S.data[r].push(''); } }
			[['rows', rows], ['columns', cols]].forEach(function (p) {
				var a = S.vis[p[0]], n = p[1];
				for (c = 0; c < n; c++) { a[c] = (a[c] === 0) ? 0 : 1; }
				a.length = n;
			});
			var ct = S.options.column_types;
			for (c = 0; c < cols; c++) { ct[c] = TYPES.indexOf(ct[c]) !== -1 ? ct[c] : 'auto'; }
			ct.length = cols;
			var cs = S.options.column_show;
			for (c = 0; c < cols; c++) { cs[c] = SHOWS.indexOf(cs[c]) !== -1 ? cs[c] : 'all'; }
			cs.length = cols;
		}
		function snap() { return JSON.stringify({ d: S.data, v: S.vis, t: S.options.column_types, s: S.options.column_show }); }
		function restore(s) {
			var o = JSON.parse(s);
			S.data = o.d; S.vis = o.v; S.options.column_types = o.t || []; S.options.column_show = o.s || [];
			fixModel();
		}
		function blankRow() {
			var a = [], i, n = S.data[0].length;
			for (i = 0; i < n; i++) { a.push(''); }
			return a;
		}

		function endTyping() {
			if (typingTimer) { clearTimeout(typingTimer); typingTimer = null; }
			if (typing) { typing = false; committed = snap(); }
		}
		function pushUndo(s) {
			undo.push(s);
			if (undo.length > 50) { undo.shift(); }
			redo = [];
			updateUndoButtons();
		}
		function updateUndoButtons() {
			undoBtn.disabled = !undo.length;
			redoBtn.disabled = !redo.length;
		}
		function doUndo() {
			endTyping();
			if (!undo.length) { return; }
			redo.push(snap());
			restore(undo.pop());
			committed = snap();
			markDirty();
			render(cur);
			updateUndoButtons();
		}
		function doRedo() {
			endTyping();
			if (!redo.length) { return; }
			undo.push(snap());
			restore(redo.pop());
			committed = snap();
			markDirty();
			render(cur);
			updateUndoButtons();
		}

		/** Structural change: pushes the previous state on the undo stack, applies the change and redraws. */
		function mutate(fn, focus) {
			endTyping();
			pushUndo(snap());
			fn();
			fixModel();
			committed = snap();
			markDirty();
			render(focus || cur);
		}

		/* ---- structural operations ---- */

		function insertRow(at, rowData, visVal) {
			S.data.splice(at, 0, rowData || blankRow());
			S.vis.rows.splice(at, 0, visVal === 0 ? 0 : 1);
		}
		function deleteRow(r) {
			if (S.data.length <= 1) { S.data[0] = blankRow(); return; }
			S.data.splice(r, 1);
			S.vis.rows.splice(r, 1);
		}
		function moveRow(r, d) {
			var t = r + d;
			if (t < 0 || t >= S.data.length) { return; }
			var a = S.data[r]; S.data[r] = S.data[t]; S.data[t] = a;
			var v = S.vis.rows[r]; S.vis.rows[r] = S.vis.rows[t]; S.vis.rows[t] = v;
		}
		function insertCol(at, visVal, type, show) {
			S.data.forEach(function (row) { row.splice(at, 0, ''); });
			S.vis.columns.splice(at, 0, visVal === 0 ? 0 : 1);
			S.options.column_types.splice(at, 0, type || 'auto');
			S.options.column_show.splice(at, 0, show || 'all');
		}
		function deleteCol(c) {
			if (S.data[0].length <= 1) {
				S.data.forEach(function (row) { row[0] = ''; });
				S.options.column_types[0] = 'auto';
				S.options.column_show[0] = 'all';
				return;
			}
			S.data.forEach(function (row) { row.splice(c, 1); });
			S.vis.columns.splice(c, 1);
			S.options.column_types.splice(c, 1);
			S.options.column_show.splice(c, 1);
		}
		function moveCol(c, d) {
			var t = c + d;
			if (t < 0 || t >= S.data[0].length) { return; }
			S.data.forEach(function (row) { var x = row[c]; row[c] = row[t]; row[t] = x; });
			var v = S.vis.columns[c]; S.vis.columns[c] = S.vis.columns[t]; S.vis.columns[t] = v;
			var ct = S.options.column_types, y = ct[c]; ct[c] = ct[t]; ct[t] = y;
			var cs = S.options.column_show, z = cs[c]; cs[c] = cs[t]; cs[t] = z;
		}

		/** Fills the grid from (r, c), adding rows and columns when the pasted block is larger. */
		function pasteAt(r, c, text) { pasteRows(r, c, parseTSV(text)); }
		function pasteRows(r, c, rows) {
			if (!rows || !rows.length) { return; }
			mutate(function () {
				var i, j, need;
				need = r + rows.length;
				while (S.data.length < need) { insertRow(S.data.length); }
				var w = 0;
				rows.forEach(function (x) { if (x.length > w) { w = x.length; } });
				need = c + w;
				while (S.data[0].length < need) { insertCol(S.data[0].length); }
				for (i = 0; i < rows.length; i++) {
					for (j = 0; j < rows[i].length; j++) { S.data[r + i][c + j] = rows[i][j]; }
				}
			}, { r: r, c: c });
		}

		/* ---- drawing ---- */

		function fit(ta) {
			ta.style.height = 'auto';
			ta.style.height = (ta.scrollHeight + 2) + 'px';
		}
		/** Fits many cells with one layout pass (reading and writing in turns is very slow on big tables). */
		function fitAll(list) {
			var hs = [], i;
			for (i = 0; i < list.length; i++) { list[i].style.height = 'auto'; }
			for (i = 0; i < list.length; i++) { hs.push(list[i].scrollHeight + 2); }
			for (i = 0; i < list.length; i++) { list[i].style.height = hs[i] + 'px'; }
		}

		/* ---- merged cells (TablePress-style placeholders) and formulas ---- */

		function isPh(v) { return v === '#colspan#' || v === '#rowspan#' || v === '#span#'; }
		function isFormula(v) { return /^\s*=/.test(v); }

		/** Walks from a placeholder cell to the cell that holds the content of its merged block. */
		function findAnchor(r, c) {
			var guard = S.data.length * S.data[0].length + 4, v;
			while (guard-- > 0) {
				v = S.data[r][c];
				if (v === '#colspan#' && c > 0) { c--; }
				else if (v === '#rowspan#' && r > 0) { r--; }
				else if (v === '#span#') {
					if (c > 0 && isPh(S.data[r][c - 1])) { c--; }
					else if (r > 0) { r--; }
					else if (c > 0) { c--; }
					else { break; }
				} else { break; }
			}
			return { r: r, c: c };
		}
		/** The block that starts at an anchor cell: {r, c, h, w}. */
		function blockOf(r, c) {
			var w = 1, hh = 1, rows = S.data.length, cols = S.data[0].length, v;
			if (isPh(S.data[r][c])) { return { r: r, c: c, h: 1, w: 1 }; }
			while (c + w < cols && ((v = S.data[r][c + w]) === '#colspan#' || v === '#span#')) { w++; }
			while (r + hh < rows && ((v = S.data[r + hh][c]) === '#rowspan#' || v === '#span#')) { hh++; }
			return { r: r, c: c, h: hh, w: w };
		}
		/** The selected range as {r1, c1, r2, c2}, or the focused cell when nothing is selected. */
		function rawRange() {
			var a = rng || (cur ? { ar: cur.r, ac: cur.c, fr: cur.r, fc: cur.c } : null);
			if (!a) { return null; }
			var rows = S.data.length, cols = S.data[0].length;
			function cl(x, n) { return Math.max(0, Math.min(x, n - 1)); }
			return {
				r1: cl(Math.min(a.ar, a.fr), rows), r2: cl(Math.max(a.ar, a.fr), rows),
				c1: cl(Math.min(a.ac, a.fc), cols), c2: cl(Math.max(a.ac, a.fc), cols)
			};
		}
		/** Grows a range until it contains every merged block it touches. */
		function expandRange(g) {
			var changed, r, c, a, b, n = 0;
			g = { r1: g.r1, c1: g.c1, r2: g.r2, c2: g.c2 };
			do {
				changed = false;
				for (r = g.r1; r <= g.r2; r++) {
					for (c = g.c1; c <= g.c2; c++) {
						a = findAnchor(r, c);
						b = blockOf(a.r, a.c);
						if (b.r < g.r1) { g.r1 = b.r; changed = true; }
						if (b.c < g.c1) { g.c1 = b.c; changed = true; }
						if (b.r + b.h - 1 > g.r2) { g.r2 = b.r + b.h - 1; changed = true; }
						if (b.c + b.w - 1 > g.c2) { g.c2 = b.c + b.w - 1; changed = true; }
					}
				}
			} while (changed && ++n < 20);
			return g;
		}
		function isMulti(g) { return !!g && (g.r2 > g.r1 || g.c2 > g.c1); }

		function applyRange() {
			qa('td.tt-sel', host).forEach(function (td) { td.classList.remove('tt-sel'); });
			var g = rng && rawRange();
			if (isMulti(g)) {
				var r, c, f;
				for (r = g.r1; r <= g.r2; r++) {
					for (c = g.c1; c <= g.c2; c++) {
						f = q('.tt-cell[data-r="' + r + '"][data-c="' + c + '"]', host);
						if (f) { f.parentNode.classList.add('tt-sel'); }
					}
				}
			}
			updateMergeButtons();
		}
		function updateMergeButtons() {
			var g = rawRange(), canMerge = false, canUn = false, r, c, a, b, e;
			if (g) {
				e = expandRange(g);
				if (isMulti(e)) {
					a = findAnchor(e.r1, e.c1);
					b = blockOf(a.r, a.c);
					canMerge = !(b.r === e.r1 && b.c === e.c1 && b.r + b.h - 1 === e.r2 && b.c + b.w - 1 === e.c2);
				}
				for (r = g.r1; r <= g.r2 && !canUn; r++) {
					for (c = g.c1; c <= g.c2; c++) {
						if (isPh(S.data[r][c])) { canUn = true; break; }
						b = blockOf(r, c);
						if (b.w > 1 || b.h > 1) { canUn = true; break; }
					}
				}
			}
			mergeBtn.disabled = !canMerge;
			unmergeBtn.disabled = !canUn;
		}
		function setRange(ar, ac, fr, fc) {
			rng = { ar: ar, ac: ac, fr: fr, fc: fc };
			applyRange();
		}

		function doMerge() {
			endTyping();
			var g = rawRange();
			if (!g) { return; }
			var e = expandRange(g), r, c, text = false;
			if (!isMulti(e)) { return; }
			if (S.options.table_head && e.r1 === 0 && e.r2 > 0) {
				showBanner(__('Cells in the header row cannot be merged with cells below it.', 'nitida-tables'), false);
				return;
			}
			for (r = e.r1; r <= e.r2; r++) {
				for (c = e.c1; c <= e.c2; c++) {
					if ((r !== e.r1 || c !== e.c1) && S.data[r][c] !== '' && !isPh(S.data[r][c])) { text = true; }
				}
			}
			if (text && !window.confirm(__('Some of the selected cells contain text. Merging keeps only the text of the top-left cell. Continue?', 'nitida-tables'))) { return; }
			mutate(function () {
				for (r = e.r1; r <= e.r2; r++) {
					for (c = e.c1; c <= e.c2; c++) {
						if (r === e.r1 && c === e.c1) { if (isPh(S.data[r][c])) { S.data[r][c] = ''; } }
						else { S.data[r][c] = r === e.r1 ? '#colspan#' : '#rowspan#'; }
					}
				}
			}, { r: e.r1, c: e.c1 });
			setRange(e.r1, e.c1, e.r2, e.c2);
		}
		function doUnmerge() {
			endTyping();
			var g = rawRange();
			if (!g) { return; }
			var e = expandRange(g);
			mutate(function () {
				var r, c;
				for (r = e.r1; r <= e.r2; r++) {
					for (c = e.c1; c <= e.c2; c++) {
						if (isPh(S.data[r][c])) { S.data[r][c] = ''; }
					}
				}
			}, { r: g.r1, c: g.c1 });
			setRange(g.r1, g.c1, g.r2, g.c2);
		}
		mergeBtn.addEventListener('click', doMerge);
		unmergeBtn.addEventListener('click', doUnmerge);

		// A cell with HTML (usually a link) shows a compact chip while it is not focused; click it to see the raw HTML.
		function decorate(td, ta) {
			var v = ta.value, old = q('.tt-chip', td), mk = q('.tt-mark', td);
			if (old) { td.removeChild(old); }
			if (mk) { td.removeChild(mk); }
			td.classList.remove('has-html', 'is-formula', 'is-ph');
			td.removeAttribute('title');
			if (isPh(v)) {
				var left = v === '#colspan#', tip = left ? __('Merged with the cell to the left', 'nitida-tables') : __('Merged with the cell above', 'nitida-tables');
				var pm = h('span', 'tt-mark tt-mark-ph', left ? '\u2190' : '\u2191');
				pm.setAttribute('aria-hidden', 'true');
				td.classList.add('is-ph');
				td.title = tip;
				td.appendChild(pm);
				return;
			}
			if (isFormula(v)) {
				var fm = h('span', 'tt-mark tt-mark-fx', 'fx');
				fm.setAttribute('aria-hidden', 'true');
				td.classList.add('is-formula');
				td.title = __('Formula, calculated on the page. See the preview for the result.', 'nitida-tables');
				td.appendChild(fm);
			}
			if (!/<[a-z]/i.test(v)) { return; }
			var m = v.match(/<a\s[^>]*href=["']([^"']+)["'][^>]*>([\s\S]*?)<\/a>/i);
			var im = v.match(/<img\s[^>]*src=["']([^"']+)["'][^>]*>/i);
			var txt, host = '';
			if (im && !m) {
				var al = im[0].match(/\salt=["']([^"']*)["']/i);
				txt = (al && al[1].trim()) || decodeURIComponent(im[1].split('?')[0].split('/').pop() || '') || __('Image', 'nitida-tables');
			} else if (m) {
				txt = m[2].replace(/<[^>]+>/g, '').trim() || m[1];
				try { host = new URL(m[1], window.location.href).hostname; } catch (e) { host = ''; }
			} else {
				txt = v.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim() || __('HTML', 'nitida-tables');
			}
			var chip = h('div', 'tt-chip');
			chip.setAttribute('aria-hidden', 'true');
			chip.appendChild(h('span', 'tt-chip-ic', im && !m ? '🖼' : (m ? '🔗' : '</>')));
			chip.appendChild(h('span', 'tt-chip-t', txt));
			if (host) { chip.appendChild(h('span', 'tt-chip-h', host)); }
			td.classList.add('has-html');
			td.appendChild(chip);
		}

		function updateModelAttr() {
			root.setAttribute('data-model', JSON.stringify({
				rows: S.data.length,
				cols: S.data[0].length,
				visRows: S.vis.rows.length,
				visCols: S.vis.columns.length,
				types: S.options.column_types.length,
				shows: S.options.column_show.length,
				dirty: dirty
			}));
		}

		function render(focus) {
			var ae = document.activeElement;
			if (!focus && ae && ae.classList && ae.classList.contains('tt-cell')) {
				focus = { r: +ae.getAttribute('data-r'), c: +ae.getAttribute('data-c'), start: ae.selectionStart, end: ae.selectionEnd };
			}
			var rows = S.data.length, cols = S.data[0].length, head = !!S.options.table_head;
			var r, c;
			var table = h('table', 'tt-grid' + (head ? ' has-head' : ''));
			table.style.minWidth = (112 + cols * 200) + 'px';
			var cg = h('colgroup');
			var col0 = h('col'); col0.style.width = '112px'; cg.appendChild(col0);
			for (c = 0; c < cols; c++) { cg.appendChild(h('col')); }
			table.appendChild(cg);

			var thead = h('thead'), trh = h('tr');
			trh.appendChild(h('th', 'tt-corner'));
			for (c = 0; c < cols; c++) {
				var th = h('th', 'tt-colh' + (S.vis.columns[c] === 0 ? ' is-hidden' : ''));
				var thin = h('div', 'tt-hin');
				var tl = h('span', 'tt-lbl', colLabel(c));
				if (S.vis.columns[c] === 0) { tl.appendChild(h('span', 'tt-tag', __('hidden', 'nitida-tables'))); }
				if (S.options.column_types[c] !== 'auto') { tl.appendChild(h('span', 'tt-tag tt-tag-type', typeLabel(S.options.column_types[c]))); }
				if (S.options.column_show[c] !== 'all') { tl.appendChild(h('span', 'tt-tag tt-tag-type', S.options.column_show[c] === 'wide' ? __('Table only', 'nitida-tables') : __('Phone only', 'nitida-tables'))); }
				thin.appendChild(tl);
				var cb = h('button', 'tt-mb', '▾');
				cb.type = 'button';
				cb.setAttribute('data-kind', 'col');
				cb.setAttribute('data-i', c);
				cb.setAttribute('aria-haspopup', 'menu');
				cb.setAttribute('aria-expanded', 'false');
				/* translators: %s: column letter, for example A */
				cb.setAttribute('aria-label', sprintf(__('Column %s menu', 'nitida-tables'), colLabel(c)));
				thin.appendChild(cb);
				th.appendChild(thin);
				trh.appendChild(th);
			}
			thead.appendChild(trh);
			table.appendChild(thead);

			var tbody = h('tbody');
			for (r = 0; r < rows; r++) {
				var tr = h('tr', (head && r === 0 ? 'is-head ' : '') + (S.vis.rows[r] === 0 ? 'is-hidden' : ''));
				var rh = h('th', 'tt-rowh');
				rh.scope = 'row';
				var label = String(r + 1);
				var rin = h('div', 'tt-hin');
				var rl2 = h('span', 'tt-lbl', label);
				if (S.vis.rows[r] === 0) { rl2.appendChild(h('span', 'tt-tag', __('hidden', 'nitida-tables'))); }
				if (head && r === 0) { rl2.appendChild(h('span', 'tt-tag tt-tag-head', __('Header', 'nitida-tables'))); }
					rin.appendChild(rl2);
				var rb = h('button', 'tt-mb', '⋮');
				rb.type = 'button';
				rb.setAttribute('data-kind', 'row');
				rb.setAttribute('data-i', r);
				rb.setAttribute('aria-haspopup', 'menu');
				rb.setAttribute('aria-expanded', 'false');
				/* translators: %s: row label, for example 3 or Header */
				rb.setAttribute('aria-label', sprintf(__('Row %s menu', 'nitida-tables'), label));
				rin.appendChild(rb);
				rh.appendChild(rin);
				tr.appendChild(rh);
				for (c = 0; c < cols; c++) {
					var td = h('td', S.vis.columns[c] === 0 ? 'is-hidden' : '');
					var ta = h('textarea', 'tt-cell');
					ta.rows = 1;
					ta.spellcheck = false;
					ta.value = S.data[r][c];
					ta.setAttribute('data-r', r);
					ta.setAttribute('data-c', c);
					ta.setAttribute('aria-label', cellLabel(r, c));
					td.appendChild(ta);
					if (!isPh(S.data[r][c])) {
						var bk = blockOf(r, c);
						if (bk.w > 1 || bk.h > 1) { td.classList.add('is-anchor'); }
					}
					decorate(td, ta);
					if (C.media && S.options.column_types[c] === 'image' && !(head && r === 0)) { td.appendChild(imageButton(r, c)); td.classList.add('has-imgbtn'); if (S.data[r][c] === '') { td.classList.add('is-blank'); } }
					ta.addEventListener('focus', function () { fit(this); });
					ta.addEventListener('blur', function () { decorate(this.parentNode, this); });
					tr.appendChild(td);
				}
				tbody.appendChild(tr);
			}
			table.appendChild(tbody);

			host.innerHTML = '';
			host.appendChild(table);
			fitAll(qa('.tt-cell', table));
			updateModelAttr();
			applyRange();

			if (focus) {
				var fr = Math.min(focus.r, rows - 1), fc = Math.min(focus.c, cols - 1);
				var f = q('.tt-cell[data-r="' + fr + '"][data-c="' + fc + '"]', table);
				if (f) {
					f.focus({ preventScroll: false });
					if (focus.start != null) { try { f.setSelectionRange(focus.start, focus.end); } catch (e) { /* ignore */ } }
				}
			}
			updateUndoButtons();
		}

		/** Screen reader name of a cell: "B3", plus the column header text for body rows when there is a header row. */
		function cellLabel(r, c) {
			var l = colLabel(c) + (r + 1);
			if (S.options.table_head && r > 0) {
				var ht = String(S.data[0][c] || '').replace(/\s+/g, ' ').trim().slice(0, 40);
				if (ht) {
					/* translators: 1: cell reference such as B3, 2: text of the column header */
					return sprintf(__('%1$s, %2$s', 'nitida-tables'), l, ht);
				}
			}
			return l;
		}
		function relabelColumn(c) {
			qa('.tt-cell[data-c="' + c + '"]', host).forEach(function (ta) {
				var r = +ta.getAttribute('data-r');
				if (r > 0) { ta.setAttribute('aria-label', cellLabel(r, c)); }
			});
		}

		function focusCell(r, c, selectAll) {
			var f = q('.tt-cell[data-r="' + r + '"][data-c="' + c + '"]', host);
			if (!f) { return false; }
			f.focus();
			if (selectAll) { f.select(); }
			return true;
		}

		/* ---- status and saving ---- */

		function setStatus(kind) {
			var map = {
				saved: __('Saved', 'nitida-tables'),
				dirty: __('Unsaved changes', 'nitida-tables'),
				saving: __('Saving...', 'nitida-tables'),
				error: __('Could not save', 'nitida-tables')
			};
			statusEl.textContent = map[kind];
			statusEl.className = 'tt-status is-' + kind;
		}
		function markDirty() {
			dirty = true;
			version++;
			if (!saving) { setStatus('dirty'); }
			updateModelAttr();
			schedulePreview();
		}

		function showBanner(msg, isConflict, offerDraft) {
			banner.innerHTML = '';
			banner.appendChild(h('div', 'tt-banner-msg', msg));
			var row = h('div', 'tt-banner-btns');
			if (isConflict || offerDraft) {
				var dl = h('button', 'tt-btn tt-btn-sm', __('Download my draft as CSV', 'nitida-tables'));
				dl.type = 'button';
				dl.addEventListener('click', downloadDraft);
				row.appendChild(dl);
			}
			if (isConflict) {
				var rl = h('button', 'tt-btn tt-btn-sm', __('Reload the page', 'nitida-tables'));
				rl.type = 'button';
				rl.addEventListener('click', function () { dirty = false; window.location.reload(); });
				row.appendChild(rl);
			}
			var cl = h('button', 'tt-btn tt-btn-sm', __('Dismiss', 'nitida-tables'));
			cl.type = 'button';
			cl.addEventListener('click', function () { banner.hidden = true; });
			row.appendChild(cl);
			banner.appendChild(row);
			banner.hidden = false;
			banner.scrollIntoView({ block: 'nearest' });
		}

		function csvOf(data) {
			return data.map(function (row) {
				return row.map(function (c) {
					return /[,"\n\r]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c;
				}).join(',');
			}).join('\r\n') + '\r\n';
		}
		function downloadDraft() {
			var blob = new Blob(['﻿' + csvOf(S.data)], { type: 'text/csv;charset=utf-8' });
			var a = h('a');
			a.href = URL.createObjectURL(blob);
			a.download = 'table-' + T.id + '-draft.csv';
			document.body.appendChild(a);
			a.click();
			document.body.removeChild(a);
		}

		function payload() {
			return {
				id: T.id,
				expected_modified: S.modified,
				name: S.name,
				description: S.description,
				data: S.data,
				visibility: S.vis,
				options: S.options
			};
		}

		/* Read-only access for extensions (Nitida Tables Pro: schedule a version, send for review). */
		window.nitidaTablesEditor = {
			payload: function () { return JSON.parse(JSON.stringify(payload())); },
			isDirty: function () { return !!dirty; },
			markSaved: function () { dirty = false; setStatus('saved'); }
		};

		function post(action, extra, fileOrNull) {
			var fd = new FormData();
			fd.append('action', action);
			fd.append('_wpnonce', C.nonce);
			if (extra) { fd.append('payload', JSON.stringify(extra)); }
			if (fileOrNull) { fd.append('file', fileOrNull); }
			return fetch(C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
		}

		function save() {
			if (saving || conflict) { return; }
			endTyping();
			saving = true;
			saveBtn.disabled = true;
			var ver = version;
			setStatus('saving');
			post('nitida_tables_save', payload()).then(function (res) {
				saving = false;
				saveBtn.disabled = false;
				if (res && res.success) {
					S.modified = res.data.modified;
					banner.hidden = true;
					if (res.data.notice) { showBanner(res.data.notice, false); }
					if (ver === version) { dirty = false; setStatus('saved'); } else { setStatus('dirty'); }
					updateModelAttr();
				} else {
					var d = (res && res.data) || {};
					setStatus('error');
					if (d.conflict) {
						conflict = true;
						showBanner(d.error || __('This table was changed while you were editing it.', 'nitida-tables'), true);
					} else {
						showBanner(d.error || __('Could not save. Check your connection and try again.', 'nitida-tables'), false, true);
					}
				}
			}).catch(function () {
				saving = false;
				saveBtn.disabled = false;
				setStatus('error');
				showBanner(__('Could not save. Check your connection and try again. Your changes are still on this page.', 'nitida-tables'), false, true);
			});
		}

		saveBtn.addEventListener('click', save);
		undoBtn.addEventListener('click', doUndo);
		redoBtn.addEventListener('click', doRedo);
		window.addEventListener('beforeunload', function (e) {
			if (dirty) { e.preventDefault(); e.returnValue = ''; return ''; }
		});

		/* ---- cell events ---- */

		function cellInfo(t) {
			return { r: +t.getAttribute('data-r'), c: +t.getAttribute('data-c') };
		}
		function isCell(t) { return t && t.classList && t.classList.contains('tt-cell'); }

		host.addEventListener('input', function (e) {
			var t = e.target;
			if (!isCell(t)) { return; }
			var p = cellInfo(t);
			if (!typing) { pushUndo(committed); typing = true; }
			clearTimeout(typingTimer);
			typingTimer = setTimeout(endTyping, 900);
			S.data[p.r][p.c] = t.value;
			if (p.r === 0 && S.options.table_head) { relabelColumn(p.c); }
			decorate(t.parentNode, t);
			fit(t);
			updateMergeButtons();
			markDirty();
		});
		host.addEventListener('focusin', function (e) {
			if (isCell(e.target)) {
				cur = cellInfo(e.target);
				if (!dragA || (dragA.r === cur.r && dragA.c === cur.c)) { rng = null; applyRange(); }
				if (e.target.parentNode.classList.contains('is-ph')) { e.target.select(); }
			}
		});
		host.addEventListener('mousedown', function (e) {
			if (!isCell(e.target) || e.button !== 0) { return; }
			var p = cellInfo(e.target);
			if (e.shiftKey && (rng || cur)) {
				e.preventDefault();
				var a = rng ? { r: rng.ar, c: rng.ac } : cur;
				setRange(a.r, a.c, p.r, p.c);
				return;
			}
			dragA = p;
		});
		host.addEventListener('mousemove', function (e) {
			if (!dragA || !(e.buttons & 1) || !isCell(e.target)) { return; }
			var p = cellInfo(e.target);
			if (p.r === dragA.r && p.c === dragA.c && !rng) { return; }
			setRange(dragA.r, dragA.c, p.r, p.c);
			host.classList.add('is-ranging');
			if (window.getSelection) { window.getSelection().removeAllRanges(); }
		});
		document.addEventListener('mouseup', function () { dragA = null; host.classList.remove('is-ranging'); });
		function rememberSel(t) {
			if (isCell(t)) {
				var p = cellInfo(t);
				sel = { r: p.r, c: p.c, start: t.selectionStart, end: t.selectionEnd };
			}
		}
		host.addEventListener('focusout', function (e) { rememberSel(e.target); });
		host.addEventListener('keyup', function (e) { rememberSel(e.target); });
		host.addEventListener('mouseup', function (e) { rememberSel(e.target); });

		host.addEventListener('paste', function (e) {
			var t = e.target;
			if (!isCell(t)) { return; }
			var cd = e.clipboardData || window.clipboardData;
			var text = cd.getData('text') || '', html = cd.getData && cd.getData('text/html') || '';
			var block = /[\t\n\r]/.test(text), table = /<table[\s>]/i.test(html);
			if (!block && !(table && /<(a|b|strong|i|em)[\s>]/i.test(html))) { return; }
			e.preventDefault();
			var p = cellInfo(t);
			if (!table) { pasteAt(p.r, p.c, text); return; }
			// A copied table (web page, Excel, Google Sheets, Word): parse its HTML on the server so links,
			// bold, italic and line breaks come through 1:1. Plain text is the fallback.
			var fd = new FormData();
			fd.append('action', 'nitida_tables_parse');
			fd.append('_wpnonce', C.nonce);
			fd.append('text', html);
			setStatus('saving');
			fetch(C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data && res.data.data && res.data.data.length) { pasteRows(p.r, p.c, res.data.data); } else { pasteAt(p.r, p.c, text); }
					setStatus('dirty');
				})
				.catch(function () { pasteAt(p.r, p.c, text); setStatus('dirty'); });
		});

		host.addEventListener('keydown', function (e) {
			var t = e.target;
			if (!isCell(t) || e.isComposing) { return; }
			var p = cellInfo(t), rows = S.data.length, cols = S.data[0].length;
			if (e.altKey && e.shiftKey && !e.ctrlKey && !e.metaKey && /^Arrow(Up|Down|Left|Right)$/.test(e.key)) {
				// Extend the cell selection from the keyboard.
				e.preventDefault();
				var base = rng || { ar: p.r, ac: p.c, fr: p.r, fc: p.c };
				var fr2 = base.fr + (e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0);
				var fc2 = base.fc + (e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0);
				setRange(base.ar, base.ac, Math.max(0, Math.min(rows - 1, fr2)), Math.max(0, Math.min(cols - 1, fc2)));
				return;
			}
			if (e.key === 'Escape' && !e.ctrlKey && !e.metaKey && !e.altKey && !(menu && !menu.hidden) && !(pop && !pop.hidden)) {
				// Keyboard users can leave the grid (Tab in the last cell adds a row).
				var addBtn = document.getElementById('tt-add-row');
				if (addBtn) { e.preventDefault(); addBtn.focus(); }
				return;
			}
			if (e.key === 'Tab' && !e.ctrlKey && !e.metaKey && !e.altKey) {
				var nr = p.r, nc = p.c + (e.shiftKey ? -1 : 1);
				if (nc >= cols) { nc = 0; nr++; }
				if (nc < 0) { nc = cols - 1; nr--; }
				if (nr < 0) { return; }
				e.preventDefault();
				if (nr >= rows) {
					mutate(function () { insertRow(rows); }, { r: nr, c: nc });
					return;
				}
				focusCell(nr, nc, true);
			} else if (e.key === 'Enter' && !e.shiftKey && !e.ctrlKey && !e.metaKey && !e.altKey) {
				e.preventDefault();
				if (p.r + 1 < rows) { focusCell(p.r + 1, p.c, true); }
			}
			/* Shift+Enter: browser default, adds a new line inside the cell. */
			if (/^Arrow(Up|Down|Left|Right)$/.test(e.key) && !e.shiftKey && !e.ctrlKey && !e.metaKey && !e.altKey && !(menu && !menu.hidden) && !(pop && !pop.hidden) && t.selectionStart === t.selectionEnd) {
				// Move between cells when the caret is at the edge of the text.
				var at = t.selectionStart, end = t.value.length, dr = 0, dc = 0;
				var cs = getComputedStyle(t), lh = parseFloat(cs.lineHeight) || parseFloat(cs.fontSize) * 1.4, pad = (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0);
				var single = t.value.indexOf('\n') < 0 && t.scrollHeight <= lh * 1.5 + pad; /* Cells grow to fit, so compare with one line, not with the box. */
				if (e.key === 'ArrowLeft' && at === 0) { dc = -1; }
				else if (e.key === 'ArrowRight' && at === end) { dc = 1; }
				else if (e.key === 'ArrowUp' && (single || at === 0)) { dr = -1; }
				else if (e.key === 'ArrowDown' && (single || at === end)) { dr = 1; }
				var tr2 = p.r + dr, tc2 = p.c + dc;
				if ((dr || dc) && tr2 >= 0 && tr2 < rows && tc2 >= 0 && tc2 < cols) {
					e.preventDefault();
					// No select-all here, so the next arrow press keeps moving; the caret enters from the side we came from.
					if (focusCell(tr2, tc2, false)) {
						var nt = document.activeElement, np = (dr < 0 || dc < 0) ? nt.value.length : 0;
						nt.setSelectionRange(np, np);
					}
				}
			}
		});

		document.addEventListener('keydown', function (e) {
			if (!(e.ctrlKey || e.metaKey) || e.altKey) { return; }
			var key = e.key.toLowerCase();
			var tg = e.target;
			var inGrid = isCell(tg) || tg === document.body;
			if (key === 's') {
				e.preventDefault();
				save();
			} else if (key === 'z' && inGrid) {
				e.preventDefault();
				if (e.shiftKey) { doRedo(); } else { doUndo(); }
			} else if (key === 'y' && inGrid) {
				e.preventDefault();
				doRedo();
			}
		});

		/* ---- menus ---- */

		function closeMenu(returnFocus) {
			if (menu.hidden) { return; }
			menu.hidden = true;
			menu.innerHTML = '';
			if (menuBtn) {
				menuBtn.setAttribute('aria-expanded', 'false');
				if (returnFocus) { menuBtn.focus(); }
			}
			menuBtn = null;
		}
		function menuItems() { return qa('.tt-menu-item:not(:disabled)', menu); }

		function openMenu(btn, items) {
			closeMenu(false);
			menu.innerHTML = '';
			items.forEach(function (it) {
				if (it === '-') { menu.appendChild(h('div', 'tt-menu-sep')); menu.lastChild.setAttribute('role', 'separator'); return; }
				if (it.heading) { var hd = h('div', 'tt-menu-head', it.heading); hd.setAttribute('role', 'presentation'); menu.appendChild(hd); return; }
				var b = h('button', 'tt-menu-item' + (it.danger ? ' is-danger' : '') + (it.checked ? ' is-checked' : ''), it.label);
				b.type = 'button';
				b.setAttribute('role', it.radio ? 'menuitemradio' : 'menuitem');
				if (it.radio) { b.setAttribute('aria-checked', it.checked ? 'true' : 'false'); }
				if (it.disabled) { b.disabled = true; }
				b.addEventListener('click', function () { closeMenu(false); it.run(); });
				menu.appendChild(b);
			});
			menuBtn = btn;
			btn.setAttribute('aria-expanded', 'true');
			menu.hidden = false;
			var br = btn.getBoundingClientRect();
			var mw = menu.offsetWidth, mh = menu.offsetHeight;
			var rtl = document.documentElement.dir === 'rtl' || getComputedStyle(root).direction === 'rtl';
			var left = rtl ? br.right - mw : br.left;
			left = Math.min(left, window.innerWidth - mw - 8);
			var top = br.bottom + 4;
			if (top + mh > window.innerHeight - 8) { top = Math.max(8, br.top - mh - 4); }
			menu.style.left = Math.max(8, left) + 'px';
			menu.style.top = top + 'px';
			var first = menuItems()[0];
			if (first) { first.focus(); }
		}

		menu.addEventListener('keydown', function (e) {
			var items = menuItems(), i = items.indexOf(document.activeElement);
			if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) { items[(i + 1) % items.length].focus(); } }
			else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) { items[(i - 1 + items.length) % items.length].focus(); } }
			else if (e.key === 'Home') { e.preventDefault(); if (items.length) { items[0].focus(); } }
			else if (e.key === 'End') { e.preventDefault(); if (items.length) { items[items.length - 1].focus(); } }
			else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeMenu(true); }
			else if (e.key === 'Tab') { closeMenu(false); }
		});

		function closePop(returnFocus) {
			if (pop.hidden) { return; }
			pop.hidden = true;
			linkBtn.setAttribute('aria-expanded', 'false');
			if (returnFocus) { linkBtn.focus(); }
		}

		document.addEventListener('mousedown', function (e) {
			if (!menu.hidden && !menu.contains(e.target) && !(menuBtn && menuBtn.contains(e.target))) { closeMenu(false); }
			if (!pop.hidden && !pop.contains(e.target) && e.target !== linkBtn) { closePop(false); }
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && !e.defaultPrevented) {
				closeMenu(true);
				closePop(true);
			}
		});
		window.addEventListener('scroll', function (e) { if (menu.contains(e.target)) { return; } closeMenu(false); }, true);

		host.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('.tt-mb') : null;
			if (!b) { return; }
			if (menuBtn === b) { closeMenu(true); return; }
			var i = +b.getAttribute('data-i');
			var kind = b.getAttribute('data-kind');
			var f = cur || { r: 0, c: 0 };
			if (kind === 'row') {
				var hid = S.vis.rows[i] === 0;
				openMenu(b, [
					{ label: __('Insert row above', 'nitida-tables'), run: function () { mutate(function () { insertRow(i); }, { r: i, c: f.c }); } },
					{ label: __('Insert row below', 'nitida-tables'), run: function () { mutate(function () { insertRow(i + 1); }, { r: i + 1, c: f.c }); } },
					{ label: __('Duplicate row', 'nitida-tables'), run: function () { mutate(function () { insertRow(i + 1, S.data[i].slice(), S.vis.rows[i]); }, { r: i + 1, c: f.c }); } },
					'-',
					{ label: __('Move up', 'nitida-tables'), disabled: i === 0, run: function () { mutate(function () { moveRow(i, -1); }, { r: i - 1, c: f.c }); } },
					{ label: __('Move down', 'nitida-tables'), disabled: i === S.data.length - 1, run: function () { mutate(function () { moveRow(i, 1); }, { r: i + 1, c: f.c }); } },
					{ label: hid ? __('Show row', 'nitida-tables') : __('Hide row', 'nitida-tables'), run: function () { mutate(function () { S.vis.rows[i] = hid ? 1 : 0; }, null); } },
					'-',
					{ label: __('Delete row', 'nitida-tables'), danger: true, run: function () { mutate(function () { deleteRow(i); }, { r: Math.max(0, i - 1), c: f.c }); } }
				]);
			} else {
				var hidc = S.vis.columns[i] === 0;
				var items = [
					{ label: __('Insert column left', 'nitida-tables'), run: function () { mutate(function () { insertCol(i); }, { r: f.r, c: i }); } },
					{ label: __('Insert column right', 'nitida-tables'), run: function () { mutate(function () { insertCol(i + 1); }, { r: f.r, c: i + 1 }); } },
					{ label: __('Duplicate column', 'nitida-tables'), run: function () {
						mutate(function () {
							var src = S.data.map(function (row) { return row[i]; });
							insertCol(i + 1, S.vis.columns[i], S.options.column_types[i], S.options.column_show[i]);
							S.data.forEach(function (row, ri) { row[i + 1] = src[ri]; });
						}, { r: f.r, c: i + 1 });
					} },
					'-',
					{ label: __('Move left', 'nitida-tables'), disabled: i === 0, run: function () { mutate(function () { moveCol(i, -1); }, { r: f.r, c: i - 1 }); } },
					{ label: __('Move right', 'nitida-tables'), disabled: i === S.data[0].length - 1, run: function () { mutate(function () { moveCol(i, 1); }, { r: f.r, c: i + 1 }); } },
					{ label: hidc ? __('Show column', 'nitida-tables') : __('Hide column', 'nitida-tables'), run: function () { mutate(function () { S.vis.columns[i] = hidc ? 1 : 0; }, null); } },
					'-',
					{ heading: __('Column type', 'nitida-tables') }
				];
				TYPES.forEach(function (ty) {
					items.push({
						label: typeLabel(ty), radio: true, checked: S.options.column_types[i] === ty,
						run: function () { mutate(function () { S.options.column_types[i] = ty; }, { r: f.r, c: i }); }
					});
				});
				items.push('-');
				items.push({ heading: __('Show on', 'nitida-tables') });
				SHOWS.forEach(function (sh) {
					items.push({
						label: showLabel(sh), radio: true, checked: S.options.column_show[i] === sh,
						run: function () {
							mutate(function () { S.options.column_show[i] = sh; }, { r: f.r, c: i });
							if (sh === 'wide' && firstVisible() === i) {
								showBanner(__('Phone cards use the first column as the card title. With this column hidden on phones, cards will have no title.', 'nitida-tables'), false);
							}
						}
					});
				});
				items.push('-');
				items.push({ label: __('Delete column', 'nitida-tables'), danger: true, run: function () { mutate(function () { deleteCol(i); }, { r: f.r, c: Math.max(0, i - 1) }); } });
				openMenu(b, items);
			}
		});

		/** First column that is not hidden: the title of a phone card. */
		function firstVisible() {
			for (var i = 0; i < S.vis.columns.length; i++) { if (S.vis.columns[i] !== 0) { return i; } }
			return 0;
		}

		/* ---- insert image (Media Library) ---- */

		function imageButton(r, c) {
			var b = h('button', 'tt-imgbtn', __('Choose image', 'nitida-tables'));
			b.type = 'button';
			b.tabIndex = -1; /* Keyboard: use the Insert image button in the toolbar. */
			b.addEventListener('click', function (e) { e.preventDefault(); pickImage({ r: r, c: c }); });
			return b;
		}
		function imgTag(a) {
			var sz = (a.sizes && (a.sizes.medium_large || a.sizes.large || a.sizes.full)) || { url: a.url, width: a.width, height: a.height };
			var t = '<img src="' + escAttr(sz.url) + '" alt="' + escAttr(a.alt || '') + '"';
			if (sz.width && sz.height) { t += ' width="' + parseInt(sz.width, 10) + '" height="' + parseInt(sz.height, 10) + '"'; }
			return t + ' class="wp-image-' + parseInt(a.id, 10) + '">';
		}
		function pickImage(at) {
			var p = at || (sel ? { r: sel.r, c: sel.c } : cur);
			if (!p) { showBanner(__('Click the cell where the image should go first.', 'nitida-tables'), false); return; }
			if (!window.wp || !window.wp.media) { showBanner(__('The Media Library is not available.', 'nitida-tables'), false); return; }
			var frame = window.wp.media({
				title: __('Choose an image', 'nitida-tables'),
				button: { text: __('Insert image', 'nitida-tables') },
				library: { type: 'image' },
				multiple: false
			});
			frame.on('select', function () {
				var m = frame.state().get('selection').first();
				if (!m) { return; }
				var tag = imgTag(m.toJSON()), v = S.data[p.r][p.c];
				var whole = S.options.column_types[p.c] === 'image' || v === '';
				mutate(function () {
					if (whole) { S.data[p.r][p.c] = tag; return; }
					var s0 = (sel && sel.r === p.r && sel.c === p.c) ? Math.min(sel.start, v.length) : v.length;
					var e0 = (sel && sel.r === p.r && sel.c === p.c) ? Math.min(sel.end, v.length) : v.length;
					S.data[p.r][p.c] = v.substring(0, s0) + tag + v.substring(e0);
				}, { r: p.r, c: p.c });
			});
			frame.open();
		}
		var imgBtn = q('#tt-img-btn', root);
		if (imgBtn) {
			imgBtn.addEventListener('click', function () {
				var ae = document.activeElement;
				if (isCell(ae)) { rememberSel(ae); }
				pickImage();
			});
		}

		var exportBtn = q('#tt-export-btn', root);
		exportBtn.addEventListener('click', function () {
			if (menuBtn === exportBtn) { closeMenu(true); return; }
			openMenu(exportBtn, [
				{ label: __('Export as CSV', 'nitida-tables'), run: function () { window.location.href = exportBtn.getAttribute('data-csv'); } },
				{ label: __('Export as JSON', 'nitida-tables'), run: function () { window.location.href = exportBtn.getAttribute('data-json'); } }
			]);
		});

		q('#tt-add-row', root).addEventListener('click', function () {
			mutate(function () { insertRow(S.data.length); }, { r: S.data.length, c: 0 });
		});
		q('#tt-add-col', root).addEventListener('click', function () {
			mutate(function () { insertCol(S.data[0].length); }, { r: 0, c: S.data[0].length });
		});

		/* ---- name, description, options ---- */

		var titleEl = q('#tt-title'), titleSuffix = document.title.indexOf(' \u2039 ') > -1 ? document.title.slice(document.title.indexOf(' \u2039 ')) : '';
		q('#tt-name', root).addEventListener('input', function (e) {
			S.name = e.target.value; markDirty();
			var nm = e.target.value.trim() || __('(untitled)', 'nitida-tables');
			if (titleEl) { titleEl.textContent = nm; }
			if (titleSuffix) { document.title = nm + ' (#' + C.table.id + ')' + titleSuffix; }
		});
		q('#tt-desc', root).addEventListener('input', function (e) { S.description = e.target.value; markDirty(); });
		qa('[data-opt]', root).forEach(function (inp) {
			var key = inp.getAttribute('data-opt');
			inp.addEventListener('input', function () {
				if (inp.type === 'checkbox') { S.options[key] = inp.checked ? 1 : 0; }
				else if (inp.type === 'number') { S.options[key] = Math.max(0, parseInt(inp.value, 10) || 0); }
				else { S.options[key] = inp.value; }
				markDirty();
				if (key === 'table_head') { render(cur); }
			});
		});

		/* ---- insert link ---- */

		var linkUrl = q('#tt-link-url', root), linkText = q('#tt-link-text', root), linkNew = q('#tt-link-new', root), linkMsg = q('#tt-linkmsg', root);
		linkBtn.addEventListener('click', function () {
			if (!pop.hidden) { closePop(false); return; }
			var ae = document.activeElement;
			if (isCell(ae)) { rememberSel(ae); }
			linkMsg.hidden = !!sel;
			var selected = '';
			if (sel && sel.end > sel.start && S.data[sel.r]) { selected = S.data[sel.r][sel.c].substring(sel.start, sel.end); }
			linkText.value = selected;
			linkUrl.value = '';
			pop.hidden = false;
			var br = linkBtn.getBoundingClientRect();
			pop.style.top = (br.bottom + 6) + 'px';
			pop.style.left = Math.max(8, Math.min(br.left, window.innerWidth - pop.offsetWidth - 8)) + 'px';
			linkBtn.setAttribute('aria-expanded', 'true');
			linkUrl.focus();
		});
		q('#tt-link-cancel', root).addEventListener('click', function () { closePop(true); });
		function insertLink() {
			if (!sel) { linkMsg.hidden = false; return; }
			var url = linkUrl.value.trim();
			if (!url) { linkUrl.focus(); return; }
			var text = linkText.value.trim() || url;
			var a = '<a href="' + escAttr(url) + '"' + (linkNew.checked ? ' target="_blank" rel="noopener"' : '') + '>' + escHtml(text) + '</a>';
			var v = S.data[sel.r][sel.c];
			var s = Math.min(sel.start, v.length), en = Math.min(sel.end, v.length);
			endTyping();
			pushUndo(snap());
			S.data[sel.r][sel.c] = v.substring(0, s) + a + v.substring(en);
			committed = snap();
			markDirty();
			var f = { r: sel.r, c: sel.c, start: s + a.length, end: s + a.length };
			closePop(false);
			render(f);
		}
		q('#tt-link-ok', root).addEventListener('click', insertLink);
		[linkUrl, linkText].forEach(function (i) {
			i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); insertLink(); } });
		});

		/* ---- replace data from a file ---- */

		var fileBtn = q('#tt-file-import', root), fileInp = q('#tt-file', root);
		fileBtn.addEventListener('click', function () { fileInp.value = ''; fileInp.click(); });
		fileInp.addEventListener('change', function () {
			var f = fileInp.files && fileInp.files[0];
			if (!f) { return; }
			if (!window.confirm(__('The cells of this table will be replaced with the file. You can undo this until you save. Continue?', 'nitida-tables'))) { return; }
			fileBtn.disabled = true;
			post('nitida_tables_parse', null, f).then(function (res) {
				fileBtn.disabled = false;
				if (res && res.success && res.data && res.data.data) {
					mutate(function () {
						S.data = res.data.data;
						S.vis = { rows: [], columns: [] };
						S.options.column_types = [];
						S.options.column_show = [];
					}, { r: 0, c: 0 });
				} else {
					showBanner((res && res.data && res.data.error) || __('The file could not be read.', 'nitida-tables'), false);
				}
			}).catch(function () {
				fileBtn.disabled = false;
				showBanner(__('The file could not be read. Check your connection and try again.', 'nitida-tables'), false);
			});
		});

		/* ---- preview ---- */

		var pv = q('#tt-preview', root), pvBtn = q('#tt-preview-btn', root);
		var frame = q('#tt-previewframe', root), iframe = q('#tt-previewiframe', root);
		var pvTimer = null, pvSeq = 0;

		// The preview frame is sandboxed without same-origin access; it posts its height.
		window.addEventListener('message', function (e) {
			if (e.source !== iframe.contentWindow || !e.data || typeof e.data.nitidaTablesPreviewHeight !== 'number') { return; }
			iframe.style.height = (Math.min(e.data.nitidaTablesPreviewHeight, 4000) + 4) + 'px';
		});

		function previewError() {
			iframe.removeAttribute('src');
			iframe.srcdoc = '<p style="font:14px sans-serif;padding:12px">' + escHtml(__('The preview could not be created.', 'nitida-tables')) + '</p>';
		}
		function updatePreview() {
			var seq = ++pvSeq;
			post('nitida_tables_preview', payload()).then(function (res) {
				if (seq !== pvSeq) { return; }
				if (res && res.success) { iframe.removeAttribute('srcdoc'); iframe.src = res.data.url; } else { previewError(); }
			}).catch(function () { if (seq === pvSeq) { previewError(); } });
		}
		function schedulePreview() {
			if (pv.hidden) { return; }
			clearTimeout(pvTimer);
			pvTimer = setTimeout(updatePreview, 600);
		}
		pvBtn.addEventListener('click', function () {
			pv.hidden = !pv.hidden;
			pvBtn.setAttribute('aria-pressed', pv.hidden ? 'false' : 'true');
			pvBtn.classList.toggle('is-on', !pv.hidden);
			if (!pv.hidden) { updatePreview(); }
		});
		qa('[data-device]', pv).forEach(function (b) {
			b.addEventListener('click', function () {
				qa('[data-device]', pv).forEach(function (x) {
					x.classList.toggle('is-on', x === b);
					x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
				});
				frame.classList.toggle('is-phone', b.getAttribute('data-device') === 'phone');
			});
		});

		/* ---- start ---- */

		fixModel();
		committed = snap();
		render(null);
		setStatus('saved');
		dirty = false;
		updateModelAttr();
	}
})();

(function () {
	'use strict';
	/* Scroll cue for horizontally scrolling tables: mark the sides that still have content (CSS fades them). */
	var SEL = '.tt-tablewrap, .tt-gridscroll';
	function update(el) {
		var max = el.scrollWidth - el.clientWidth, pos = Math.abs(el.scrollLeft), rtl = getComputedStyle(el).direction === 'rtl';
		el.classList.toggle('is-rtl', rtl);
		el.classList.toggle('has-more-end', max > 2 && pos < max - 2);
		el.classList.toggle('has-more-start', max > 2 && pos > 2);
	}
	function watch(el) {
		if (el.__ttCue) { return; }
		el.__ttCue = true;
		el.addEventListener('scroll', function () { update(el); }, { passive: true });
		if (window.ResizeObserver) {
			var ro = new ResizeObserver(function () { update(el); });
			ro.observe(el);
			if (el.firstElementChild) { ro.observe(el.firstElementChild); }
		}
		update(el);
	}
	function scan() { Array.prototype.forEach.call(document.querySelectorAll(SEL), watch); }
	window.addEventListener('resize', function () { Array.prototype.forEach.call(document.querySelectorAll(SEL), update); });
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', scan); } else { scan(); }
	window.addEventListener('load', scan);
	if (window.MutationObserver) { new MutationObserver(scan).observe(document.body, { childList: true, subtree: true }); }
})();
