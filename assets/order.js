(function ($) {
	function messageFrom(res, fallback) {
		if (res && res.data && res.data.message) {
			return res.data.message;
		}
		return fallback;
	}

	$(document).on('click', '.dale-manual-sync-btn', function (event) {
		event.preventDefault();
		var i18n = window.daleEnterpriseConnectOrder || {};
		var $btn = $(this);
		var orderId = $btn.data('order-id');
		var nonce = $btn.data('nonce');
		var originalHtml = $btn.html();

		$btn.prop('disabled', true).text(i18n.sending || 'Sending...');

		$.ajax({
			url: i18n.ajaxUrl,
			type: 'POST',
			data: {
				action: 'dale_manual_sync_order_ajax',
				order_id: orderId,
				nonce: nonce
			}
		}).done(function (res) {
			if (res && res.success) {
				window.alert(messageFrom(res, i18n.successFallback || 'Synced.'));
				window.location.reload();
				return;
			}
			window.alert(messageFrom(res, i18n.errorFallback || 'Error.'));
			$btn.prop('disabled', false).html(originalHtml);
		}).fail(function (xhr, status, error) {
			window.alert((i18n.transportError || 'Request failed.') + ' ' + error);
			$btn.prop('disabled', false).html(originalHtml);
		});
	});
})(jQuery);
