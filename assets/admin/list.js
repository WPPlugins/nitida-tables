/* Nitida Tables: All tables screen (search, filter chips, sort, bulk select, menus, copy). */
(function () {
	'use strict';
	var root = document.getElementById('tt-list');
	if (!root) { return; }
	var i18n = (window.wp && window.wp.i18n) || {};
	var __ = i18n.__ || function (s) { return s; };
	var _n = i18n._n || function (a, b, n) { return n === 1 ? a : b; };
	var sprintf = i18n.sprintf || function (s) { return s; };

	function $(sel, ctx) { return (ctx || root).querySelector(sel); }
	function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }

	var tbody = $('#tt-rows'), rows = $$('tr', tbody);
	var search = $('#tt-list-search'), sortSel = $('#tt-sort'), count = $('#tt-list-count'), none = $('#tt-none');
	var live = $('#tt-live'), all = $('#tt-all'), bar = $('#tt-bulkbar');
	var state = { q: '', filter: 'all', sort: 'modified' };
	var cmp = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });

	function announce(msg) {
		if (!live) { return; }
		live.textContent = '';
		setTimeout(function () { live.textContent = msg; }, 30);
	}

	/* ------------------------------------------------------------ filter, search, sort */

	function matches(tr) {
		if (state.q && tr.getAttribute('data-search').indexOf(state.q) === -1) { return false; }
		var used = +tr.getAttribute('data-used');
		switch (state.filter) {
			case 'used': return used > 0;
			case 'unused': return used === 0;
			case 'recent': return tr.getAttribute('data-recent') === '1';
			default: return true;
		}
	}

	function sortRows() {
		var by = state.sort;
		var list = rows.slice().sort(function (a, b) {
			var d;
			if (by === 'name') { d = cmp.compare(a.getAttribute('data-name'), b.getAttribute('data-name')); }
			else if (by === 'size') { d = (+b.getAttribute('data-size')) - (+a.getAttribute('data-size')); }
			else if (by === 'number') { d = (+a.getAttribute('data-id')) - (+b.getAttribute('data-id')); }
			else { d = (+b.getAttribute('data-mod')) - (+a.getAttribute('data-mod')); }
			return d || ((+a.getAttribute('data-id')) - (+b.getAttribute('data-id')));
		});
		var frag = document.createDocumentFragment();
		list.forEach(function (tr) { frag.appendChild(tr); });
		tbody.appendChild(frag);
	}

	function apply(silent) {
		var n = 0;
		rows.forEach(function (tr) {
			var show = matches(tr);
			tr.hidden = !show;
			if (show) { n++; }
			else {
				var c = $('.tt-rowchk', tr);
				if (c && c.checked) { c.checked = false; }
			}
		});
		var msg = sprintf(_n('%d table', '%d tables', n, 'nitida-tables'), n);
		if (count) { count.textContent = msg; }
		if (none) { none.hidden = n > 0; }
		$('table', root).hidden = n === 0;
		closePops();
		updateBulk();
		if (silent !== true) { announce(msg); }
	}

	if (search) {
		search.addEventListener('input', function () { state.q = search.value.trim().toLowerCase(); apply(); });
		search.addEventListener('keydown', function (e) { if (e.key === 'Escape' && search.value) { search.value = ''; state.q = ''; apply(); } });
	}
	$$('.tt-fchip').forEach(function (chip) {
		chip.addEventListener('click', function () {
			state.filter = chip.getAttribute('data-filter');
			$$('.tt-fchip').forEach(function (c) {
				var on = c === chip;
				c.classList.toggle('is-on', on);
				c.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			apply();
		});
	});
	if (sortSel) { sortSel.addEventListener('change', function () { state.sort = sortSel.value; sortRows(); announce(__('Sorted', 'nitida-tables')); }); }
	var clear = $('#tt-clear');
	if (clear) {
		clear.addEventListener('click', function () {
			state = { q: '', filter: 'all', sort: state.sort };
			if (search) { search.value = ''; }
			$$('.tt-fchip').forEach(function (c) {
				var on = c.getAttribute('data-filter') === 'all';
				c.classList.toggle('is-on', on);
				c.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			apply();
			if (search) { search.focus(); }
		});
	}

	/* ------------------------------------------------------------ bulk selection */

	function checks() { return $$('.tt-rowchk'); }
	function selected() { return checks().filter(function (c) { return c.checked; }); }
	function visibleChecks() { return checks().filter(function (c) { return !c.closest('tr').hidden; }); }

	function resetConfirm() {
		var cf = $('#tt-bulkconfirm'), bt = $('#tt-bulkbtns');
		if (cf) { cf.hidden = true; }
		if (bt) { bt.hidden = false; }
	}

	function updateBulk() {
		var sel = selected(), vis = visibleChecks();
		checks().forEach(function (c) { c.closest('tr').classList.toggle('is-selected', c.checked); });
		if (all) {
			all.checked = vis.length > 0 && sel.length === vis.length;
			all.indeterminate = sel.length > 0 && sel.length < vis.length;
		}
		if (!bar) { return; }
		bar.hidden = sel.length === 0;
		if (sel.length === 0) { resetConfirm(); return; }
		$('#tt-bulkcount').textContent = sprintf(_n('%d selected', '%d selected', sel.length, 'nitida-tables'), sel.length);
		var used = sel.filter(function (c) { return +c.closest('tr').getAttribute('data-used') > 0; }).length;
		var ask = sprintf(_n('Move %d table to the trash?', 'Move %d tables to the trash?', sel.length, 'nitida-tables'), sel.length);
		if (used) { ask += ' ' + sprintf(_n('%d of them is used in posts.', '%d of them are used in posts.', used, 'nitida-tables'), used); }
		$('#tt-bulkask').textContent = ask;
	}

	root.addEventListener('change', function (e) {
		if (e.target === all) {
			visibleChecks().forEach(function (c) { c.checked = all.checked; });
			resetConfirm();
		} else if (!e.target.classList.contains('tt-rowchk')) { return; }
		updateBulk();
	});
	var bt = $('#tt-bulk-trash'), bc = $('#tt-bulk-cancel'), bclr = $('#tt-bulk-clear');
	if (bt) {
		bt.addEventListener('click', function () {
			$('#tt-bulkbtns').hidden = true;
			var cf = $('#tt-bulkconfirm');
			cf.hidden = false;
			$('button[value="trash"]', cf).focus();
		});
	}
	if (bc) { bc.addEventListener('click', function () { resetConfirm(); bt.focus(); }); }
	if (bclr) {
		bclr.addEventListener('click', function () {
			checks().forEach(function (c) { c.checked = false; });
			updateBulk();
			if (all) { all.focus(); }
		});
	}
	var bulkForm = $('#tt-bulk');
	if (bulkForm) {
		bulkForm.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && !$('#tt-bulkconfirm').hidden) { e.preventDefault(); resetConfirm(); bt.focus(); }
		});
	}

	/* ------------------------------------------------------------ copy shortcode */

	function copy(text, btn) {
		var done = function () {
			btn.classList.add('is-copied');
			announce(__('Shortcode copied', 'nitida-tables'));
			clearTimeout(btn._tt);
			btn._tt = setTimeout(function () { btn.classList.remove('is-copied'); }, 1600);
		};
		var fallback = function () {
			var ta = document.createElement('textarea');
			ta.value = text; ta.className = 'tt-offscreen';
			document.body.appendChild(ta); ta.select();
			try { document.execCommand('copy'); } catch (err) { /* ignore */ }
			document.body.removeChild(ta);
			done();
		};
		if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done, fallback); } else { fallback(); }
	}

	/* ------------------------------------------------------------ menus and popovers */

	var openBtn = null;

	function panelOf(btn) { return document.getElementById(btn.getAttribute('data-tt-pop')); }

	function closePops(returnFocus) {
		if (!openBtn) { return; }
		var btn = openBtn, p = panelOf(btn);
		openBtn = null;
		btn.setAttribute('aria-expanded', 'false');
		if (p) { p.hidden = true; }
		if (returnFocus) { btn.focus(); }
	}

	function place(btn, p) {
		var r = btn.getBoundingClientRect(), vw = document.documentElement.clientWidth, vh = window.innerHeight;
		p.style.top = '0px'; p.style.left = '0px';
		var w = p.offsetWidth, h = p.offsetHeight, rtl = document.documentElement.dir === 'rtl';
		var left = rtl ? r.left : r.right - w;
		if (!rtl && w < r.width) { left = r.left; }
		left = Math.max(8, Math.min(left, vw - w - 8));
		var top = r.bottom + 6;
		if (top + h > vh - 8 && r.top - h - 6 > 8) { top = r.top - h - 6; }
		p.style.left = left + 'px';
		p.style.top = Math.max(8, top) + 'px';
	}

	function openPop(btn, focusFirst) {
		var p = panelOf(btn);
		if (!p) { return; }
		closePops();
		p.hidden = false;
		btn.setAttribute('aria-expanded', 'true');
		openBtn = btn;
		place(btn, p);
		var items = $$('a', p);
		if (items.length && (focusFirst || btn.getAttribute('aria-haspopup') === 'menu')) { items[focusFirst === 'last' ? items.length - 1 : 0].focus(); }
	}

	root.addEventListener('click', function (e) {
		var cp = e.target.closest('[data-tt-copycode]');
		if (cp) { e.preventDefault(); copy(cp.getAttribute('data-tt-copycode'), cp); return; }
		var tg = e.target.closest('[data-tt-pop]');
		if (tg) {
			e.preventDefault();
			if (openBtn === tg) { closePops(true); } else { openPop(tg); }
			return;
		}
		if (e.target.closest('.tt-pop a')) { closePops(); }
	});

	root.addEventListener('keydown', function (e) {
		var tg = e.target.closest && e.target.closest('[data-tt-pop][aria-haspopup]');
		if (tg && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
			e.preventDefault();
			openPop(tg, e.key === 'ArrowUp' ? 'last' : true);
			return;
		}
		var pop = e.target.closest && e.target.closest('.tt-pop');
		if (!pop) { return; }
		var items = $$('a', pop), i = items.indexOf(document.activeElement);
		if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
		else if (e.key === 'Home') { e.preventDefault(); items[0].focus(); }
		else if (e.key === 'End') { e.preventDefault(); items[items.length - 1].focus(); }
		else if (e.key === 'Tab') { closePops(); }
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && openBtn) { e.preventDefault(); closePops(true); }
	});
	document.addEventListener('click', function (e) {
		if (openBtn && !e.target.closest('.tt-pop') && !e.target.closest('[data-tt-pop]')) { closePops(); }
	});
	window.addEventListener('resize', function () { closePops(); });
	window.addEventListener('scroll', function (e) { if (!e.target.closest || !e.target.closest('.tt-pop')) { closePops(); } }, true);

	apply(true);
})();
