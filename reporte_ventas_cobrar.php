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
  <title>Inkpulse - Ventas por cobrar por cliente</title>
  <link rel="apple-touch-icon" sizes="180x180" href="vendors/images/apple-touch-icon.png" />
  <link rel="icon" type="image/png" sizes="32x32" href="vendors/images/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="vendors/images/favicon-16x16.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/core.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/icon-font.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/style.css" />
  <style>
    .vc-section { background: #fff; border-radius: 14px; box-shadow: 0 2px 10px rgba(15,23,42,.08); margin-bottom: 20px; }
    .vc-body { padding: 24px; }
    .vc-filtros { display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end; }
    .vc-filtros label { display: block; font-size: .75rem; color: #64748b; margin-bottom: 4px; }
    .vc-btn {
      display: inline-flex; align-items: center; gap: 8px; padding: 8px 18px; border-radius: 8px;
      font-size: .9rem; font-weight: 700; background: linear-gradient(135deg, #1d4ed8, #2563eb);
      color: #fff; border: none; cursor: pointer;
    }
    .vc-btn:hover { color: #fff; opacity: .9; }
    .vc-btn:disabled { opacity: .5; cursor: not-allowed; }
    .vc-estado { font-size: .82rem; color: #64748b; margin-top: 12px; min-height: 1.2em; }
    .vc-estado.error { color: #dc2626; }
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
            <div class="title"><h4>Ventas por cobrar por cliente</h4></div>
            <nav aria-label="breadcrumb">
              <ol class="breadcrumb">
                <li class="breadcrumb-item active" aria-current="page">Cartera, remisiones y devoluciones desde World Office</li>
              </ol>
            </nav>
          </div>
        </div>
      </div>

      <div class="vc-section">
        <div class="vc-body">
          <div class="vc-filtros">
            <div>
              <label for="vc-corte">Fecha de corte (cartera)</label>
              <input type="date" id="vc-corte" class="form-control form-control-sm" value="<?= $hoy ?>">
            </div>
            <div>
              <label for="vc-desde">Remisiones desde</label>
              <input type="date" id="vc-desde" class="form-control form-control-sm" value="<?= substr($hoy, 0, 4) ?>-01-01">
            </div>
            <div>
              <label for="vc-hasta">Remisiones hasta</label>
              <input type="date" id="vc-hasta" class="form-control form-control-sm" value="<?= $hoy ?>">
            </div>
            <div><button type="button" class="vc-btn" id="vc-consultar"><i class="bi bi-search"></i> Consultar</button></div>
            <div><a class="vc-btn" id="vc-excel" href="php/informe_cobrar_excel.php"><i class="bi bi-file-earmark-excel"></i> Descargar Excel</a></div>
          </div>
          <div class="vc-estado" id="vc-estado"></div>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="vendors/scripts/core.js"></script>
<script src="vendors/scripts/script.min.js"></script>
<script src="vendors/scripts/process.js"></script>
<script src="vendors/scripts/layout-settings.js"></script>
<script>
(function () {
  function parametros() {
    return { corte: $('#vc-corte').val(), desde: $('#vc-desde').val(), hasta: $('#vc-hasta').val() };
  }
  function actualizarEnlaceExcel() {
    $('#vc-excel').attr('href', 'php/informe_cobrar_excel.php?' + $.param(parametros()));
  }
  function consultar() {
    var $estado = $('#vc-estado').attr('class', 'vc-estado').text('Consultando World Office...');
    $('#vc-consultar').prop('disabled', true);
    $.getJSON('php/informe_cobrar_tabla.php', parametros())
      .done(function (resp) {
        if (!resp.success) {
          $estado.attr('class', 'vc-estado error').text(resp.message || 'No se pudo consultar el informe.');
          return;
        }
        var filas = resp.filas || [];
        var documentos = filas.reduce(function (s, f) { return s + f.documentos; }, 0);
        var neto = filas.reduce(function (s, f) { return s + f.neto; }, 0);
        $estado.text(filas.length.toLocaleString('es-CO') + ' clientes, ' + documentos.toLocaleString('es-CO') +
          ' documentos, neto total $ ' + Math.round(neto).toLocaleString('es-CO') + '.');
      })
      .fail(function () { $estado.attr('class', 'vc-estado error').text('No se pudo consultar el informe.'); })
      .always(function () { $('#vc-consultar').prop('disabled', false); });
  }

  $('#vc-corte, #vc-desde, #vc-hasta').on('change', actualizarEnlaceExcel);
  $('#vc-consultar').on('click', consultar);
  actualizarEnlaceExcel();
})();
</script>
</body>
</html>
