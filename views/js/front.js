/**
 * Mantiene al día el aviso del límite en la ficha de producto.
 * El límite lo aplica el servidor: aquí solo se informa.
 */
(function () {
  'use strict';

  function boxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.js-limitador'));
  }

  function showError(resp) {
    var errors = resp && resp.hasError && resp.errors ? [].concat(resp.errors) : [];
    boxes().forEach(function (box) {
      var target = box.querySelector('.js-limitador-error');
      target.textContent = errors.join(' ');
      target.style.display = errors.length ? '' : 'none';
    });
  }

  function refreshUnits(cart) {
    if (!cart || !cart.products) {
      return;
    }
    var products = Object.keys(cart.products).map(function (key) {
      return cart.products[key];
    });
    boxes().forEach(function (box) {
      var limit = parseInt(box.getAttribute('data-limit'), 10);
      var units = products.reduce(function (total, product) {
        var same = String(product.id_product) === box.getAttribute('data-product') && !product.is_gift;
        return total + (same ? parseInt(product.cart_quantity || product.quantity, 10) || 0 : 0);
      }, 0);
      var remaining = Math.max(0, limit - units);
      box.querySelector('.js-limitador-current').textContent = units;
      box.querySelector('.js-limitador-remaining').textContent = remaining;
      box.querySelector('.js-limitador-units').style.display = units > 0 ? '' : 'none';
      box.classList.toggle('alert-info', remaining > 0);
      box.classList.toggle('alert-warning', remaining <= 0);
    });
  }

  function init() {
    if (typeof window.prestashop === 'undefined' || typeof window.prestashop.on !== 'function') {
      return;
    }
    window.prestashop.on('updateCart', function (event) {
      var resp = event && event.resp;
      showError(resp);
      refreshUnits(resp && resp.cart);
    });
    window.prestashop.on('handleError', function (event) {
      if (event && event.eventType === 'addProductToCart') {
        showError(event.resp);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
