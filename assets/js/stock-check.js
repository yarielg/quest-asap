(function () {
  'use strict';

  document.querySelectorAll('.quest-stock-check').forEach(function (container) {
    var sku = container.getAttribute('data-sku');
    var btn = container.querySelector('.quest-stock-check__btn');
    var input = container.querySelector('.quest-stock-check__input');
    var result = container.querySelector('.quest-stock-check__result');

    if (!btn || !input || !result) return;

    function checkStock() {
      var qty = parseInt(input.value, 10);
      if (!qty || qty < 1) {
        result.hidden = false;
        result.textContent = 'Enter a valid quantity.';
        result.className = 'quest-stock-check__result quest-stock-check__result--error';
        return;
      }

      btn.disabled = true;
      btn.textContent = 'Checking...';
      result.hidden = true;

      var body = 'action=quest_check_stock&nonce=' + questAsapStock.nonce
        + '&sku=' + encodeURIComponent(sku)
        + '&quantity=' + qty;

      var xhr = new XMLHttpRequest();
      xhr.open('POST', questAsapStock.ajaxUrl);
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      xhr.onload = function () {
        btn.disabled = false;
        btn.textContent = 'Check Stock';

        var data;
        try { data = JSON.parse(xhr.responseText); } catch (e) { return; }

        result.hidden = false;
        if (data.success && data.data) {
          result.textContent = data.data.message;
          result.className = 'quest-stock-check__result quest-stock-check__result--'
            + (data.data.available ? 'available' : 'unavailable');
        } else {
          result.textContent = 'Unable to check. Please contact us.';
          result.className = 'quest-stock-check__result quest-stock-check__result--error';
        }
      };
      xhr.onerror = function () {
        btn.disabled = false;
        btn.textContent = 'Check Stock';
        result.hidden = false;
        result.textContent = 'Connection error. Please try again.';
        result.className = 'quest-stock-check__result quest-stock-check__result--error';
      };
      xhr.send(body);
    }

    btn.addEventListener('click', checkStock);
    input.addEventListener('keypress', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        checkStock();
      }
    });
  });
})();
