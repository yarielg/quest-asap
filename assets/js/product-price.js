(function () {
  'use strict';

  var elements = document.querySelectorAll('.quest-price[data-sku]');
  if (!elements.length) return;

  var dotFrames = ['', '.', '..', '...'];
  var dotIndex = 0;
  var dotEls = document.querySelectorAll('.quest-price__dots');
  var dotTimer = setInterval(function () {
    dotIndex = (dotIndex + 1) % dotFrames.length;
    dotEls.forEach(function (el) {
      el.textContent = dotFrames[dotIndex];
    });
  }, 400);

  var skus = [];
  elements.forEach(function (el) {
    var sku = el.getAttribute('data-sku');
    if (sku && skus.indexOf(sku) === -1) {
      skus.push(sku);
    }
  });

  if (!skus.length) {
    clearInterval(dotTimer);
    return;
  }

  var body = 'action=quest_get_price&nonce=' + questAsap.nonce;
  skus.forEach(function (sku) {
    body += '&skus[]=' + encodeURIComponent(sku);
  });

  var xhr = new XMLHttpRequest();
  xhr.open('POST', questAsap.ajaxUrl);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  xhr.onload = function () {
    clearInterval(dotTimer);
    var data;
    try { data = JSON.parse(xhr.responseText); } catch (e) {
      showContact();
      return;
    }

    if (!data.success || !data.data || !data.data.prices) {
      showContact();
      return;
    }

    var prices = data.data.prices;

    elements.forEach(function (el) {
      var sku = el.getAttribute('data-sku');
      var info = prices[sku];

      if (info && info.found && info.formatted) {
        el.innerHTML = '<span class="quest-price__value">' + escHtml(info.formatted) + '</span>';
      } else {
        noPrice(el);
      }
    });
  };
  xhr.onerror = function () {
    clearInterval(dotTimer);
    showContact();
  };
  xhr.send(body);

  function showContact() {
    elements.forEach(noPrice);
  }

  function noPrice(el) {
    if (isLoop(el)) {
      el.innerHTML = '';
    } else if (el.closest('.qt-single-options')) {
      el.textContent = '—';
    } else {
      replaceWithCta(el);
    }
  }

  function isLoop(el) {
    return !!el.closest('ul.products, .qt-tabs__carousel-track, .qt-new-products__grid, .related.products');
  }

  function replaceWithCta(el) {
    var url = el.getAttribute('data-contact') || '/contact-us/';
    var cta = document.createElement('div');
    cta.className = 'qt-single-contact-cta';
    cta.innerHTML = '<p>Interested in this product?</p>' +
      '<a href="' + escAttr(url) + '" class="qt-btn qt-btn--primary">Contact Us for Pricing' +
      ' <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>' +
      '</a>';
    el.replaceWith(cta);
  }

  function escHtml(str) {
    var el = document.createElement('span');
    el.textContent = str;
    return el.innerHTML;
  }

  function escAttr(str) {
    return str.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
})();
