(function () {
  'use strict';

  var testBtn = document.getElementById('quest-sap-test');
  var testResult = document.getElementById('quest-sap-test-result');
  var cacheBtn = document.getElementById('quest-sap-clear-cache');
  var cacheResult = document.getElementById('quest-sap-cache-result');

  function ajaxPost(action, resultEl, successMsg) {
    resultEl.textContent = 'Working...';
    resultEl.style.color = '#666';

    var xhr = new XMLHttpRequest();
    xhr.open('POST', questAsapAdmin.ajaxUrl);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function () {
      var data;
      try { data = JSON.parse(xhr.responseText); } catch (e) { return; }
      if (data.success) {
        resultEl.textContent = data.data.message;
        resultEl.style.color = 'green';
      } else {
        resultEl.textContent = data.data.message || 'Error';
        resultEl.style.color = 'red';
      }
    };
    xhr.onerror = function () {
      resultEl.textContent = 'Network error';
      resultEl.style.color = 'red';
    };
    xhr.send('action=' + action + '&nonce=' + questAsapAdmin.nonce);
  }

  if (testBtn) {
    testBtn.addEventListener('click', function () {
      ajaxPost('quest_test_connection', testResult);
    });
  }

  if (cacheBtn) {
    cacheBtn.addEventListener('click', function () {
      ajaxPost('quest_clear_cache', cacheResult);
    });
  }
})();
