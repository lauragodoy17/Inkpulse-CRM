<?php
/**
 * Faltantes página web (2026-11-19): reemplaza el Google Apps Script "Gestión de Pedidos - Paquetes de Libros".
 * Pestañas: Registrar (pedido + paquete + colegio + libros del catálogo, todos como Faltante), Buscar pedido,
 * Faltantes (por libro, con llegada por cantidad) y Ver todos (filtro Completos / Incompletos). Informe en Excel.
 * Datos: includes/faltantes_paquetes_datos.php · consultas: ajax/fp_datos.php · acciones: php/fp_accion.php.
 */
require_once("php/aut.php");
require_once("conexion/bdd.php");
require_once("includes/faltantes_paquetes_datos.php");

if (!fp_tiene_acceso()) {
    header("Location: index.php");
    exit;
}
fp_asegurar_tablas($bdd);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - Faltantes página web</title>
  <link rel="apple-touch-icon" sizes="180x180" href="vendors/images/apple-touch-icon.png" />
  <link rel="icon" type="image/png" sizes="32x32" href="vendors/images/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="vendors/images/favicon-16x16.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/core.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/icon-font.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/style.css" />
  <link rel="stylesheet" type="text/css" href="src/plugins/select2/dist/css/select2.min.css" />
  <style>
    .fp-hero { background:linear-gradient(135deg,#1e3a8a 0%,#4f46e5 55%,#7c3aed 100%); color:#fff; border-radius:16px; padding:22px 26px; margin-bottom:18px; }
    .fp-hero-top { display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap; }
    .fp-hero h4 { color:#fff; margin:0; font-weight:800; }
    .fp-hero p { margin:4px 0 0; opacity:.85; font-size:.88rem; }
    .fp-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(130px,1fr)); gap:12px; margin-top:18px; }
    .fp-stat { background:rgba(255,255,255,.12); border-radius:12px; padding:10px 14px; }
    .fp-stat strong { display:block; font-size:1.5rem; font-weight:800; line-height:1.1; }
    .fp-stat span { font-size:.74rem; opacity:.85; font-weight:600; text-transform:uppercase; letter-spacing:.03em; }
    .fp-btn { display:inline-flex; align-items:center; gap:8px; padding:8px 18px; border-radius:9px; font-size:.85rem; font-weight:700; border:none; cursor:pointer;
              background:linear-gradient(135deg,#1d4ed8,#2563eb); color:#fff; text-decoration:none; }
    .fp-btn:hover { opacity:.92; color:#fff; text-decoration:none; }
    .fp-btn:disabled { opacity:.55; cursor:not-allowed; }
    .fp-btn-light { background:#fff; color:#1d4ed8; border:1.5px solid #c7d2fe; }
    .fp-btn-light:hover { color:#1d4ed8; }
    .fp-btn-glass { background:rgba(255,255,255,.16); color:#fff; border:1px solid rgba(255,255,255,.35); }
    .fp-btn-verde { background:#16a34a; }
    .fp-btn-sm { padding:5px 11px; font-size:.75rem; gap:5px; }

    .fp-card { background:#fff; border-radius:16px; box-shadow:0 4px 24px rgba(15,23,42,.07); border:1px solid #e2e8f0; overflow:hidden; margin-bottom:20px; }
    .fp-tabs { display:flex; background:#f8fafc; border-bottom:1px solid #e2e8f0; overflow-x:auto; }
    .fp-tab { flex:1; min-width:140px; padding:14px 12px; border:none; background:none; font-weight:700; font-size:.88rem; color:#64748b; cursor:pointer; border-bottom:3px solid transparent; white-space:nowrap; }
    .fp-tab:hover { color:#1d4ed8; background:#f1f5f9; }
    .fp-tab.on { color:#1d4ed8; background:#fff; border-bottom-color:#4f46e5; }
    .fp-panel { display:none; padding:24px; }
    .fp-panel.on { display:block; }

    .fp-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:16px; }
    @media (max-width: 900px) { .fp-grid { grid-template-columns:1fr; } }
    .fp-lbl { display:block; font-size:.72rem; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.04em; margin-bottom:5px; }
    .fp-req { color:#ef4444; }
    .fp-in { width:100%; height:40px; border:1.5px solid #cbd5e1; border-radius:9px; padding:0 12px; font-size:.88rem; }
    textarea.fp-in { height:auto; padding:9px 12px; }
    .fp-in:focus { outline:none; border-color:#4f46e5; box-shadow:0 0 0 3px rgba(79,70,229,.12); }
    .fp-sub-tit { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin:22px 0 10px; }
    .fp-sub-tit h6 { margin:0; font-weight:800; color:#0f172a; }
    .fp-ayuda { font-size:.8rem; color:#64748b; margin:0 0 12px; }
    .fp-linea { display:grid; grid-template-columns:34px 1fr 140px 110px 40px; gap:10px; align-items:center; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; margin-bottom:8px; }
    @media (max-width: 700px) { .fp-linea { grid-template-columns:30px 1fr 40px; } .fp-linea .fp-cant, .fp-linea .fp-estado-fijo { grid-column:2; } }
    .fp-linea-num { font-weight:800; color:#4f46e5; text-align:center; }
    .fp-cant { display:inline-flex; border:1.5px solid #cbd5e1; border-radius:9px; overflow:hidden; background:#fff; }
    .fp-cant button { width:32px; border:none; background:#f1f5f9; font-weight:800; cursor:pointer; }
    .fp-cant input { width:60px; height:36px; border:none; text-align:center; font-weight:800; -moz-appearance:textfield; }
    .fp-cant input::-webkit-inner-spin-button, .fp-cant input::-webkit-outer-spin-button { -webkit-appearance:none; margin:0; }
    .fp-quitar { width:36px; height:36px; border:none; border-radius:9px; background:#fee2e2; color:#b91c1c; cursor:pointer; }
    .fp-pie { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; border-top:1px solid #e2e8f0; margin-top:20px; padding-top:16px; }

    .fp-badge { display:inline-block; padding:3px 10px; border-radius:20px; font-size:.72rem; font-weight:800; white-space:nowrap; }
    .fp-b-falta { background:#fee2e2; color:#b91c1c; }
    .fp-b-llego { background:#dcfce7; color:#15803d; }
    .fp-b-comp { background:#16a34a; color:#fff; }
    .fp-b-inc { background:#f59e0b; color:#fff; }

    .fp-buscar { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:18px; }
    .fp-buscar .fp-in { flex:1 1 260px; }
    .fp-ped { border:1px solid #e2e8f0; border-radius:14px; margin-bottom:16px; overflow:hidden; }
    .fp-ped-top { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; background:#f8fafc; padding:14px 18px; border-bottom:1px solid #e2e8f0; }
    .fp-ped-top h5 { margin:0; color:#1e3a8a; font-weight:800; font-size:1.05rem; }
    .fp-prog { display:flex; align-items:center; gap:10px; }
    .fp-barra { width:170px; height:10px; background:#e2e8f0; border-radius:99px; overflow:hidden; }
    .fp-barra span { display:block; height:100%; background:linear-gradient(90deg,#16a34a,#22c55e); }
    .fp-pct { font-weight:800; font-size:.8rem; color:#0f172a; min-width:38px; }
    .fp-ped-info { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:12px; padding:14px 18px; }
    .fp-dato small { display:block; font-size:.68rem; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.04em; }
    .fp-dato span { font-size:.88rem; font-weight:600; color:#0f172a; }
    .fp-ok { color:#15803d !important; } .fp-mal { color:#b91c1c !important; }
    table.fp-t { width:100%; border-collapse:collapse; font-size:.84rem; }
    table.fp-t th { background:#eef2ff; color:#1e3a8a; font-weight:700; text-align:left; padding:8px 12px; font-size:.74rem; text-transform:uppercase; letter-spacing:.03em; }
    table.fp-t td { border-top:1px solid #e2e8f0; padding:8px 12px; vertical-align:middle; }
    table.fp-t .c { text-align:center; }
    .fp-isbn { display:block; font-size:.72rem; color:#94a3b8; }
    .fp-obs { padding:0 18px 14px; font-size:.8rem; color:#475569; }

    .fp-filtros { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:16px; }
    .fp-chip { border:1.5px solid #c7d2fe; background:#fff; color:#4338ca; border-radius:99px; padding:6px 16px; font-weight:700; font-size:.8rem; cursor:pointer; }
    .fp-chip.on { background:#4f46e5; border-color:#4f46e5; color:#fff; }
    .fp-falt-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:12px; margin-bottom:18px; }
    .fp-falt-stat { background:#fef2f2; border:1px solid #fecaca; border-radius:12px; padding:12px 16px; }
    .fp-falt-stat strong { display:block; font-size:1.5rem; font-weight:800; color:#dc2626; }
    .fp-falt-stat span { font-size:.76rem; color:#7f1d1d; font-weight:700; }
    .fp-falt { display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap; border:1px solid #fecaca; border-left:5px solid #dc2626; border-radius:12px; padding:14px 16px; margin-bottom:10px; }
    .fp-falt-nom { font-weight:800; color:#0f172a; }
    .fp-falt-ped { font-size:.78rem; color:#64748b; margin-top:4px; }
    .fp-llega { display:flex; align-items:center; gap:8px; flex-wrap:wrap; background:#f8fafc; border-radius:10px; padding:8px 12px; }
    .fp-llega label { margin:0; font-size:.78rem; font-weight:700; color:#475569; }
    .fp-llega input { width:80px; height:36px; border:1.5px solid #cbd5e1; border-radius:8px; text-align:center; font-weight:800; }
    .fp-vacio { text-align:center; color:#94a3b8; padding:40px 10px; }
    .fp-vacio i { font-size:2rem; display:block; margin-bottom:8px; color:#cbd5e1; }
    .fp-informe { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .fp-informe select { height:36px; border-radius:9px; border:1px solid rgba(255,255,255,.35); background:rgba(255,255,255,.16); color:#fff; padding:0 10px; font-weight:600; }
    .fp-informe select option { color:#0f172a; }
  </style>
</head>
<body>
<?php include("template/nav_side.php"); ?>
<div class="main-container">
  <div class="pd-ltr-20 xs-pd-20-10">
    <div class="min-height-200px">

      <div class="fp-hero">
        <div class="fp-hero-top">
          <div>
            <h4><i class="bi bi-box-seam"></i> Faltantes página web</h4>
            <p>Registra los libros que faltan en los paquetes de cada pedido y confirma su llegada.</p>
          </div>
          <form class="fp-informe" method="GET" action="php/faltantes_paquetes_excel.php">
            <select name="estado" aria-label="Estado para el informe">
              <option value="">Todos los libros</option>
              <option value="faltante">Solo faltantes</option>
              <option value="llego">Solo llegados</option>
            </select>
            <button type="submit" class="fp-btn fp-btn-glass"><i class="bi bi-file-earmark-excel"></i> Informe Excel</button>
          </form>
        </div>
        <div class="fp-stats">
          <div class="fp-stat"><strong id="st-pedidos">0</strong><span>Pedidos</span></div>
          <div class="fp-stat"><strong id="st-completos">0</strong><span>Completos</span></div>
          <div class="fp-stat"><strong id="st-incompletos">0</strong><span>Incompletos</span></div>
          <div class="fp-stat"><strong id="st-libros">0</strong><span>Libros registrados</span></div>
          <div class="fp-stat"><strong id="st-faltantes">0</strong><span>Faltan por llegar</span></div>
        </div>
      </div>

      <div class="fp-card">
        <div class="fp-tabs">
          <button type="button" class="fp-tab on" data-tab="registrar"><i class="bi bi-pencil-square"></i> Registrar faltantes</button>
          <button type="button" class="fp-tab" data-tab="buscar"><i class="bi bi-search"></i> Buscar pedido</button>
          <button type="button" class="fp-tab" data-tab="faltantes"><i class="bi bi-exclamation-triangle"></i> Faltantes</button>
          <button type="button" class="fp-tab" data-tab="listar"><i class="bi bi-list-ul"></i> Ver todos</button>
        </div>

        <!-- Registrar -->
        <div class="fp-panel on" id="tab-registrar">
          <form id="fp-form">
            <div class="fp-grid">
              <div><label class="fp-lbl" for="fp-numero">Número de pedido <span class="fp-req">*</span></label>
                <input type="text" class="fp-in" id="fp-numero" name="numero_pedido" maxlength="50" required placeholder="Ej: 2089"></div>
              <div><label class="fp-lbl" for="fp-paquete">Nombre del paquete <span class="fp-req">*</span></label>
                <input type="text" class="fp-in" id="fp-paquete" name="paquete" maxlength="200" required placeholder="Ej: Paquete 5 (Quinto)"></div>
              <div><label class="fp-lbl" for="fp-colegio">Colegio <span class="fp-req">*</span></label>
                <input type="text" class="fp-in" id="fp-colegio" name="colegio" maxlength="200" required placeholder="Ej: Colegio Cooperativo Venecia"></div>
            </div>
            <label class="fp-lbl" for="fp-obs">Observaciones generales</label>
            <textarea class="fp-in" id="fp-obs" name="observaciones" rows="2" maxlength="1000" placeholder="Información adicional sobre este pedido..."></textarea>

            <div class="fp-sub-tit">
              <h6><i class="bi bi-book"></i> Libros que faltan</h6>
              <button type="button" class="fp-btn fp-btn-light fp-btn-sm" id="fp-agregar"><i class="bi bi-plus-lg"></i> Agregar libro</button>
            </div>
            <p class="fp-ayuda">Busca cada libro en el catálogo por título o ISBN. Todos quedan con estado <span class="fp-badge fp-b-falta">Faltante</span> hasta que confirmes su llegada.</p>
            <div id="fp-lineas"></div>

            <div class="fp-pie">
              <span class="fp-ayuda" style="margin:0;"><strong id="fp-n-libros">0</strong> libro(s) · <strong id="fp-n-unid">0</strong> unidad(es)</span>
              <div style="display:flex; gap:8px;">
                <button type="button" class="fp-btn fp-btn-light" id="fp-limpiar"><i class="bi bi-arrow-counterclockwise"></i> Limpiar</button>
                <button type="submit" class="fp-btn" id="fp-guardar"><i class="bi bi-save"></i> Guardar faltantes</button>
              </div>
            </div>
          </form>
          <template id="tpl-linea">
            <div class="fp-linea">
              <span class="fp-linea-num"></span>
              <div><select name="id_libro[]" class="fp-sel-libro" style="width:100%;"><option></option></select></div>
              <div class="fp-cant" title="Cantidad que falta"><button type="button" data-paso="-1">−</button><input type="number" name="cantidad[]" min="1" step="1" value="1" aria-label="Cantidad"><button type="button" data-paso="1">+</button></div>
              <span class="fp-estado-fijo"><span class="fp-badge fp-b-falta">Faltante</span></span>
              <button type="button" class="fp-quitar" title="Quitar libro"><i class="bi bi-trash"></i></button>
            </div>
          </template>
        </div>

        <!-- Buscar pedido -->
        <div class="fp-panel" id="tab-buscar">
          <div class="fp-buscar">
            <input type="text" class="fp-in" id="fp-buscar-num" placeholder="Número de pedido...">
            <button type="button" class="fp-btn" id="fp-buscar-btn"><i class="bi bi-search"></i> Buscar</button>
          </div>
          <div id="fp-buscar-res"></div>
        </div>

        <!-- Faltantes -->
        <div class="fp-panel" id="tab-faltantes">
          <div class="fp-falt-stats">
            <div class="fp-falt-stat"><strong id="fs-total">0</strong><span>Unidades faltantes</span></div>
            <div class="fp-falt-stat"><strong id="fs-tipos">0</strong><span>Títulos distintos</span></div>
            <div class="fp-falt-stat"><strong id="fs-pedidos">0</strong><span>Pedidos afectados</span></div>
          </div>
          <div id="fp-falt-lista"></div>
        </div>

        <!-- Ver todos -->
        <div class="fp-panel" id="tab-listar">
          <div class="fp-filtros">
            <button type="button" class="fp-chip on" data-filtro="Todos">Todos</button>
            <button type="button" class="fp-chip" data-filtro="Completo"><i class="bi bi-check2"></i> Completos</button>
            <button type="button" class="fp-chip" data-filtro="Incompleto"><i class="bi bi-exclamation-circle"></i> Incompletos</button>
            <input type="text" class="fp-in" id="fp-listar-q" placeholder="Filtrar por pedido, colegio, paquete o libro..." style="max-width:340px; height:36px; margin-left:auto;">
          </div>
          <div id="fp-listar-res"></div>
        </div>
      </div>

    </div>
    <?php include("template/footer.php"); ?>
  </div>
</div>

<script src="vendors/scripts/core.js"></script>
<script src="vendors/scripts/script.min.js"></script>
<script src="vendors/scripts/process.js"></script>
<script src="vendors/scripts/layout-settings.js"></script>
<script src="src/plugins/select2/dist/js/select2.min.js"></script>
<script src="src/ink-alerts.js"></script>
<script>
(function () {
  function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fecha(f) { if (!f) return '—'; var d = new Date(String(f).replace(' ', 'T')); return isNaN(d) ? f : d.toLocaleString('es-CO', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
  function cargando(t) { return '<div class="fp-vacio"><div class="spinner-border text-primary" role="status"></div><p style="margin-top:10px;">' + esc(t) + '</p></div>'; }
  function vacio(icono, t) { return '<div class="fp-vacio"><i class="bi ' + icono + '"></i>' + t + '</div>'; }
  function get(accion, params) { return $.getJSON('ajax/fp_datos.php', $.extend({ accion: accion }, params || {})); }
  function post(datos) { return $.ajax({ url: 'php/fp_accion.php', method: 'POST', data: datos, dataType: 'json' }); }
  function fallo() { inkToast('No se pudo conectar con el servidor. Intenta de nuevo.', 'error'); }

  // ── Resumen de arriba ──
  function resumen() {
    get('resumen').done(function (r) {
      if (!r.ok) return;
      var s = r.resumen;
      $('#st-pedidos').text(s.pedidos); $('#st-completos').text(s.completos); $('#st-incompletos').text(s.incompletos);
      $('#st-libros').text(s.libros); $('#st-faltantes').text(s.faltantes);
    });
  }

  // ── Pestañas ──
  var TAB = 'registrar';
  function refrescarTab() {
    if (TAB === 'faltantes') cargarFaltantes();
    else if (TAB === 'listar') cargarListado();
    else if (TAB === 'buscar' && $('#fp-buscar-num').val().trim()) buscar(true);
  }
  $('.fp-tab').on('click', function () {
    TAB = $(this).data('tab');
    $('.fp-tab').removeClass('on'); $(this).addClass('on');
    $('.fp-panel').removeClass('on'); $('#tab-' + TAB).addClass('on');
    refrescarTab();
  });

  // ── Registrar: líneas de libros del catálogo ──
  var $lineas = $('#fp-lineas');
  function initLibro($sel) {
    $sel.select2({
      placeholder: 'Busca el libro por título o ISBN...', allowClear: true, width: '100%', minimumInputLength: 2,
      ajax: { url: 'ajax/fp_buscar_libros.php', dataType: 'json', delay: 250,
              data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d || [] }; } },
      language: { inputTooShort: function () { return 'Escribe al menos 2 letras'; }, noResults: function () { return 'Sin coincidencias'; },
                  searching: function () { return 'Buscando...'; } }
    });
    // Un mismo libro en dos líneas: se suma en la primera.
    $sel.on('select2:select', function (e) {
      var id = String(e.params.data.id), $otra = null, yo = this;
      $lineas.find('.fp-sel-libro').each(function () { if (this !== yo && String($(this).val()) === id) $otra = $(this); });
      if ($otra) {
        var $c = $otra.closest('.fp-linea').find('input[name="cantidad[]"]');
        $c.val((parseInt($c.val(), 10) || 0) + (parseInt($(this).closest('.fp-linea').find('input[name="cantidad[]"]').val(), 10) || 1));
        $(this).closest('.fp-linea').remove(); renumerar();
        inkToast('Ese libro ya estaba en la lista: se sumó la cantidad en su línea.', 'warn');
      }
      contar();
    });
    $sel.on('select2:clear', contar);
  }
  function agregarLinea() {
    var $l = $($('#tpl-linea').html());
    $lineas.append($l);
    initLibro($l.find('.fp-sel-libro'));
    renumerar();
    return $l;
  }
  function renumerar() {
    var $f = $lineas.find('.fp-linea');
    $f.each(function (i) { $(this).find('.fp-linea-num').text(i + 1); });
    $f.find('.fp-quitar').toggle($f.length > 1);
    contar();
  }
  function contar() {
    var n = 0, u = 0;
    $lineas.find('.fp-linea').each(function () {
      if (!$(this).find('.fp-sel-libro').val()) return;
      n++; u += parseInt($(this).find('input[name="cantidad[]"]').val(), 10) || 0;
    });
    $('#fp-n-libros').text(n); $('#fp-n-unid').text(u);
  }
  $('#fp-agregar').on('click', function () { agregarLinea().find('.fp-sel-libro').select2('open'); });
  $lineas.on('click', '.fp-quitar', function () { $(this).closest('.fp-linea').remove(); renumerar(); });
  $lineas.on('click', '.fp-cant button', function () {
    var $in = $(this).siblings('input'), n = (parseInt($in.val(), 10) || 1) + parseInt($(this).data('paso'), 10);
    $in.val(Math.max(1, n)); contar();
  });
  $lineas.on('input change', 'input[name="cantidad[]"]', function () {
    var n = parseInt(this.value, 10);
    if (this.value !== '' && (!(n >= 1) || String(n) !== this.value)) this.value = Math.max(1, n || 1);
    contar();
  });
  function limpiar() {
    $('#fp-form')[0].reset();
    $lineas.empty(); agregarLinea();
  }
  $('#fp-limpiar').on('click', limpiar);
  $('#fp-form').on('submit', function (e) {
    e.preventDefault();
    var n = parseInt($('#fp-n-libros').text(), 10) || 0;
    if (!n) { inkToast('Agrega al menos un libro del catálogo.', 'warn'); return; }
    var $b = $('#fp-guardar').prop('disabled', true).html('<i class="bi bi-hourglass-split"></i> Guardando...');
    post($(this).serialize() + '&accion=guardar').done(function (r) {
      if (r.ok) { inkToast(esc(r.mensaje), 'ok'); limpiar(); resumen(); }
      else inkToast(esc(r.error), 'error');
    }).fail(fallo).always(function () { $b.prop('disabled', false).html('<i class="bi bi-save"></i> Guardar faltantes'); });
  });
  agregarLinea();

  // ── Tarjeta de un pedido (Buscar y Ver todos) ──
  function tarjeta(p) {
    var s = p.estadisticas, completo = s.faltantes === 0;
    var h = '<div class="fp-ped"><div class="fp-ped-top"><h5><i class="bi bi-receipt"></i> Pedido ' + esc(p.numero) + '</h5>'
      + '<div class="fp-prog"><span class="fp-badge ' + (completo ? 'fp-b-comp' : 'fp-b-inc') + '">' + (completo ? 'Completo' : 'Incompleto') + '</span>'
      + '<div class="fp-barra" title="' + s.porcentaje + '% llegó"><span style="width:' + s.porcentaje + '%"></span></div><span class="fp-pct">' + s.porcentaje + '%</span></div></div>'
      + '<div class="fp-ped-info">'
      + '<div class="fp-dato"><small>Paquete' + (p.paquetes.length > 1 ? 's' : '') + '</small><span>' + esc(p.paquetes.join(', ')) + '</span></div>'
      + '<div class="fp-dato"><small>Colegio</small><span>' + esc(p.colegios.join(', ')) + '</span></div>'
      + '<div class="fp-dato"><small>Fecha de registro</small><span>' + esc(fecha(p.fecha)) + '</span></div>'
      + '<div class="fp-dato"><small>Llegaron</small><span class="fp-ok">' + s.llegaron + ' de ' + s.total + '</span></div>'
      + '<div class="fp-dato"><small>Faltan</small><span class="fp-mal">' + s.faltantes + ' de ' + s.total + '</span></div></div>';
    if (p.observaciones.length) h += '<div class="fp-obs"><i class="bi bi-chat-left-text"></i> ' + p.observaciones.map(esc).join(' · ') + '</div>';
    h += '<div class="table-responsive"><table class="fp-t"><thead><tr><th>Libro</th><th>Paquete</th><th class="c">Cantidad</th><th class="c">Llegaron</th><th class="c">Faltan</th><th>Estado</th><th></th></tr></thead><tbody>';
    p.libros.forEach(function (l) {
      var falta = l.pendiente > 0;
      h += '<tr><td><strong>' + esc(l.libro) + '</strong>' + (l.isbn ? '<span class="fp-isbn">' + esc(l.isbn) + '</span>' : '') + '</td>'
        + '<td>' + esc(l.paquete) + '</td><td class="c">' + l.cantidad + '</td><td class="c">' + Math.min(l.llegada, l.cantidad) + '</td><td class="c">' + l.pendiente + '</td>'
        + '<td><span class="fp-badge ' + (falta ? 'fp-b-falta' : 'fp-b-llego') + '">' + esc(l.estado) + '</span>'
        + (!falta && l.fecha_llegada ? '<span class="fp-isbn">' + esc(fecha(l.fecha_llegada)) + '</span>' : '') + '</td>'
        + '<td>' + (falta ? '<button type="button" class="fp-btn fp-btn-verde fp-btn-sm fp-llegada-linea" data-id="' + l.id + '" data-libro="' + esc(l.libro) + '" data-falta="' + l.pendiente + '"><i class="bi bi-check2"></i> Confirmar llegada</button>' : '') + '</td></tr>';
    });
    return h + '</tbody></table></div></div>';
  }
  $(document).on('click', '.fp-llegada-linea', function () {
    var $b = $(this);
    inkConfirm({ type: 'info', title: '¿Confirmar llegada?', text: 'Se marcarán como llegadas ' + $b.data('falta') + ' unidad(es) de "' + esc($b.data('libro')) + '".', btnOk: 'Confirmar' }, function () {
      $b.prop('disabled', true).html('<i class="bi bi-hourglass-split"></i>');
      post({ accion: 'llegada_linea', id_linea: $b.data('id') }).done(function (r) {
        if (r.ok) { inkToast(esc(r.mensaje), 'ok'); resumen(); refrescarTab(); }
        else { inkToast(esc(r.error), 'error'); $b.prop('disabled', false).html('<i class="bi bi-check2"></i> Confirmar llegada'); }
      }).fail(fallo);
    });
  });

  // ── Buscar pedido ──
  function buscar(silencioso) {
    var num = $('#fp-buscar-num').val().trim();
    if (!num) { if (!silencioso) inkToast('Ingresa el número de pedido.', 'warn'); return; }
    if (!silencioso) $('#fp-buscar-res').html(cargando('Buscando...'));
    get('pedido', { numero: num }).done(function (r) {
      $('#fp-buscar-res').html(r.ok ? tarjeta(r.pedido) : vacio('bi-search', esc(r.error)));
    }).fail(fallo);
  }
  $('#fp-buscar-btn').on('click', function () { buscar(false); });
  $('#fp-buscar-num').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); buscar(false); } });

  // ── Ver todos ──
  var FILTRO = 'Todos', tBuscar = null;
  function cargarListado() {
    $('#fp-listar-res').html(cargando('Cargando pedidos...'));
    get('pedidos', { filtro: FILTRO, q: $('#fp-listar-q').val().trim() }).done(function (r) {
      if (!r.ok) { $('#fp-listar-res').html(vacio('bi-x-circle', esc(r.error))); return; }
      $('#fp-listar-res').html(r.pedidos.length ? r.pedidos.map(tarjeta).join('')
        : vacio('bi-inbox', FILTRO === 'Todos' ? 'No hay pedidos registrados.' : 'No hay pedidos ' + (FILTRO === 'Completo' ? 'completos' : 'incompletos') + '.'));
    }).fail(fallo);
  }
  $('.fp-chip').on('click', function () { FILTRO = $(this).data('filtro'); $('.fp-chip').removeClass('on'); $(this).addClass('on'); cargarListado(); });
  $('#fp-listar-q').on('input', function () { clearTimeout(tBuscar); tBuscar = setTimeout(cargarListado, 350); });

  // ── Faltantes por libro ──
  function cargarFaltantes() {
    $('#fp-falt-lista').html(cargando('Cargando libros faltantes...'));
    get('faltantes').done(function (r) {
      if (!r.ok) { $('#fp-falt-lista').html(vacio('bi-x-circle', esc(r.error))); return; }
      var s = r.estadisticas;
      $('#fs-total').text(s.total); $('#fs-tipos').text(s.tipos); $('#fs-pedidos').text(s.pedidos);
      if (!r.libros.length) { $('#fp-falt-lista').html(vacio('bi-check-circle', '<strong>¡Todo llegó!</strong> No hay libros faltantes.')); return; }
      $('#fp-falt-lista').html(r.libros.map(function (l) {
        return '<div class="fp-falt"><div><div class="fp-falt-nom"><i class="bi bi-book"></i> ' + esc(l.libro) + (l.isbn ? ' <span class="fp-isbn" style="display:inline;">' + esc(l.isbn) + '</span>' : '') + '</div>'
          + '<div style="margin-top:6px;"><span class="fp-badge fp-b-falta">Faltan: ' + l.faltan + '</span></div>'
          + '<div class="fp-falt-ped">Pedidos: ' + l.pedidos.map(function (p) { return esc(p.numero) + ' (' + p.faltan + ')'; }).join(', ') + '</div></div>'
          + '<div class="fp-llega"><label>Cantidad que llegó</label><input type="number" min="1" max="' + l.faltan + '" step="1" value="' + l.faltan + '" class="fp-llega-n">'
          + '<button type="button" class="fp-btn fp-btn-verde fp-btn-sm fp-llegada-libro" data-id="' + l.id_libro + '" data-libro="' + esc(l.libro) + '" data-falta="' + l.faltan + '"><i class="bi bi-check2-all"></i> Marcar llegada</button></div></div>';
      }).join(''));
    }).fail(fallo);
  }
  $(document).on('click', '.fp-llegada-libro', function () {
    var $b = $(this), total = parseInt($b.data('falta'), 10), $n = $b.siblings('.fp-llega-n'), n = parseInt($n.val(), 10);
    if (!(n >= 1)) { inkToast('Ingresa una cantidad válida (mínimo 1).', 'warn'); return; }
    if (n > total) { n = total; $n.val(total); inkToast('Solo faltan ' + total + ' unidad(es) de este libro.', 'warn'); }
    var nom = esc($b.data('libro'));
    var txt = n === total ? '¿Llegaron TODAS las ' + n + ' unidad(es) de "' + nom + '"?' : '¿Llegaron ' + n + ' de ' + total + ' unidad(es) de "' + nom + '"? Se asignan a los pedidos registrados primero.';
    inkConfirm({ type: 'info', title: 'Confirmar llegada', text: txt, btnOk: 'Confirmar' }, function () {
      $b.prop('disabled', true).html('<i class="bi bi-hourglass-split"></i> Actualizando...');
      post({ accion: 'llegada_libro', id_libro: $b.data('id'), cantidad: n }).done(function (r) {
        if (r.ok) { inkToast(esc(r.mensaje), 'ok'); resumen(); cargarFaltantes(); }
        else { inkToast(esc(r.error), 'error'); $b.prop('disabled', false).html('<i class="bi bi-check2-all"></i> Marcar llegada'); }
      }).fail(fallo);
    });
  });

  resumen();
})();
</script>
</body>
</html>
