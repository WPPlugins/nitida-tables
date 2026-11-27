/* Nitida Tables settings screen: tabs, color controls, live preview. */
(function () {
	'use strict';
	var form = document.getElementById('tt-settings-form');
	if (!form) { return; }
	var C = window.nitidaTablesAdmin || {};
	var q = function (s, r) { return (r || document).querySelector(s); };
	var qa = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };

	/* Tabs (no reload; the URL keeps the tab so a refresh lands on it). */
	var preview = q('#tt-settings-preview'), foot = q('#tt-settings-foot'), tabInput = q('#tt-settings-tab');
	function showTab(name) {
		qa('.tt-tab').forEach(function (t) {
			var on = t.getAttribute('data-tab') === name;
			t.classList.toggle('is-on', on);
			if (on) { t.setAttribute('aria-current', 'page'); } else { t.removeAttribute('aria-current'); }
		});
		qa('.tt-panel').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== name; });
		var tools = name === 'tools';
		if (preview) { preview.hidden = tools; }
		if (foot) { foot.hidden = tools; }
		form.hidden = tools;
		var layout = form.parentNode;
		if (layout) { layout.classList.toggle('is-tools', tools); }
		if (!tools) { fit(); }
		if (tabInput) { tabInput.value = name; }
		try { var u = new URL(window.location.href); u.searchParams.set('tab', name); window.history.replaceState(null, '', u.toString()); } catch (e) { /* ignore */ }
	}
	qa('.tt-tab').forEach(function (t) {
		t.addEventListener('click', function (e) { e.preventDefault(); showTab(t.getAttribute('data-tab')); });
	});

	/* Accent color: theme color toggle, picker, swatches and the text field stay in sync. */
	var useTheme = q('#tt-accent-theme'), row = q('#tt-accent-row'), picker = q('#tt-accent-picker'), text = q('#tt-accent');
	function setColor(v) { text.value = v; if (/^#[0-9a-f]{6}$/i.test(v)) { picker.value = v; } changed(); }
	if (useTheme) {
		useTheme.addEventListener('change', function () {
			row.hidden = useTheme.checked;
			if (useTheme.checked) { text.value = ''; } else if (!text.value) { text.value = picker.value; }
			changed();
		});
		picker.addEventListener('input', function () { setColor(picker.value); });
		qa('.tt-swatch').forEach(function (b) { b.addEventListener('click', function () { setColor(b.getAttribute('data-color')); }); });
	}

	/* Radius output, dark-mode selector field. */
	var radius = q('input[name="radius"]'), out = q('#tt-radius-out');
	if (radius && out) { radius.addEventListener('input', function () { out.textContent = radius.value + ' px'; }); }
	var darkField = q('#tt-dark-selector-field');
	qa('input[name="dark_mode"]').forEach(function (r) {
		r.addEventListener('change', function () { if (darkField) { darkField.hidden = r.value !== 'selector' || !r.checked; } });
	});

	/* Unsaved changes. */
	function snapshot() { var p = new URLSearchParams(new FormData(form)); p.delete('tab'); return p.toString(); }
	var dirtyNote = q('#tt-settings-dirty'), initial = snapshot(), saving = false;
	function isDirty() { return snapshot() !== initial; }
	form.addEventListener('submit', function () { saving = true; });
	window.addEventListener('beforeunload', function (e) { if (!saving && isDirty()) { e.preventDefault(); e.returnValue = ''; } });

	/* Live preview. */
	var iframe = q('#tt-settings-iframe'), frame = q('#tt-settings-frame'), timer = null, seq = 0;
	function refresh() {
		if (!iframe || !C.ajaxUrl) { return; }
		var n = ++seq, fd = new FormData(form);
		fd.set('action', 'nitida_tables_settings_preview');
		fd.set('_wpnonce', C.nonce);
		fetch(C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (res) { if (n === seq && res && res.success) { iframe.src = res.data.url; } })
			.catch(function () { /* the preview is optional */ });
	}
	function changed() {
		if (dirtyNote) { dirtyNote.hidden = !isDirty(); }
		clearTimeout(timer);
		timer = setTimeout(refresh, 250);
	}
	form.addEventListener('input', changed);
	form.addEventListener('change', changed);
	/* Desktop preview: draw at a desktop width and scale it down to the column; phone: real 390px. */
	var DESKTOP = 760, lastH = 300;
	function fit() {
		if (!iframe || !frame) { return; }
		var phone = frame.classList.contains('is-phone');
		/* Narrow column (phones): a scaled-down desktop view would be unreadable, so draw at the real width. */
		if (phone || frame.parentNode.clientWidth < 480) {
			iframe.style.width = '100%';
			iframe.style.transform = '';
			iframe.style.height = (lastH + 4) + 'px';
			frame.style.height = '';
			return;
		}
		var scale = Math.min(1, frame.clientWidth / DESKTOP);
		iframe.style.width = DESKTOP + 'px';
		iframe.style.transformOrigin = '0 0';
		iframe.style.transform = 'scale(' + scale + ')';
		iframe.style.height = (lastH + 4) + 'px';
		frame.style.height = Math.ceil((lastH + 4) * scale) + 'px';
	}
	window.addEventListener('resize', fit);
	window.addEventListener('message', function (e) {
		if (!iframe || e.source !== iframe.contentWindow || !e.data || typeof e.data.nitidaTablesPreviewHeight !== 'number') { return; }
		lastH = Math.min(e.data.nitidaTablesPreviewHeight, 3000);
		fit();
	});
	qa('[data-device]', preview || document).forEach(function (b) {
		b.addEventListener('click', function () {
			qa('[data-device]', preview).forEach(function (x) {
				x.classList.toggle('is-on', x === b);
				x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
			});
			frame.classList.toggle('is-phone', b.getAttribute('data-device') === 'phone');
			fit();
		});
	});
	fit();
	refresh();
})();
