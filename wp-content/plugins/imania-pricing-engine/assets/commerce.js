(function () {
	'use strict';
	document.querySelectorAll('[data-imania-channel-field]').forEach(function (field) {
		var select = field.querySelector('select');
		var terms = field.querySelector('[data-imania-wholesale-terms]');
		function sync() { terms.hidden = select.value !== 'atacado'; }
		select.addEventListener('change', sync);
		sync();
	});

	var root = document.querySelector('.imania-single-product');
	var config = window.imaniaCommerce || {};
	if (!root || !root.querySelector('[data-imania-promotion]') || !config.ajaxUrl) { return; }
	var price = root.querySelector('.imania-single-product__price');
	var form = root.querySelector('form.cart');
	if (!price || !form) { return; }
	var original = price.querySelector('[data-imania-promotion]').outerHTML;
	var timer, sequence = 0;
	function render(html) {
		var current = price.querySelector('[data-imania-promotion]');
		if (current) { current.remove(); }
		price.insertAdjacentHTML('beforeend', html);
	}
	function schedule() {
		var version = ++sequence;
		clearTimeout(timer);
		var current = price.querySelector('[data-imania-promotion]');
		if (current) { current.setAttribute('aria-busy', 'true'); }
		timer = setTimeout(function () {
			var variation = form.querySelector('[name="variation_id"]');
			var id = form.querySelector('[name="product_id"], [name="add-to-cart"]');
			var quantity = form.querySelector('input.qty');
			if (variation && !Number(variation.value)) { render(original); return; }
			if (!id) { return; }
			fetch(config.ajaxUrl, {
				method: 'POST',
				body: new URLSearchParams({ action: 'imania_promotion_preview', nonce: config.nonce,
					product_id: variation ? variation.value : id.value, quantity: quantity ? quantity.value : 12 })
			}).then(function (response) { return response.json(); }).then(function (result) {
				if (version !== sequence) { return; }
				if (!result.success) { throw new Error(); }
				render(result.data.html);
			}).catch(function () {
				if (version !== sequence) { return; }
				render('<span class="imania-promotion" data-imania-promotion role="status"></span>');
				price.querySelector('[data-imania-promotion]').textContent = config.previewError;
			});
		}, 250);
	}
	form.addEventListener('input', schedule);
	form.addEventListener('change', schedule);
	if (window.jQuery) {
		window.jQuery(form).on('found_variation reset_data', schedule);
	}
	schedule();
})();
