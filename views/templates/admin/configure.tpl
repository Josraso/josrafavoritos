{*
 * Josra Favoritos — página de configuración (Módulos > Configurar)
 *}
<div id="jfav-config" class="jfav-config">

  <ul class="nav nav-tabs" id="jfav-tabs">
    <li class="active">
      <a href="#jfav-pane-fav" data-toggle="tab"><i class="icon-star"></i> {l s='Favoritos' mod='josrafavoritos'}</a>
    </li>
    {if $jfav_can_menu}
      <li>
        <a href="#jfav-pane-menu" data-toggle="tab"><i class="icon-sitemap"></i> {l s='Editor de menús' mod='josrafavoritos'}</a>
      </li>
      <li>
        <a href="#jfav-pane-io" data-toggle="tab"><i class="icon-exchange"></i> {l s='Exportar / importar menús' mod='josrafavoritos'}</a>
      </li>
    {/if}
  </ul>

  <div class="tab-content">

    {* ============================ FAVORITOS ============================ *}
    <div class="tab-pane active" id="jfav-pane-fav">
      {$jfav_settings_form nofilter}

      <div class="panel">
        <div class="panel-heading"><i class="icon-user"></i> {l s='Mis favoritos y mi página de inicio' mod='josrafavoritos'}</div>
        <p>
          {l s='Cada empleado tiene sus propios favoritos. Se añaden y quitan con la estrella que aparece junto al título de cada página (también en la configuración de cualquier módulo), y se ordenan o renombran desde el lápiz del bloque de favoritos del menú lateral o con este botón.' mod='josrafavoritos'}
        </p>
        <p>
          <button type="button" class="btn btn-default" id="jfav-open-manager">
            <i class="icon-star"></i> {l s='Gestionar mis favoritos' mod='josrafavoritos'}
          </button>
        </p>
        <hr>
        <p>
          {l s='Mi página de inicio al entrar:' mod='josrafavoritos'}
          <strong>{if $jfav_home_name}{$jfav_home_name|escape:'html':'UTF-8'}{else}{l s='Panel de inicio' mod='josrafavoritos'}{/if}</strong>
          <button type="button" class="btn btn-default btn-sm" id="jfav-reset-home">
            <i class="icon-undo"></i> {l s='Volver al panel de inicio' mod='josrafavoritos'}
          </button>
        </p>
        <p class="help-block">
          {l s='Para cambiarla, abre la página que quieras (por ejemplo, la configuración de un módulo) y pulsa la casa junto al título.' mod='josrafavoritos'}
        </p>
      </div>
    </div>

    {if $jfav_can_menu}
      {* ========================== EDITOR DE MENÚS ========================== *}
      <div class="tab-pane" id="jfav-pane-menu">
        <div class="panel">
          <div class="panel-heading"><i class="icon-sitemap"></i> {l s='Editor de menús del back-office' mod='josrafavoritos'}</div>

          <div class="alert alert-info">
            {l s='Arrastra los menús por el asa o usa las flechas para ordenarlos y pulsa «Guardar orden». Con el lápiz puedes renombrar, cambiar el icono, ocultar o mover un menú a otra sección. Los cambios afectan a todos los empleados; los permisos de cada perfil se siguen gestionando en Parámetros avanzados > Equipo > Permisos.' mod='josrafavoritos'}
          </div>

          <div id="jfav-drift" class="alert alert-warning" style="display:none">
            <span class="jfav-drift-text"></span>
            <button type="button" class="btn btn-default btn-sm" id="jfav-drift-reapply">
              <i class="icon-refresh"></i> {l s='Reaplicar ahora' mod='josrafavoritos'}
            </button>
          </div>

          <div class="jfav-ed-toolbar clearfix">
            <div class="jfav-ed-left">
              <button type="button" class="btn btn-default" id="jfav-ed-add"><i class="icon-plus"></i> {l s='Añadir menú' mod='josrafavoritos'}</button>
              <button type="button" class="btn btn-primary" id="jfav-ed-save" disabled="disabled"><i class="icon-save"></i> {l s='Guardar orden' mod='josrafavoritos'}</button>
              <span class="jfav-ed-status" id="jfav-ed-status"></span>
            </div>
            <div class="jfav-ed-right">
              <input type="text" class="form-control" id="jfav-ed-search" placeholder="{l s='Buscar menú...' mod='josrafavoritos'}">
              <label class="jfav-ed-check"><input type="checkbox" id="jfav-ed-showhidden"> {l s='Ver ocultos de PrestaShop' mod='josrafavoritos'}</label>
              <button type="button" class="btn btn-default btn-sm" id="jfav-ed-expand" title="{l s='Desplegar todo' mod='josrafavoritos'}"><i class="icon-plus"></i></button>
              <button type="button" class="btn btn-default btn-sm" id="jfav-ed-collapse" title="{l s='Plegar todo' mod='josrafavoritos'}"><i class="icon-minus"></i></button>
            </div>
          </div>

          <div id="jfav-ed-tree" class="jfav-ed-tree">
            <p class="text-muted"><i class="icon-refresh icon-spin"></i> {l s='Cargando menús...' mod='josrafavoritos'}</p>
          </div>

          <div class="panel-footer clearfix">
            <button type="button" class="btn btn-default" id="jfav-ed-reapply">
              <i class="process-icon-refresh"></i> {l s='Reaplicar personalización' mod='josrafavoritos'}
            </button>
            <button type="button" class="btn btn-default pull-right" id="jfav-ed-reset">
              <i class="process-icon-reset"></i> {l s='Restaurar menús originales' mod='josrafavoritos'}
            </button>
          </div>
        </div>
      </div>

      {* ========================= EXPORTAR / IMPORTAR ========================= *}
      <div class="tab-pane" id="jfav-pane-io">
        <div class="row">
          <div class="col-lg-6">
            <div class="panel">
              <div class="panel-heading"><i class="icon-download"></i> {l s='Exportar' mod='josrafavoritos'}</div>
              <p>{l s='Descarga la personalización de los menús (orden, nombres, iconos, menús ocultos y menús añadidos) para aplicarla en otra tienda con este mismo módulo.' mod='josrafavoritos'}</p>
              <p class="help-block">{l s='Los favoritos de los empleados no se exportan.' mod='josrafavoritos'}</p>
              <a class="btn btn-default" href="{$jfav_export_url|escape:'html':'UTF-8'}">
                <i class="icon-download"></i> {l s='Descargar JSON' mod='josrafavoritos'}
              </a>
            </div>
          </div>
          <div class="col-lg-6">
            <div class="panel">
              <div class="panel-heading"><i class="icon-upload"></i> {l s='Importar' mod='josrafavoritos'}</div>
              <p>{l s='Sustituye la personalización actual por la del archivo. Los menús que no existan en esta tienda (módulos no instalados) se ignoran.' mod='josrafavoritos'}</p>
              <div class="form-group">
                <input type="file" id="jfav-io-file" accept=".json,application/json">
              </div>
              <div class="form-group">
                <textarea id="jfav-io-json" class="form-control" rows="8" placeholder="{l s='...o pega aquí el contenido del JSON' mod='josrafavoritos'}"></textarea>
              </div>
              <button type="button" class="btn btn-primary" id="jfav-io-import">
                <i class="icon-upload"></i> {l s='Importar' mod='josrafavoritos'}
              </button>
            </div>
          </div>
        </div>
      </div>
    {/if}
  </div>

  {if $jfav_can_menu}
    {* ============================ MODAL ============================ *}
    <div class="modal fade" id="jfav-modal" tabindex="-1" role="dialog">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="jfav-m-title"></h4>
          </div>
          <div class="modal-body form-horizontal">

            <div class="form-group" id="jfav-m-type-group">
              <label class="control-label col-lg-3" for="jfav-m-type">{l s='Tipo' mod='josrafavoritos'}</label>
              <div class="col-lg-9">
                <select id="jfav-m-type" class="form-control">
                  <option value="group">{l s='Grupo / desplegable' mod='josrafavoritos'}</option>
                  <option value="page">{l s='Acceso a una página del back-office' mod='josrafavoritos'}</option>
                  <option value="url">{l s='Enlace (URL interna o externa)' mod='josrafavoritos'}</option>
                </select>
              </div>
            </div>

            <div class="form-group">
              <label class="control-label col-lg-3">{l s='Nombre' mod='josrafavoritos'}</label>
              <div class="col-lg-9" id="jfav-m-names"></div>
            </div>

            <div class="form-group" id="jfav-m-target-group">
              <label class="control-label col-lg-3" for="jfav-m-target">{l s='Página' mod='josrafavoritos'}</label>
              <div class="col-lg-9">
                <select id="jfav-m-target" class="form-control"></select>
              </div>
            </div>

            <div class="form-group" id="jfav-m-url-group">
              <label class="control-label col-lg-3" for="jfav-m-url">{l s='URL' mod='josrafavoritos'}</label>
              <div class="col-lg-9">
                <input type="text" id="jfav-m-url" class="form-control" placeholder="https://...  /  index.php?controller=AdminOrders">
                <p class="help-block">{l s='Las URL del back-office se guardan sin token y se regeneran para cada empleado.' mod='josrafavoritos'}</p>
              </div>
            </div>

            <div class="form-group">
              <label class="control-label col-lg-3" for="jfav-m-parent">{l s='Dentro de' mod='josrafavoritos'}</label>
              <div class="col-lg-9">
                <select id="jfav-m-parent" class="form-control"></select>
              </div>
            </div>

            <div class="form-group">
              <label class="control-label col-lg-3" for="jfav-m-icon">{l s='Icono' mod='josrafavoritos'}</label>
              <div class="col-lg-9">
                <div class="jfav-m-iconrow">
                  <i class="material-icons" id="jfav-m-icon-preview">star</i>
                  <input type="text" id="jfav-m-icon" class="form-control" placeholder="dashboard">
                </div>
                <div class="jfav-m-icongrid" id="jfav-m-icongrid"></div>
                <p class="help-block">{l s='Nombre de un icono de Material Icons. Solo se ve en los menús principales (con icono).' mod='josrafavoritos'}</p>
              </div>
            </div>

            <div class="form-group">
              <label class="control-label col-lg-3">{l s='Visible' mod='josrafavoritos'}</label>
              <div class="col-lg-9">
                <span class="switch prestashop-switch fixed-width-lg">
                  <input type="radio" name="jfav_m_active" id="jfav_m_active_on" value="1" checked="checked">
                  <label for="jfav_m_active_on">{l s='Sí' mod='josrafavoritos'}</label>
                  <input type="radio" name="jfav_m_active" id="jfav_m_active_off" value="0">
                  <label for="jfav_m_active_off">{l s='No' mod='josrafavoritos'}</label>
                  <a class="slide-button btn"></a>
                </span>
              </div>
            </div>

            <p class="help-block" id="jfav-m-class"></p>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{l s='Cancelar' mod='josrafavoritos'}</button>
            <button type="button" class="btn btn-primary" id="jfav-m-save"><i class="icon-save"></i> {l s='Guardar' mod='josrafavoritos'}</button>
          </div>
        </div>
      </div>
    </div>
  {/if}
</div>

<link rel="stylesheet" href="{$jfav_module_path|escape:'html':'UTF-8'}views/css/config.css?v={$jfav_version|escape:'html':'UTF-8'}" type="text/css" media="all">
<script type="text/javascript">
  window.jfavEditor = {$jfav_editor_json nofilter};
  window.jfavEditor.canMenu = {if $jfav_can_menu}true{else}false{/if};
</script>
<script type="text/javascript" src="{$jfav_module_path|escape:'html':'UTF-8'}views/js/config.js?v={$jfav_version|escape:'html':'UTF-8'}"></script>
