(function () {
	'use strict';
	var $ = function (id) { return document.getElementById(id); };
	var start = $('litewebp-bulk-start'), stop = $('litewebp-bulk-stop'), clean = $('litewebp-bulk-clean'), msg = $('litewebp-bulk-msg');
	if (!start) { return; }
	var running = false, cancel = false;

	function post(action, data) {
		var fd = new FormData();
		fd.append('action', action); fd.append('nonce', LITEWEBP_BULK.nonce);
		Object.keys(data || {}).forEach(function (k) { [].concat(data[k]).forEach(function (v) { fd.append(k + (Array.isArray(data[k]) ? '[]' : ''), v); }); });
		return fetch(LITEWEBP_BULK.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}
	function fmt(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB'; }
	function bar(p) { document.querySelector('.litewebp-progress').hidden = false; document.querySelector('.litewebp-bar span').style.width = p + '%'; }

	start.onclick = function () {
		if (running) { return; }
		running = true; cancel = false; start.disabled = true; stop.hidden = false; msg.textContent = 'Looking for images…';
		post('litewebp_bulk_ids').then(function (r) {
			var ids = (r.data && r.data.ids) || [];
			if (!ids.length) { msg.textContent = 'Nothing to convert — all older images are already handled.'; return finish(); }
			var done = 0, inB = 0, outB = 0, errs = 0, lastErr = '';
			(function next() {
				if (cancel || done >= ids.length) {
					msg.textContent = (cancel ? 'Stopped. ' : 'Finished. ') + done + ' / ' + ids.length + ' images, ' + fmt(inB) + ' → ' + fmt(outB) + (errs ? ' · ' + errs + ' problem(s): ' + lastErr : '') + '. Reload the page to see the totals.';
					return finish();
				}
				var batch = ids.slice(done, done + 2);
				post('litewebp_bulk_run', { ids: batch }).then(function (res) {
					if (!res.success) { msg.textContent = 'Error: ' + (res.data || 'request failed'); return finish(); }
					Object.keys(res.data).forEach(function (k) { var x = res.data[k]; inB += x.in || 0; outB += x.out || 0; if (x.status === 'error') { errs++; lastErr = x.msg; } });
					done += batch.length; bar(done / ids.length * 100);
					msg.textContent = 'Converting… ' + done + ' / ' + ids.length + ' · ' + fmt(inB) + ' → ' + fmt(outB);
					next();
				}).catch(function () { msg.textContent = 'The server stopped responding (timeout?). Press the button again to continue where it left off.'; finish(); });
			})();
		});
	};
	stop.onclick = function () { cancel = true; };
	function finish() { running = false; start.disabled = false; stop.hidden = true; }

	clean.onclick = function () {
		if (!confirm('Delete all converted copies created by the bulk tool? Your original images are not touched.')) { return; }
		post('litewebp_bulk_clean').then(function (r) { msg.textContent = r.success ? 'Removed ' + r.data.deleted + ' converted file(s) for ' + r.data.attachments + ' image(s).' : 'Failed.'; });
	};
})();
