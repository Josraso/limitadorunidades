{* Límites por producto: alta y lista *}
<form class="form-horizontal" action="{$limitador_url|escape:'html':'UTF-8'}" method="post" autocomplete="off">
  <div class="panel">
    <div class="panel-heading"><i class="icon-shopping-cart"></i> {l s='Añadir o cambiar un límite' mod='limitadorunidades'}</div>
    <div class="form-group">
      <label class="control-label col-lg-3 required" for="limitador_search">{l s='Producto' mod='limitadorunidades'}</label>
      <div class="col-lg-6" style="position:relative">
        <input type="text" id="limitador_search" class="form-control" data-url="{$limitador_url|escape:'html':'UTF-8'}"
          data-empty="{l s='No hay productos que coincidan' mod='limitadorunidades'}"
          data-fail="{l s='No se ha podido buscar: el servidor no ha respondido correctamente. Recarga la página.' mod='limitadorunidades'}">
        <input type="hidden" id="limitador_product" name="limitador_product" value="">
        <div id="limitador_results" class="list-group" style="display:none;position:absolute;left:5px;right:5px;z-index:1000;max-height:300px;overflow:auto"></div>
        <p class="help-block">{l s='Busca por nombre, referencia o ID y elige el producto de la lista.' mod='limitadorunidades'}</p>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3 required" for="limitador_max">{l s='Unidades máximas por pedido' mod='limitadorunidades'}</label>
      <div class="col-lg-2">
        <input type="number" id="limitador_max" name="limitador_max" class="form-control" min="1" required>
      </div>
      <div class="col-lg-9 col-lg-offset-3">
        <p class="help-block">{l s='Se suman todas las combinaciones del producto. Si ya tenía límite, se cambia por el nuevo.' mod='limitadorunidades'}</p>
      </div>
    </div>
    <div class="panel-footer">
      <button type="submit" name="submitAddProductLimit" value="1" class="btn btn-primary pull-right"><i class="icon-save"></i> {l s='Guardar límite' mod='limitadorunidades'}</button>
    </div>
  </div>
</form>

<form action="{$limitador_url|escape:'html':'UTF-8'}" method="post">
  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Productos con límite' mod='limitadorunidades'} <span class="badge">{$limitador_limits|count}</span></div>
    {if $limitador_limits}
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>{l s='ID' mod='limitadorunidades'}</th>
              <th>{l s='Producto' mod='limitadorunidades'}</th>
              <th>{l s='Referencia' mod='limitadorunidades'}</th>
              <th>{l s='Unidades máximas' mod='limitadorunidades'}</th>
              <th>{l s='Estado' mod='limitadorunidades'}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$limitador_limits item=row}
              <tr>
                <td>{$row.id_product|intval}</td>
                <td>{if $row.name}{$row.name|escape:'html':'UTF-8'}{else}<em>{l s='Producto borrado o sin nombre en esta tienda' mod='limitadorunidades'}</em>{/if}</td>
                <td>{$row.reference|escape:'html':'UTF-8'}</td>
                <td>{$row.max_units|intval}</td>
                <td>{if $row.active}<span class="label label-success">{l s='Activo' mod='limitadorunidades'}</span>{else}<span class="label label-default">{l s='Inactivo' mod='limitadorunidades'}</span>{/if}</td>
                <td class="text-right">
                  <button type="submit" name="submitDeleteProductLimit" value="{$row.id_limitador|intval}" class="btn btn-default btn-sm js-limitador-delete" data-confirm="{l s='¿Quitar el límite de este producto?' mod='limitadorunidades'}"><i class="icon-trash"></i> {l s='Quitar' mod='limitadorunidades'}</button>
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {else}
      <div class="alert alert-info">{l s='Todavía no hay productos con límite. Añade el primero con el buscador de arriba.' mod='limitadorunidades'}</div>
    {/if}
  </div>
</form>
<script src="{$limitador_js|escape:'html':'UTF-8'}"></script>
