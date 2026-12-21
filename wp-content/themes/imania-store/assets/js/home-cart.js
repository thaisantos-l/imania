(function () {
	'use strict';
	var config = window.imaniaHomeCart || {};
	// One session cart request at a time, including clicks on different cards.
	var queue = Promise.resolve();
	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-imania-quick-add]');
		if (!button || !config.ajaxUrl) { return; }
		event.preventDefault();
		if (button.getAttribute('aria-disabled') === 'true') { return; }
		var notice = button.parentElement.querySelector('[data-imania-quick-notice]');
		button.setAttribute('aria-disabled', 'true');
		button.setAttribute('aria-busy', 'true');
		button.classList.remove('is-success', 'is-error');
		queue = queue.then(function () {
			return fetch(config.ajaxUrl, {method: 'POST', body: new URLSearchParams({
				action: 'imania_single_add_to_cart', nonce: config.nonce,
				product_id: button.dataset.productId, quantity: button.dataset.quantity
			})}).then(function (response) { return response.json(); }).then(function (result) {
				if (!result.success) { throw new Error(result.data && result.data.message || config.error); }
				button.classList.add('is-success');
				notice.textContent = result.data.message;
				if (window.imaniaUpdateCartBadge) { window.imaniaUpdateCartBadge(result.data.count); }
				if (window.imaniaRenderCartDrawer && result.data.drawerHtml) { window.imaniaRenderCartDrawer(result.data.drawerHtml, result.data.count); }
				else if (window.imaniaRefreshCartDrawer) { return window.imaniaRefreshCartDrawer(); }
			}).catch(function (error) {
				button.classList.add('is-error');
				notice.textContent = error.message || config.error;
			}).finally(function () {
				button.removeAttribute('aria-disabled');
				button.removeAttribute('aria-busy');
			});
		});
	});
})();
