<?php
require_once("php/aut.php");

$tipo_sesion = intval($_SESSION["tipo"] ?? 0);
if (!in_array($tipo_sesion, [1, 2], true)) {
    header("Location: index.php");
    exit;
}
$hoy = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - Remisiones por cliente libro a libro</title>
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
    .rp-section { background: #fff; border-radius: 14px; box-shadow: 0 2px 10px rgba(15,23,42,.08); margin-bottom: 20px; }
    .rp-body { padding: 24px; }
    .rp-filtros { display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end; }
    .rp-filtros label { display: block; font-size: .75rem; color: #64748b; margin-bottom: 4px; }
    .rp-btn {
      display: inline-flex; align-items: center; gap: 8px; padding: 8px 18px; border-radius: 8px;
      font-size: .9rem; font-weight: 700; background: linear-gradient(135deg, #1d4ed8, #2563eb);
      color: #fff; border: none; cursor: pointer;
    }
    .rp-btn:hover { color: #fff; opacity: .9; }
    .rp-btn:disabled { opacity: .5; cursor: not-allowed; }
    .rp-estado { font-size: .82rem; color: #64748b; margin-top: 12px; min-height: 1.2em; }
    .rp-estado.error { color: #dc2626; }
  </style>
</head>
<body>

<?php include("template/nav_side.php"); ?>
<div class="main-container">
  <div class="pd-ltr-20 xs-pd-20-10">
    <div class="min-height-200px">

      <div class="page-header">
        <div class="row align-items-center">
          <div class="col-md-8 col-sm-12">
            <div class="title"><h4>Remisiones por cliente libro a libro</h4></div>
            <nav aria-label="breadcrumb">
              <ol class="breadcrumb">
                <li class="breadcrumb-item active" aria-current="page">Remisiones y devoluciones de remisión CEUR desde World Office, por libro</li>
              </ol>
            </nav>
          </div>
        </div>
      </div>

      <div class="rp-section">
        <div class="rp-body">
          <div class="rp-filtros">
            <div>
              <label for="rp-desde">Desde</label>
              <input type="date" id="rp-desde" class="form-control form-control-sm" value="<?= substr($hoy, 0, 4) ?>-01-01">
            </div>
            <div>
              <label for="rp-hasta">Hasta</label>
              <input type="date" id="rp-hasta" class="form-control form-control-sm" value="<?= $hoy ?>">
            </div>
            <div style="min-width: 380px">
              <label for="rp-cliente">Cliente de World Office (opcional, vacío = todos)</label>
              <select id="rp-cliente" class="form-control form-control-sm"></select>
            </div>
            <div><button type="button" class="rp-btn" id="rp-consultar"><i class="bi bi-search"></i> Consultar</button></div>
            <div><a class="rp-btn" id="rp-excel" href="php/informe_remisiones_producto_excel.php"><i class="bi bi-file-earmark-excel"></i> Descargar Excel</a></div>
          </div>
          <div class="rp-estado" id="rp-estado"></div>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="vendors/scripts/core.js"></script>
<script src="vendors/scripts/script.min.js"></script>
<script src="vendors/scripts/process.js"></script>
<script src="vendors/scripts/layout-settings.js"></script>
<script src="src/plugins/select2/dist/js/select2.min.js"></script>
<script>
(function () {
  $('#rp-cliente').select2({
    placeholder: 'Busca el cliente por nombre o identificación...', allowClear: true, width: '100%', minimumInputLength: 2,
    ajax: { url: 'ajax/rp_buscar_clientes.php', dataType: 'json', delay: 300,
            data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: (d && d.results) || [] }; } },
    language: { inputTooShort: function () { return 'Escribe al menos 2 letras o números'; }, noResults: function () { return 'Sin coincidencias en World Office'; },
                searching: function () { return 'Buscando en World Office...'; } }
  });

  function parametros() {
    return { desde: $('#rp-desde').val(), hasta: $('#rp-hasta').val(), cliente: $('#rp-cliente').val() || '' };
  }
  function actualizarEnlaceExcel() {
    $('#rp-excel').attr('href', 'php/informe_remisiones_producto_excel.php?' + $.param(parametros()));
  }
  function numero(v) { return Math.round(v).toLocaleString('es-CO'); }

  function consultar() {
    var $estado = $('#rp-estado').attr('class', 'rp-estado').text('Consultando World Office...');
    $('#rp-consultar').prop('disabled', true);
    $.getJSON('php/informe_remisiones_producto_tabla.php', parametros())
      .done(function (resp) {
        if (!resp.success) {
          $estado.attr('class', 'rp-estado error').text(resp.message || 'No se pudo consultar el informe.');
          return;
        }
        var filas = resp.filas || [];
        var cantidad = filas.reduce(function (s, f) { return s + f.cantidad; }, 0);
        var total = filas.reduce(function (s, f) { return s + f.total; }, 0);
        $estado.text(filas.length ? filas.length.toLocaleString('es-CO') + ' clientes, ' + numero(cantidad) +
          ' unidades netas, total $ ' + numero(total) + '.' :'No hay remisiones ni devoluciones CEUR en ese rango' + (parametros().cliente ? ' para ese cliente.' : '.'));
      })
      .fail(function () { $estado.attr('class', 'rp-estado error').text('No se pudo consultar el informe.'); })
      .always(function () { $('#rp-consultar').prop('disabled', false); });
  }

  $('#rp-desde, #rp-hasta, #rp-cliente').on('change', actualizarEnlaceExcel);
  $('#rp-consultar').on('click', consultar);
  actualizarEnlaceExcel();
})();
</script>
</body>
</html>
