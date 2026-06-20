(function () {
  'use strict';

  var elements = document.querySelectorAll('.quest-price[data-sku]');
  if (!elements.length) return;

  var skus = [];
  elements.forEach(function (el) {
    var sku = el.getAttribute('data-sku');
    if (sku && skus.indexOf(sku) === -1) {
      skus.push(sku);
    }
  });

  if (!skus.length) return;

  var body = 'action=quest_get_price&nonce=' + questAsap.nonce;
  skus.forEach(function (sku) {
    body += '&skus[]=' + encodeURIComponent(sku);
  });

  var xhr = new XMLHttpRequest();
  xhr.open('POST', questAsap.ajaxUrl);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function () {
    var data;
    try { data = JSON.parse(xhr.responseText); } catch (e) { return; }

    if (!data.success || !data.data || !data.data.prices) return;

    var prices = data.data.prices;

    elements.forEach(function (el) {
      var sku = el.getAttribute('data-sku');
      var info = prices[sku];

      if (info && info.found && info.formatted) {
        el.innerHTML = '<span class="quest-price__value">' + escHtml(info.formatted) + '</span>';
      } else {
        el.innerHTML = '<span class="quest-price__call">Call for Price</span>';
      }
    });
  };
  xhr.onerror = function () {
    elements.forEach(function (el) {
      el.innerHTML = '<span class="quest-price__call">Call for Price</span>';
    });
  };
  xhr.send(body);

  function escHtml(str) {
    var el = document.createElement('span');
    el.textContent = str;
    return el.innerHTML;
  }
})();
