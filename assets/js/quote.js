(function () {
  'use strict';

  // Add to Quote buttons (single product + loop)
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.quest-add-to-quote');
    if (!btn) return;

    var productId = btn.getAttribute('data-product-id');
    // Only the single-product form has a qty field; loop and options-table buttons add 1 (editable on the quote page)
    var actions = btn.closest('.quest-quote-actions');
    var qtyInput = actions ? actions.querySelector('.quest-quote-actions__input') : null;
    var quantity = qtyInput ? parseInt(qtyInput.value, 10) || 1 : 1;
    var doneText = btn.getAttribute('data-done-text') || 'Update Quote';

    btn.disabled = true;
    var originalText = btn.textContent;
    btn.textContent = 'Adding...';

    post('quest_add_to_quote', { product_id: productId, quantity: quantity }, function (data) {
      btn.disabled = false;
      if (data.success) {
        btn.textContent = 'Added!';
        btn.classList.add('quest-add-to-quote--added');
        showToast(data.data.message, data.data.count);
        setTimeout(function () {
          btn.textContent = doneText;
          btn.classList.remove('quest-add-to-quote--added');
        }, 2000);
      } else {
        btn.textContent = originalText;
        alert(data.data.message || 'Error');
      }
    });
  });

  // Remove from Quote
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.quest-remove-from-quote');
    if (!btn) return;

    var productId = btn.getAttribute('data-product-id');
    var row = btn.closest('.quest-quote-item');

    btn.disabled = true;
    post('quest_remove_from_quote', { product_id: productId }, function (data) {
      if (data.success && row) {
        row.style.opacity = '0';
        setTimeout(function () {
          row.remove();
          updateEmptyState();
        }, 300);
      }
    });
  });

  // Update quantity
  document.addEventListener('change', function (e) {
    if (!e.target.classList.contains('quest-quote-qty-input')) return;

    var productId = e.target.getAttribute('data-product-id');
    var quantity = parseInt(e.target.value, 10) || 1;

    post('quest_update_quote_qty', { product_id: productId, quantity: quantity });
  });

  // Submit Quote
  var submitBtn = document.getElementById('quest-submit-quote');
  if (submitBtn) {
    submitBtn.addEventListener('click', function () {
      if (!confirm('Submit this quote request? Our team will contact you with pricing.')) return;

      var notes = document.getElementById('quest-quote-notes');
      this.disabled = true;
      this.textContent = 'Submitting...';

      post('quest_submit_quote', { notes: notes ? notes.value : '' }, function (data) {
        if (data.success) {
          var container = document.querySelector('.quest-quote-page');
          if (container) {
            container.innerHTML = '<div class="quest-quote-success">'
              + '<h2>Quote Submitted!</h2>'
              + '<p>' + data.data.message + '</p>'
              + '<a href="' + questQuote.loginUrl + '" class="qt-btn qt-btn--primary">Back to Dashboard</a>'
              + '</div>';
          }
        } else {
          submitBtn.disabled = false;
          submitBtn.textContent = 'Submit Quote Request';
          alert(data.data.message || 'Error submitting quote.');
        }
      });
    });
  }

  function post(action, params, callback) {
    var body = 'action=' + action + '&nonce=' + questQuote.nonce;
    for (var key in params) {
      body += '&' + key + '=' + encodeURIComponent(params[key]);
    }

    var xhr = new XMLHttpRequest();
    xhr.open('POST', questQuote.ajaxUrl);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function () {
      var data;
      try { data = JSON.parse(xhr.responseText); } catch (e) { return; }
      if (callback) callback(data);
    };
    xhr.send(body);
  }

  function showToast(message, count) {
    var existing = document.querySelector('.quest-quote-toast');
    if (existing) existing.remove();

    var toast = document.createElement('div');
    toast.className = 'quest-quote-toast';
    toast.innerHTML = '<div class="quest-quote-toast__icon">'
      + '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>'
      + '</div>'
      + '<div class="quest-quote-toast__text">'
      + '<strong>' + escHtml(message) + '</strong>'
      + '<span>' + count + ' item' + (count !== 1 ? 's' : '') + ' in your quote</span>'
      + '</div>'
      + '<a href="' + questQuote.quoteUrl + '" class="quest-quote-toast__link">View Quote &rarr;</a>';

    document.body.appendChild(toast);
    setTimeout(function () { toast.classList.add('quest-quote-toast--visible'); }, 10);
    setTimeout(function () {
      toast.classList.remove('quest-quote-toast--visible');
      setTimeout(function () { toast.remove(); }, 300);
    }, 5000);
  }

  function escHtml(str) {
    var el = document.createElement('span');
    el.textContent = str;
    return el.innerHTML;
  }

  function updateEmptyState() {
    var items = document.querySelectorAll('.quest-quote-item');
    if (items.length === 0) {
      var list = document.querySelector('.quest-quote-list');
      if (list) {
        list.innerHTML = '<div class="quest-quote-empty"><p>Your quote is empty. Browse our products to add items.</p></div>';
      }
      var footer = document.querySelector('.quest-quote-footer');
      if (footer) footer.style.display = 'none';
    }
  }
})();
