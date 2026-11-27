/* Preview frame: reports the document height to the editor (the frame is sandboxed, so postMessage is the only way). */
(function () {
	function s() { parent.postMessage({ nitidaTablesPreviewHeight: document.documentElement.scrollHeight }, '*'); }
	addEventListener('load', s);
	if (window.ResizeObserver) { new ResizeObserver(s).observe(document.body); }
	document.addEventListener('click', function () { setTimeout(s, 0); });
	document.addEventListener('input', s);
	s();
})();
