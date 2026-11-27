/* Nitida Tables: "select all" checkbox of each source on the Move tables screen. */
document.querySelectorAll('.tt-migrate-all').forEach(function (a) {
	a.addEventListener('change', function () {
		a.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(function (c) { c.checked = a.checked; });
	});
});
