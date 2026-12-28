{* Aviso del límite en la ficha. front.js actualiza las unidades al añadir al carrito. *}
<div class="alert {if $limitador_remaining > 0}alert-info{else}alert-warning{/if} js-limitador" data-product="{$limitador_id_product|intval}" data-limit="{$limitador_limit|intval}">
  <strong>{l s='Límite de compra:' mod='limitadorunidades'}</strong>
  <span>{$limitador_message|escape:'html':'UTF-8'}</span>
  <div class="js-limitador-units"{if $limitador_units <= 0} style="display:none"{/if}>
    {l s='En tu carrito:' mod='limitadorunidades'} <strong class="js-limitador-current">{$limitador_units|intval}</strong>.
    {l s='Puedes añadir:' mod='limitadorunidades'} <strong class="js-limitador-remaining">{$limitador_remaining|intval}</strong>.
  </div>
  <div class="js-limitador-error" role="alert" style="display:none;font-weight:bold"></div>
</div>
