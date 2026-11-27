/* Nitida Tables front end: search and sorting. No dependencies. */
(function () {
	'use strict';
	var low = function (s) { return String(s || '').toLocaleLowerCase(document.documentElement.lang || undefined); };
	var MONTHS = {
		jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12,
		oca: 1, 'şub': 2, nis: 4, haz: 6, tem: 7, 'ağu': 8, eyl: 9, eki: 10, kas: 11, ara: 12,
		ene: 1, abr: 4, ago: 8, dic: 12, 'mär': 3, mai: 5, okt: 10, dez: 12, janv: 1, 'févr': 2, avr: 4, juil: 7, 'déc': 12
	};
	/* Search folding: case, accents, dotted/dotless i and German sharp s are ignored; thousands separators in numbers too. */
	var fold = function (s) {
		s = low(s);
		if (s.normalize) { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
		return s.replace(/\u0131/g, 'i').replace(/\u00df/g, 'ss');
	};
	var plain = function (s) { return s.replace(/(\d)[,.](?=\d{3}(?!\d))/g, '$1'); };
	function month(word) {
		var w = low(word).replace(/\.$/, '');
		return MONTHS[w] || MONTHS[w.slice(0, 4)] || MONTHS[w.slice(0, 3)] || 0;
	}
	/* Sort key: dates and numbers become numbers, everything else stays text. */
	function key(s) {
		var m, mo;
		s = String(s).trim();
		if ((m = s.match(/^(\d{4})-(\d{2})-(\d{2})/))) { return +(m[1] + m[2] + m[3]); }
		if ((m = s.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/))) { return m[3] * 10000 + m[2] * 100 + (+m[1]); }
		if ((m = s.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/))) { return m[3] * 10000 + m[1] * 100 + (+m[2]); }
		if ((m = s.match(/^(\d{1,2})\s+([^\s\d]+)\s+(\d{4})$/)) && (mo = month(m[2]))) { return m[3] * 10000 + mo * 100 + (+m[1]); }
		if ((m = s.match(/^([^\s\d]+)\s+(\d{1,2}),?\s+(\d{4})$/)) && (mo = month(m[1]))) { return m[3] * 10000 + mo * 100 + (+m[2]); }
		/* Currency symbols, percent signs and the typographic minus do not change the value. */
		var n = s.replace(/\u2212/g, '-').replace(/^([-+]?)\s*[$\u20ac\u00a3\u00a5\u20ba]\s*/, '$1').replace(/\s*[$\u20ac\u00a3\u00a5\u20ba%]$/, '');
		if (/^[-+]?\d+$/.test(n)) { return +n; }
		if (/^[-+]?\d{1,3}(,\d{3})+(\.\d+)?$/.test(n)) { return +n.replace(/,/g, ''); }
		if (/^[-+]?\d{1,3}(\.\d{3})+(,\d+)?$/.test(n)) { return +n.replace(/\./g, '').replace(',', '.'); }
		if (/^[-+]?\d{1,3}( \d{3})+([.,]\d+)?$/.test(n)) { return +n.replace(/ /g, '').replace(',', '.'); }
		if (/^[-+]?\d+[.,]\d+$/.test(n)) { return +n.replace(',', '.'); }
		return s;
	}
	function setup(w) {
		w.setAttribute('data-tt-ready', '1');
		var t = w.querySelector('table'), b = t && t.tBodies[0];
		if (!b) { return; }
		var rows = [].slice.call(b.rows);
		rows.forEach(function (r, i) { r.setAttribute('data-tt-i', i); });

		var q = w.querySelector('.nitida-table__search'), n = w.querySelector('.nitida-table__count');
		var filters = [], listeners = [];
		/* Empty state: a polite status region that is always in the DOM, so screen readers announce what appears in it. */
		var empty = document.createElement('div');
		empty.className = 'nitida-table__empty';
		empty.setAttribute('role', 'status');
		var scroll = w.querySelector('.nitida-table__scroll');
		if (scroll && scroll.parentNode) { scroll.parentNode.insertBefore(empty, scroll.nextSibling); }
		var showEmpty = function (on, searching) {
			if (!on) { if (empty.firstChild) { empty.textContent = ''; } return; }
			if (empty.firstChild) { return; }
			var p = document.createElement('p');
			p.textContent = w.getAttribute('data-empty') || 'No rows match your search.';
			empty.appendChild(p);
			if (searching && q) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'nitida-table__clear';
				btn.textContent = w.getAttribute('data-clear') || 'Clear search';
				btn.addEventListener('click', function () { q.value = ''; refresh(); q.focus(); });
				empty.appendChild(btn);
			}
		};
		var text = function (r) {
			var s = r.ttText; /* Kept on the element as a property: no attribute writes, no style recalculation. */
			if (s === undefined) { s = fold(r.textContent + ' ' + [].map.call(r.getElementsByTagName('img'), function (i) { return i.alt; }).join(' ')); s = s + ' ' + s.replace(/update\s*/g, 'u') + ' ' + plain(s); r.ttText = s; }
			return s;
		};
		/* Search, then extra filters (Nitida Tables Pro), then listeners (pagination) see the matching rows in order. */
		var refresh;
		refresh = function () {
			var v = q ? fold(q.value.trim()) : '', list = [];
			[].forEach.call(b.rows, function (r) {
				var ok = !v || text(r).indexOf(v) > -1;
				for (var i = 0; ok && i < filters.length; i++) { ok = !!filters[i](r); }
				if (r.hidden === ok) { r.hidden = !ok; } /* Touch the DOM only when the state changes. */
				if (ok) { list.push(r); }
			});
			if (n) {
				n.textContent = (v || filters.length)
					? n.getAttribute('data-some').replace('%1$d', list.length).replace('%2$d', rows.length)
					: n.getAttribute('data-all').replace('%d', rows.length);
			}
			w.classList.toggle('nitida-table--empty', !list.length && rows.length > 0);
			showEmpty(!list.length && rows.length > 0, !!v);
			listeners.forEach(function (cb) { cb(list); });
			return list;
		};
		var api = {
			wrapper: w,
			table: t,
			rows: rows,
			refresh: refresh,
			addFilter: function (fn) { filters.push(fn); },
			removeFilter: function (fn) { filters = filters.filter(function (x) { return x !== fn; }); },
			onChange: function (cb) { listeners.push(cb); }
		};
		w.nitidaTable = api;
		if (q) {
			q.addEventListener('input', refresh);
			if (q.value) { refresh(); }
		}

		/* The cell of a row for visible column col: merged cells and hidden copies make r.cells[col] unreliable, so data-col leads. */
		var cellAt = function (r, col) {
			for (var i = 0; i < r.cells.length; i++) {
				var d = r.cells[i].getAttribute('data-col');
				if (d === null) { return r.cells[col]; } /* Markup cached before data-col existed. */
				d = +d;
				if (d <= col && col < d + r.cells[i].colSpan) { return r.cells[i]; }
			}
			return undefined;
		};
		var ths = t.tHead ? [].slice.call(t.tHead.rows[0].cells) : [];
		ths.forEach(function (th, idx) {
			if (!th.hasAttribute('aria-sort')) { return; }
			var dc = th.getAttribute('data-col'), col = dc === null ? idx : +dc;
			var go = function () {
				var cur = th.getAttribute('aria-sort');
				var cells = [].map.call(b.rows, function (r) { var c = cellAt(r, col); return key(c ? c.textContent : ''); });
				/* First click: ascending for text, descending (largest or newest first) for numbers, dates and dotted versions. */
				if (cur === 'none' || !th.ttFirst) {
					var vals = cells.filter(function (k) { return k !== ''; });
					th.ttFirst = (vals.length && vals.every(function (k) { return typeof k === 'number' || /^v?\d+(\.\d+){2,}$/.test(k); })) ? 'descending' : 'ascending';
				}
				var opp = th.ttFirst === 'ascending' ? 'descending' : 'ascending';
				var d = cur === 'none' ? th.ttFirst : (cur === th.ttFirst ? opp : 'none');
				ths.forEach(function (x) { if (x.hasAttribute('aria-sort')) { x.setAttribute('aria-sort', 'none'); } });
				th.setAttribute('aria-sort', d);
				/* Keys are computed once per row (not per comparison) and rows move back in one fragment. */
				var coll = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
				var list = [].map.call(b.rows, function (r, j) {
					return { r: r, i: +r.getAttribute('data-tt-i'), k: d === 'none' ? 0 : cells[j] };
				});
				list.sort(function (x, y) {
					if (d === 'none') { return x.i - y.i; }
					var a = x.k, c = y.k, r;
					if (a === '' || c === '') { return (a === c ? 0 : (a === '' ? 1 : -1)) || x.i - y.i; } /* Empty cells stay last in both directions. */
					r = (typeof a === 'number' && typeof c === 'number') ? a - c : coll.compare(String(a), String(c));
					return (d === 'ascending' ? r : -r) || x.i - y.i;
				});
				var frag = document.createDocumentFragment();
				list.forEach(function (o) { frag.appendChild(o.r); });
				b.appendChild(frag);
				refresh();
			};
			th.addEventListener('click', go);
			th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
		});
		/* Phones: the header is hidden in card mode, so a "Sort by" menu drives the header logic above (and Pro's handlers). */
		var sorts = ths.filter(function (th) { return th.hasAttribute('aria-sort'); });
		var sel;
		if (sorts.length) {
			var A = function (k, d) { return w.getAttribute(k) || d; };
			var by = A('data-sortby', 'Sort by');
			sel = document.createElement('select');
			sel.className = 'nitida-table__sort';
			sel.setAttribute('aria-label', by);
			var add = function (v, txt) { var o = document.createElement('option'); o.value = v; o.textContent = txt; sel.appendChild(o); };
			add('', by + ': ' + A('data-sort-order', 'Original order'));
			sorts.forEach(function (th, i) {
				if (th.classList.contains('tt-show--wide')) { return; } /* Not shown in cards: no entry in the phone menu. */
				var l = th.textContent.replace(/\s+/g, ' ').trim();
				add(i + ':ascending', A('data-sort-asc', '%s, ascending').replace('%s', l));
				add(i + ':descending', A('data-sort-desc', '%s, descending').replace('%s', l));
			});
			var bar = w.querySelector('.nitida-table__bar');
			if (!bar) {
				bar = document.createElement('div');
				bar.className = 'nitida-table__bar';
				if (scroll && scroll.parentNode) { scroll.parentNode.insertBefore(bar, scroll); } else { w.insertBefore(bar, w.firstChild); }
			}
			bar.appendChild(sel);
			var cur = function () {
				for (var i = 0; i < sorts.length; i++) { var a = sorts[i].getAttribute('aria-sort'); if (a === 'ascending' || a === 'descending') { return i + ':' + a; } }
				return '';
			};
			var sync = function () { sel.value = cur(); };
			sel.addEventListener('change', function () {
				var v = sel.value.split(':'), want = v[1] || 'none', th = v[0] === '' ? sorts[0] : sorts[+v[0]];
				if (!v[1]) { var c = cur(); if (c) { th = sorts[+c.split(':')[0]]; } else { return; } }
				for (var k = 0; k < 3 && th.getAttribute('aria-sort') !== want; k++) { th.click(); }
				sync();
			});
			/* Header clicks (ours or Pro's) change aria-sort: keep the menu in step. */
			if (window.MutationObserver) {
				var mo = new MutationObserver(sync);
				sorts.forEach(function (th) { mo.observe(th, { attributes: true, attributeFilter: ['aria-sort'] }); });
			}
			sync();
		}
		/* In card mode the header is hidden: keep it out of the tab order. Detected as the CSS does (the header is clipped away). */
		var tabs = function () {
			var cards = !!t.tHead && getComputedStyle(t.tHead).position === 'absolute';
			sorts.forEach(function (th) { th.tabIndex = cards ? -1 : 0; });
		};
		tabs();
		if (window.ResizeObserver) { new ResizeObserver(tabs).observe(w); } else { window.addEventListener('resize', tabs); }
		/* Extensions (Nitida Tables Pro) listen for this event and use event.detail (the API above). */
		var ev;
		try { ev = new CustomEvent('nitida:ready', { bubbles: true, detail: api }); } catch (e) { ev = document.createEvent('CustomEvent'); ev.initCustomEvent('nitida:ready', true, false, api); }
		w.dispatchEvent(ev);
	}
	function init(root) {
		[].forEach.call((root || document).querySelectorAll('.nitida-table:not([data-tt-ready])'), setup);
	}
	window.nitidaTablesInit = init;
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { init(); }); } else { init(); }
})();
