/** Configuración del módulo: buscador de productos y confirmación al quitar un límite. */
(function () {
  'use strict';

  var input = document.getElementById('limitador_search');
  var hidden = document.getElementById('limitador_product');
  var results = document.getElementById('limitador_results');
  var timer = null;
  var request = 0;

  function hide() {
    results.style.display = 'none';
  }

  function note(text) {
    results.innerHTML = '';
    var item = document.createElement('span');
    item.className = 'list-group-item';
    item.textContent = text;
    results.appendChild(item);
    results.style.display = 'block';
  }

  function show(products) {
    if (!products.length) {
      note(input.getAttribute('data-empty'));
      return;
    }
    results.innerHTML = '';
    products.forEach(function (product) {
      var item = document.createElement('a');
      item.href = '#';
      item.className = 'list-group-item';
      item.textContent = product.text;
      // mousedown: con click, la lista se cierra antes de elegir (PS 9)
      item.addEventListener('mousedown', function (event) {
        event.preventDefault();
        hidden.value = product.id;
        input.value = product.text;
        hide();
      });
      item.addEventListener('click', function (event) {
        event.preventDefault();
      });
      results.appendChild(item);
    });
    results.style.display = 'block';
  }

  function search() {
    var query = input.value.trim();
    var current = ++request;
    if (query.length < 2 && !/^\d+$/.test(query)) {
      hide();
      return;
    }
    var url = input.getAttribute('data-url');
    url += (url.indexOf('?') === -1 ? '?' : '&') + 'limitador_search=' + encodeURIComponent(query);
    fetch(url, {credentials: 'same-origin'})
      .then(function (response) {
        return response.json();
      })
      .then(function (products) {
        if (current === request) {
          show(products);
        }
      })
      .catch(function () {
        if (current === request) {
          note(input.getAttribute('data-fail'));
        }
      });
  }

  if (input) {
    input.addEventListener('input', function () {
      hidden.value = '';
      clearTimeout(timer);
      timer = setTimeout(search, 300);
    });
    input.addEventListener('blur', hide);
  }

  Array.prototype.forEach.call(document.querySelectorAll('.js-limitador-delete'), function (button) {
    button.addEventListener('click', function (event) {
      if (!window.confirm(button.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });
})();
