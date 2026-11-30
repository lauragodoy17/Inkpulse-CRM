<?php
/**
 * /reporte_vd_ventas.php
 * Menú Venta directa → Ventas por consecutivo (2026-11-30, la usuaria): a la fecha, cada venta directa en orden de
 * consecutivo (No. 1, 2, 3...) con el colegio, la fecha de la venta, cuánto se vendió y cómo se pagó (efectivo, QR / Bre-B
 * y datáfono). El consecutivo abre el formato de esa venta (ver_formato_venta_directa.php). Datos: cvd_ventas_lista
 * (includes/consolidado_vd_datos.php). Excel: php/vd_ventas_excel.php. Respeta el alcance por zona del usuario.
 */
require_once("php/aut.php");
require_once("conexion/bdd.php");
require_once("includes/consolidado_vd_datos.php");

dm_validar_acceso();
fvd_asegurar_tablas($bdd);

$hoy = date('Y-m-d');
$desde = cvd_fecha_valida($_GET['desde'] ?? '');
$hasta = cvd_fecha_valida($_GET['hasta'] ?? ''); // sin fechas: todas las ventas registradas a hoy
$periodos = cvd_periodos($bdd);
$periodo_sel = (int)($_GET['periodo'] ?? 0);
$ventas = cvd_ventas_lista($bdd, $desde, $hasta, $periodo_sel);

$cerradas = array_filter($ventas, fn($v) => $v['cerrada']);
$tot = [];
foreach (['unidades', 'total_venta'] as $k) $tot[$k] = array_sum(array_column($ventas, $k));
// El pago solo existe con el cierre de dinero: los totales de pago son de las ventas cerradas.
foreach (['efectivo', 'qr', 'datafono', 'recaudo', 'diferencia'] as $k) $tot[$k] = array_sum(array_column($cerradas, $k));
$n_colegios = count(array_unique(array_column($ventas, 'id_colegio')));

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$pesos = fn($v) => '$' . number_format((float)$v, 0, ',', '.');
$dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
$url_excel = 'php/vd_ventas_excel.php?' . http_build_query(['desde' => $desde, 'hasta' => $hasta, 'periodo' => $periodo_sel]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - Ventas directas por consecutivo</title>
  <link rel="apple-touch-icon" sizes="180x180" href="vendors/images/apple-touch-icon.png" />
  <link rel="icon" type="image/png" sizes="32x32" href="vendors/images/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="vendors/images/favicon-16x16.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" type="text/css" href="src/plugins/datatables/css/dataTables.bootstrap4.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/core.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/icon-font.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/style.css" />
  <style>
    .lm-count-badge { font-size:12px; color:#64748b; background:#f1f5f9; border-radius:20px; padding:3px 10px; font-weight:500; }
    .rvv-filtros { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
    .rvv-filtros label { margin:0; font-size:.8rem; color:#475569; font-weight:600; }
    .rvv-filtros input[type=date], .rvv-filtros select { height:38px; border:1px solid #cbd5e1; border-radius:8px; padding:0 10px; font-size:.86rem; }
    .rvv-filtros .ft-search { flex:1 1 220px; }
    .rvv-btn { display:inline-flex; align-items:center; gap:6px; height:38px; padding:0 14px; border-radius:8px; font-size:13px; font-weight:600; text-decoration:none; white-space:nowrap; border:1.5px solid; background:none; }
    .rvv-btn-filtrar { background:#1d4ed8; color:#fff; border-color:#1d4ed8; }
    .rvv-btn-xls { background:#f0fdf4; color:#15803d; border-color:#bbf7d0; }
    .rvv-btn-xls:hover { background:#16a34a; color:#fff; border-color:#16a34a; text-decoration:none; }
    .rvv-stats { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px; margin-bottom:16px; }
    .rvv-stat { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:12px 14px; }
    .rvv-stat small { display:block; color:#64748b; font-size:.74rem; font-weight:600; text-transform:uppercase; letter-spacing:.02em; }
    .rvv-stat strong { font-size:1.15rem; color:#0f172a; font-variant-numeric:tabular-nums; }
    #rvv-table thead th { background:#1d4ed8 !important; color:#fff !important; font-weight:600; font-size:.80rem; padding:11px 10px; white-space:nowrap; border:none; }
    #rvv-table tbody td { font-size:.84rem; vertical-align:middle; }
    #rvv-table tbody tr:nth-child(even) td { background:#f5f8ff; }
    #rvv-table td.n, #rvv-table tfoot td.n { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
    #rvv-table tfoot td { font-weight:700; background:#eff6ff; border-top:2px solid #1d4ed8; font-size:.84rem; }
    .rvv-no { display:inline-flex; align-items:center; gap:5px; font-weight:700; font-size:.95rem; color:#1d4ed8; background:#eff6ff; border:1.5px solid #bfdbfe; border-radius:8px; padding:3px 10px; text-decoration:none; white-space:nowrap; }
    .rvv-no:hover { background:#1d4ed8; color:#fff; border-color:#1d4ed8; text-decoration:none; }
    .rvv-colegio { font-weight:600; color:#0f172a; }
    .rvv-sub { display:block; font-size:.74rem; color:#64748b; }
    .rvv-pend { display:inline-block; font-size:.72rem; font-weight:700; color:#92400e; background:#fef3c7; border-radius:6px; padding:1px 7px; white-space:nowrap; }
    .rvv-ok { display:inline-block; font-size:.72rem; font-weight:700; color:#166534; background:#dcfce7; border-radius:6px; padding:1px 7px; }
    .rvv-cero { color:#cbd5e1; }
    .rvv-neg { color:#b91c1c; }
  </style>
</head>
<body>
<?php include("template/nav_side.php"); ?>
<div class="main-container">
  <div class="pd-ltr-20 xs-pd-20-10">
    <div class="min-height-200px">
      <div class="page-header">
        <div class="row align-items-center">
          <div class="col-md-9 col-sm-12">
            <div class="title"><h4>Ventas directas por consecutivo</h4></div>
            <small class="text-muted">Cada venta directa a la fecha: colegio, fecha, lo vendido y cómo se pagó. Haz clic en el número de la venta para abrir su formato.</small>
          </div>
        </div>
      </div>

      <div class="filter-toolbar">
        <form method="GET" class="rvv-filtros" id="rvv-form">
          <label for="rvv-desde">Desde</label><input type="date" id="rvv-desde" name="desde" value="<?= $e($desde) ?>">
          <label for="rvv-hasta">Hasta</label><input type="date" id="rvv-hasta" name="hasta" value="<?= $e($hasta) ?>">
          <select name="periodo" aria-label="Período">
            <option value="0">Todos los períodos</option>
            <?php foreach ($periodos as $p): ?>
              <option value="<?= (int)$p['id'] ?>"<?= $periodo_sel === (int)$p['id'] ? ' selected' : '' ?>>Período <?= $e($p['periodo']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="rvv-btn rvv-btn-filtrar"><i class="bi bi-funnel"></i> Filtrar</button>
          <div class="ft-search">
            <i class="bi bi-search ft-search-icon"></i>
            <input type="text" id="rvv-search" placeholder="Buscar colegio, número, responsable...">
          </div>
          <?php if ($ventas): ?><a class="rvv-btn rvv-btn-xls" href="<?= $e($url_excel) ?>"><i class="bi bi-file-earmark-excel"></i> Exportar Excel</a><?php endif; ?>
        </form>
      </div>

      <div class="rvv-stats">
        <div class="rvv-stat"><small>Ventas</small><strong><?= count($ventas) ?></strong> <span class="rvv-sub"><?= $n_colegios ?> colegio<?= $n_colegios === 1 ? '' : 's' ?> · <?= count($cerradas) ?> cerrada<?= count($cerradas) === 1 ? '' : 's' ?></span></div>
        <div class="rvv-stat"><small>Total vendido</small><strong><?= $pesos($tot['total_venta']) ?></strong> <span class="rvv-sub"><?= number_format($tot['unidades'], 0, ',', '.') ?> unidades</span></div>
        <div class="rvv-stat"><small>Efectivo</small><strong><?= $pesos($tot['efectivo']) ?></strong></div>
        <div class="rvv-stat"><small>QR (Bre-B)</small><strong><?= $pesos($tot['qr']) ?></strong></div>
        <div class="rvv-stat"><small>Datáfono</small><strong><?= $pesos($tot['datafono']) ?></strong></div>
        <div class="rvv-stat"><small>Recaudado</small><strong><?= $pesos($tot['recaudo']) ?></strong></div>
      </div>

      <div class="modern-card">
        <div class="card-head">
          <h5><i class="bi bi-receipt mr-2"></i> Ventas <?= $hasta !== '' ? 'hasta el ' . $e(date('d/m/Y', strtotime($hasta))) : 'a la fecha (' . date('d/m/Y') . ')' ?></h5>
          <span class="lm-count-badge" id="rvv-count"><?= count($ventas) ?> ventas</span>
        </div>
        <div class="table-responsive px-2 pb-2">
          <table class="table table-sm table-hover" id="rvv-table" style="width:100%">
            <thead><tr>
              <th>No. venta</th><th>Colegio</th><th>Fecha de venta</th><th>Unidades</th><th>Total vendido</th>
              <th>Efectivo</th><th>QR (Bre-B)</th><th>Datáfono</th><th>Recaudado</th><th>Diferencia</th><th>Estado</th>
            </tr></thead>
            <tbody>
              <?php foreach ($ventas as $v): $ts = strtotime($v['fecha']); $pag = fn($x) => $v['cerrada'] ? $pesos($x) : '<span class="rvv-cero">—</span>'; ?>
              <tr>
                <td data-order="<?= (int)$v['consecutivo'] ?>"><a class="rvv-no" href="ver_formato_venta_directa.php?id=<?= (int)$v['id'] ?>" title="Abrir el formato de la venta No. <?= (int)$v['consecutivo'] ?>"><i class="bi bi-file-earmark-text"></i> No. <?= (int)$v['consecutivo'] ?></a></td>
                <td><span class="rvv-colegio"><?= $e($v['colegio']) ?></span><span class="rvv-sub">DANE <?= $e($v['dane']) ?><?= $v['ciudad'] ? ' · ' . $e($v['ciudad']) : '' ?><?= $v['responsable'] !== '' ? ' · ' . $e($v['responsable']) : '' ?></span></td>
                <td data-order="<?= $e($v['fecha']) ?>" style="white-space:nowrap"><?= $dias[(int)date('w', $ts)] ?> <?= date('d/m/Y', $ts) ?></td>
                <td class="n"><?= number_format($v['unidades'], 0, ',', '.') ?></td>
                <td class="n" data-order="<?= $v['total_venta'] ?>"><strong><?= $pesos($v['total_venta']) ?></strong></td>
                <td class="n" data-order="<?= $v['efectivo'] ?>"><?= $pag($v['efectivo']) ?></td>
                <td class="n" data-order="<?= $v['qr'] ?>"><?= $pag($v['qr']) ?></td>
                <td class="n" data-order="<?= $v['datafono'] ?>"><?= $pag($v['datafono']) ?></td>
                <td class="n" data-order="<?= $v['recaudo'] ?>"><?= $pag($v['recaudo']) ?></td>
                <td class="n<?= $v['cerrada'] && $v['diferencia'] < 0 ? ' rvv-neg' : '' ?>" data-order="<?= $v['diferencia'] ?>"><?= $pag($v['diferencia']) ?></td>
                <td><?= $v['cerrada'] ? '<span class="rvv-ok">Cerrada</span>' : '<span class="rvv-pend" title="El pago se registra en el cierre de dinero; el total vendido es preliminar.">' . $e($v['estado_texto']) . '</span>' ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <?php if ($ventas): ?>
            <tfoot><tr>
              <td colspan="3">TOTAL</td>
              <td class="n"><?= number_format($tot['unidades'], 0, ',', '.') ?></td>
              <td class="n"><?= $pesos($tot['total_venta']) ?></td>
              <td class="n"><?= $pesos($tot['efectivo']) ?></td>
              <td class="n"><?= $pesos($tot['qr']) ?></td>
              <td class="n"><?= $pesos($tot['datafono']) ?></td>
              <td class="n"><?= $pesos($tot['recaudo']) ?></td>
              <td class="n<?= $tot['diferencia'] < 0 ? ' rvv-neg' : '' ?>"><?= $pesos($tot['diferencia']) ?></td>
              <td></td>
            </tr></tfoot>
            <?php endif; ?>
          </table>
          <small class="text-muted d-block px-1 pt-1">Las ventas sin cierre de dinero muestran el total vendido preliminar (del cierre del inventario) y el pago en "—" hasta que se registre; los totales de efectivo, QR, datáfono, recaudado y diferencia son solo de las ventas cerradas.</small>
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
<script src="src/plugins/datatables/js/jquery.dataTables.min.js"></script>
<script src="src/plugins/datatables/js/dataTables.bootstrap4.min.js"></script>
<script src="src/ink-alerts.js"></script>
<script>
$(function () {
  var t = $('#rvv-table').DataTable({
    autoWidth: false, order: [[0, 'asc']], pageLength: 50,
    language: {
      lengthMenu: 'Mostrar _MENU_ ventas', zeroRecords: 'No se encontraron ventas', emptyTable: 'No hay ventas directas en el rango seleccionado',
      info: 'Mostrando _START_ a _END_ de _TOTAL_ ventas', infoEmpty: 'Sin ventas', infoFiltered: '(filtrado de _MAX_ ventas)',
      search: '', paginate: { first: '«', previous: '‹', next: '›', last: '»' }
    },
    initComplete: function () { $('.dataTables_filter').hide(); },
    drawCallback: function () { $('#rvv-count').text(this.api().page.info().recordsDisplay + ' ventas'); }
  });
  $('#rvv-search').on('keyup', function () { t.search(this.value).draw(); });
  $('#rvv-form').on('submit', function () { $('#rvv-search').prop('disabled', true); });
});
</script>
</body>
</html>
