/* LiteWebP: optional per-upload overrides (Media → Add New and the media modal, incl. Elementor). */
(function ($) {
	'use strict';
	var state = { on: false, format: 'webp', width: '', height: '', fit: 'inside', quality: '' };

	function apply(params) {
		['litewebp_override', 'litewebp_nonce', 'litewebp_format', 'litewebp_width', 'litewebp_height', 'litewebp_fit', 'litewebp_quality'].forEach(function (k) { delete params[k]; });
		if (!state.on) { return; }
		params.litewebp_override = 1;
		params.litewebp_nonce = (window.LITEWEBP_UPLOAD && window.LITEWEBP_UPLOAD.nonce) || '';
		params.litewebp_format = state.format;
		params.litewebp_width = state.width;
		params.litewebp_height = state.height;
		params.litewebp_fit = state.fit;
		if (state.quality) { params.litewebp_quality = state.quality; }
	}

	function hook(up) {
		if (!up || up.__litewebp) { return; }
		up.__litewebp = true;
		up.bind('BeforeUpload', function (u) { u.settings.multipart_params = u.settings.multipart_params || {}; apply(u.settings.multipart_params); });
	}

	// media modal uploaders (wp.Uploader)
	if (window.wp && wp.Uploader && wp.Uploader.prototype) {
		var origInit = wp.Uploader.prototype.init;
		wp.Uploader.prototype.init = function () {
			if (origInit) { origInit.apply(this, arguments); }
			hook(this.uploader);
		};
	}
	// legacy page (Media → Add New)
	$(window).on('load', function () { if (window.uploader) { hook(window.uploader); } });
	$(function () { setTimeout(function () { if (window.uploader) { hook(window.uploader); } }, 500); });

	// UI (event delegation: the panel can exist several times in the DOM)
	$(document).on('change', '.litewebp-on', function () {
		state.on = this.checked;
		if (state.on) { $(this).closest('.litewebp-panel').find('.litewebp-f').each(function () { state[$(this).data('k')] = $(this).val(); }); }
		$('.litewebp-on').prop('checked', state.on);
		$('.litewebp-fields').prop('hidden', !state.on);
	});
	$(document).on('input change', '.litewebp-f', function () {
		var k = $(this).data('k'), v = $(this).val();
		state[k] = v;
		$('.litewebp-f[data-k="' + k + '"]').not(this).val(v);
	});
})(jQuery);
