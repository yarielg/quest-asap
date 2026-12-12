(function () {
  'use strict';

  var modal = document.getElementById('quest-stock-modal');
  if (!modal) return;

  var productName = document.getElementById('quest-stock-product-name');
  var productSku = document.getElementById('quest-stock-product-sku');
  var qtyInput = document.getElementById('quest-stock-modal-qty');
  var checkBtn = document.getElementById('quest-stock-modal-check');
  var resultBox = document.getElementById('quest-stock-modal-result');
  var resultIcon = document.getElementById('quest-stock-result-icon');
  var resultText = document.getElementById('quest-stock-result-text');
  var resultMsg = document.getElementById('quest-stock-result-msg');
  var currentSku = '';

  // Open modal
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('.js-stock-modal-open');
    if (!trigger) return;

    currentSku = trigger.getAttribute('data-sku');
    var name = trigger.getAttribute('data-product');

    productName.textContent = name || '';
    productSku.textContent = 'SKU: ' + currentSku;
    qtyInput.value = '1';
    resultBox.hidden = true;
    checkBtn.disabled = false;
    checkBtn.textContent = 'Check Stock';

    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    qtyInput.focus();
  });

  // Close modal
  document.addEventListener('click', function (e) {
    if (e.target.closest('.js-stock-modal-close')) {
      closeModal();
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) {
      closeModal();
    }
  });

  function closeModal() {
    modal.hidden = true;
    document.body.style.overflow = '';
  }

  // Check stock
  if (checkBtn) {
    checkBtn.addEventListener('click', doCheck);
  }

  if (qtyInput) {
    qtyInput.addEventListener('keypress', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        doCheck();
      }
    });
  }

  function doCheck() {
    var qty = parseInt(qtyInput.value, 10);
    if (!qty || qty < 1) {
      showResult('error', 'Invalid', 'Please enter a valid quantity.');
      return;
    }

    checkBtn.disabled = true;
    checkBtn.textContent = 'Checking...';
    resultBox.hidden = true;

    var body = 'action=quest_check_stock&nonce=' + questAsapStock.nonce
      + '&sku=' + encodeURIComponent(currentSku)
      + '&quantity=' + qty;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', questAsapStock.ajaxUrl);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function () {
      checkBtn.disabled = false;
      checkBtn.textContent = 'Check Again';

      var data;
      try { data = JSON.parse(xhr.responseText); } catch (e) { return; }

      if (data.success && data.data) {
        if (data.data.available) {
          showResult('available', 'In Stock',
            qty + ' unit' + (qty > 1 ? 's' : '') + ' available for immediate shipment.');
        } else {
          showResult('unavailable', 'Limited Availability',
            'The requested quantity is not currently in stock. Contact us for lead time and availability.');
        }
      } else {
        showResult('error', 'Unable to Check',
          'We could not verify stock at this time. Please contact our sales team.');
      }
    };
    xhr.onerror = function () {
      checkBtn.disabled = false;
      checkBtn.textContent = 'Check Again';
      showResult('error', 'Connection Error', 'Please try again or contact us directly.');
    };
    xhr.send(body);
  }

  function showResult(type, title, message) {
    var icons = {
      available: '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
      unavailable: '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
      error: '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>'
    };

    resultIcon.innerHTML = icons[type] || icons.error;
    resultIcon.className = 'quest-stock-modal__result-icon quest-stock-modal__result-icon--' + type;
    resultText.textContent = title;
    resultText.className = 'quest-stock-modal__result-text quest-stock-modal__result-text--' + type;
    resultMsg.textContent = message;
    resultBox.hidden = false;
  }

  // Variable products: point the button at the option picked in the dropdown (WooCommerce fires jQuery events)
  if (window.jQuery) {
    window.jQuery(document)
      .on('found_variation', '.variations_form', function (e, variation) {
        var wrap = document.querySelector('.js-stock-variation');
        if (!wrap) return;
        var btn = wrap.querySelector('.js-stock-modal-open');
        btn.setAttribute('data-sku', variation.sku || '');
        wrap.hidden = !variation.sku;
      })
      .on('reset_data hide_variation', '.variations_form', function () {
        var wrap = document.querySelector('.js-stock-variation');
        if (wrap) wrap.hidden = true;
      });
  }
})();
