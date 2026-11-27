(function () {
	'use strict';
	var __ = wp.i18n.__, _n = wp.i18n._n, sprintf = wp.i18n.sprintf;
	var cfg = window.nitidaTablesAdmin || {};
	var root = document.querySelector('.tt-new');
	if (!root) { return; }
	root.classList.add('tt-js');

	var panels = [].slice.call(root.querySelectorAll('[data-panel]'));
	var openers = [].slice.call(root.querySelectorAll('[data-tt-open]'));

	function show(id, focus) {
		panels.forEach(function (p) { p.classList.toggle('tt-hidden', p.getAttribute('data-panel') !== id); });
		openers.forEach(function (b) { b.setAttribute('aria-expanded', b.getAttribute('data-tt-open') === id ? 'true' : 'false'); });
		if (focus) {
			var p = root.querySelector('[data-panel="' + id + '"]'), f = p && p.querySelector('input[type="text"], textarea');
			if (p && p.scrollIntoView) { p.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
			if (f) { f.focus({ preventScroll: true }); }
		}
	}
	openers.forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-tt-open'), true); }); });
	var start = (location.hash || '').replace('#', '');
	show(openers.some(function (b) { return b.getAttribute('data-tt-open') === start; }) ? start : 'blank', false);

	// Steppers (without JavaScript the number fields still work).
	[].forEach.call(root.querySelectorAll('[data-tt-stepper]'), function (s) {
		var input = s.querySelector('input');
		[].forEach.call(s.querySelectorAll('button'), function (b) {
			b.hidden = false;
			b.addEventListener('click', function () {
				var min = +input.min || 1, max = +input.max || 500, v = (parseInt(input.value, 10) || min) + (+b.getAttribute('data-step'));
				input.value = Math.max(min, Math.min(max, v));
			});
		});
	});

	// Template filters and Pro notes.
	var filters = root.querySelector('[data-tt-filters]');
	if (filters) {
		filters.hidden = false;
		filters.addEventListener('click', function (e) {
			var b = e.target.closest('button[data-cat]');
			if (!b) { return; }
			[].forEach.call(filters.querySelectorAll('button'), function (x) { var on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
			[].forEach.call(root.querySelectorAll('.tt-tpl'), function (t) { t.hidden = !!b.getAttribute('data-cat') && t.getAttribute('data-cat') !== b.getAttribute('data-cat'); });
		});
	}
	// Paste: live preview of the parsed rows.
	var form = root.querySelector('[data-tt-pasteform]');
	if (!form) { return; }
	var ta = form.querySelector('textarea'), hidden = form.querySelector('input[name="tt_html"]'), status = form.querySelector('.tt-paste-status');
	var prev = form.querySelector('[data-tt-preview]'), scroll = prev.querySelector('.tt-prev-scroll'), foot = form.querySelector('[data-tt-pastefoot]');
	var timer = 0, seq = 0;

	function plain(html) { return new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html').body.textContent || ''; }
	function reset(msg, err) {
		prev.hidden = true; foot.hidden = true; scroll.textContent = '';
		status.textContent = msg || ''; status.classList.toggle('is-err', !!err); status.classList.remove('is-ok');
	}
	function draw(data) {
		var rows = data.length, cols = data[0] ? data[0].length : 0, maxR = 8, maxC = 8, t = document.createElement('table');
		data.slice(0, maxR).forEach(function (r, i) {
			var tr = t.insertRow();
			r.slice(0, maxC).forEach(function (c) { var cell = document.createElement(i === 0 ? 'th' : 'td'); cell.textContent = plain(String(c)); tr.appendChild(cell); });
		});
		scroll.textContent = ''; scroll.appendChild(t);
		if (rows > maxR || cols > maxC) {
			var more = document.createElement('p'); more.className = 'tt-prev-more';
			more.textContent = __('Showing the first rows and columns. The whole table will be created.', 'nitida-tables');
			scroll.appendChild(more);
		}
		prev.hidden = false; foot.hidden = false;
		status.classList.remove('is-err'); status.classList.add('is-ok');
		status.textContent = sprintf(__('Table detected: %1$d rows, %2$d columns.', 'nitida-tables'), rows, cols);
	}
	function parse() {
		var text = hidden.value || ta.value, me = ++seq;
		if (!text.replace(/\s+/g, '')) { reset(''); return; }
		var fd = new FormData();
		fd.append('action', 'nitida_tables_parse'); fd.append('_wpnonce', cfg.nonce); fd.append('text', text);
		fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
			if (me !== seq) { return; }
			if (res && res.success && res.data && res.data.data && res.data.data.length) { draw(res.data.data); }
			else { reset((res && res.data && res.data.error) || __('We could not read a table from this text.', 'nitida-tables'), true); }
		}).catch(function () { if (me === seq) { reset(__('We could not read a table from this text.', 'nitida-tables'), true); } });
	}
	function later(ms) { clearTimeout(timer); timer = setTimeout(parse, ms); }
	ta.addEventListener('input', function () { later(400); });
	ta.addEventListener('paste', function () { later(80); });
})();
