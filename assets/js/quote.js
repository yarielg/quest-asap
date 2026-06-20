(function () {
  'use strict';

  // Add to Quote buttons (single product + loop)
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.quest-add-to-quote');
    if (!btn) return;

    var productId = btn.getAttribute('data-product-id');
    var qtyInput = document.getElementById('quest-quote-qty');
    var quantity = qtyInput ? parseInt(qtyInput.value, 10) || 1 : 1;

    btn.disabled = true;
    var originalText = btn.textContent;
    btn.textContent = 'Adding...';

    post('quest_add_to_quote', { product_id: productId, quantity: quantity }, function (data) {
      btn.disabled = false;
      if (data.success) {
        btn.textContent = 'Added!';
        btn.classList.add('quest-add-to-quote--added');
        setTimeout(function () {
          btn.textContent = 'Update Quote';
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
