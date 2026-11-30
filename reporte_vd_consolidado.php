<?php
/**
 * /reporte_vd_consolidado.php
 * Menú Venta directa → Consolidado de ventas (2026-11-30, la usuaria): por colegio, los títulos adoptados y una columna por
 * cada venta realizada (número consecutivo, fecha, documentos asociados) con las unidades y el valor de cada título, y al
 * pie cómo se pagó cada venta (efectivo, datáfono, Bre-B). Datos: includes/consolidado_vd_datos.php. Excel:
 * php/vd_consolidado_excel.php. Respeta el alcance por zona del usuario (dm_filtro_alcance_sql).
 */
require_once("php/aut.php");
require_once("conexion/bdd.php");
require_once("includes/consolidado_vd_datos.php");

dm_validar_acceso();
fvd_asegurar_tablas($bdd);

$periodos = cvd_periodos($bdd);
$periodo_sel = isset($_GET['periodo']) ? (int)$_GET['periodo'] : (int)($periodos[0]['id'] ?? 0);
$colegios_filtro = $periodo_sel ? cvd_colegios($bdd, $periodo_sel) : [];
$colegio_sel = (int)($_GET['colegio'] ?? 0);
if (!isset($colegios_filtro[$colegio_sel])) $colegio_sel = 0;
$datos = $periodo_sel ? cvd_consolidado($bdd, $periodo_sel, $colegio_sel) : [];

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$pesos = fn($v) => '$' . number_format((float)$v, 0, ',', '.');
$num = fn($v) => (int)$v === 0 ? '<span class="cvd-cero">0</span>' : number_format((int)$v, 0, ',', '.');
$fecha = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
$url_excel = 'php/vd_consolidado_excel.php?' . http_build_query(['periodo' => $periodo_sel, 'colegio' => $colegio_sel]);
$PAGOS = ['total_venta' => 'Total venta', 'efectivo' => 'Efectivo', 'datafono' => 'Datáfono', 'breb' => 'Bre-B', 'recaudo' => 'Recaudo (efectivo + datáfono + Bre-B)', 'diferencia' => 'Diferencia (recaudo − total venta)'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - Consolidado de venta directa</title>
  <link rel="apple-touch-icon" sizes="180x180" href="vendors/images/apple-touch-icon.png" />
  <link rel="icon" type="image/png" sizes="32x32" href="vendors/images/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="vendors/images/favicon-16x16.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/core.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/icon-font.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/style.css" />
  <style>
    .cvd-filtros { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
    .cvd-filtros select { height:38px; border:1px solid #cbd5e1; border-radius:8px; padding:0 10px; font-size:.86rem; min-width:160px; }
    .cvd-filtros .ft-search { flex:1 1 240px; }
    .cvd-btn-xls { display:inline-flex; align-items:center; gap:6px; height:38px; padding:0 14px; border-radius:8px; font-size:13px; font-weight:600; background:#f0fdf4; color:#15803d; border:1.5px solid #bbf7d0; text-decoration:none; white-space:nowrap; }
    .cvd-btn-xls:hover { background:#16a34a; color:#fff; border-color:#16a34a; text-decoration:none; }
    .cvd-resumen { display:flex; flex-wrap:wrap; gap:8px; font-size:.8rem; color:#475569; }
    .cvd-resumen span { background:#f1f5f9; border-radius:20px; padding:3px 10px; }
    .cvd-wrap { overflow:auto; max-height:75vh; border-top:1px solid #e2e8f0; }
    .cvd-tabla { border-collapse:separate; border-spacing:0; width:max-content; min-width:100%; font-size:.8rem; }
    .cvd-tabla th, .cvd-tabla td { padding:5px 8px; border-bottom:1px solid #e2e8f0; border-right:1px solid #eef2f7; white-space:nowrap; }
    .cvd-tabla thead th { position:sticky; background:#1d4ed8; color:#fff; font-weight:600; z-index:2; vertical-align:top; }
    .cvd-tabla thead tr:nth-child(1) th { top:0; }
    .cvd-tabla thead tr:nth-child(2) th { top:var(--cvd-h1, 112px); font-size:.72rem; text-align:center; background:#1e40af; }
    .cvd-tabla .cvd-fija { position:sticky; left:0; background:#fff; z-index:1; min-width:300px; max-width:380px; white-space:normal; }
    .cvd-tabla thead .cvd-fija { z-index:3; background:#1d4ed8; }
    .cvd-tabla td.n { text-align:right; font-variant-numeric:tabular-nums; }
    .cvd-tabla td.cvd-tot, .cvd-tabla th.cvd-tot { background:#eff6ff; font-weight:600; }
    .cvd-tabla thead th.cvd-tot { background:#0f172a; }
    .cvd-cero { color:#cbd5e1; }
    .cvd-venta-h { min-width:200px; white-space:normal; line-height:1.35; }
    .cvd-venta-h a { color:#fff; text-decoration:underline; font-weight:700; font-size:.86rem; }
    .cvd-venta-h small { display:block; font-weight:400; opacity:.92; }
    .cvd-venta-h .cvd-docs { display:block; font-size:.7rem; margin-top:3px; opacity:.92; }
    .cvd-venta-h .cvd-docs a { font-size:.7rem; font-weight:600; }
    .cvd-pre { display:inline-block; margin-top:3px; background:#fef3c7; color:#92400e; border-radius:6px; padding:1px 6px; font-size:.68rem; font-weight:700; }
    .cvd-grupo td { background:#e0e7ff !important; color:#1e3a8a; font-weight:700; font-size:.76rem; text-transform:uppercase; letter-spacing:.02em; }
    .cvd-grupo td.cvd-fija { background:#e0e7ff; }
    .cvd-fuera td { color:#9a3412; }
    .cvd-tabla tfoot td { background:#f8fafc; font-weight:600; }
    .cvd-tabla tfoot td.cvd-fija { background:#f8fafc; }
    .cvd-tabla tfoot tr.cvd-sep td { border-top:2px solid #1d4ed8; }
    .cvd-tabla tfoot tr.cvd-recaudo td { background:#fef9c3; }
    .cvd-tabla tfoot tr.cvd-recaudo td.cvd-fija { background:#fef9c3; }
    .cvd-neg { color:#b91c1c; }
    .cvd-vacio { padding:40px; text-align:center; color:#64748b; }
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
            <div class="title"><h4>Consolidado de venta directa</h4></div>
            <small class="text-muted">Por colegio: títulos adoptados, unidades y valor vendidos en cada venta, documentos asociados y medios de pago.</small>
          </div>
        </div>
      </div>

      <div class="filter-toolbar">
        <form method="GET" class="cvd-filtros" id="cvd-form">
          <select name="periodo" onchange="this.form.colegio.value='0'; this.form.submit()" aria-label="Período">
            <?php if (!$periodos): ?><option value="0">Sin ventas registradas</option><?php endif; ?>
            <?php foreach ($periodos as $p): ?>
              <option value="<?= (int)$p['id'] ?>"<?= $periodo_sel === (int)$p['id'] ? ' selected' : '' ?>>Período <?= $e($p['periodo']) ?></option>
            <?php endforeach; ?>
          </select>
          <select name="colegio" onchange="this.form.submit()" aria-label="Colegio">
            <option value="0">Todos los colegios</option>
            <?php foreach ($colegios_filtro as $id => $nom): ?>
              <option value="<?= (int)$id ?>"<?= $colegio_sel === (int)$id ? ' selected' : '' ?>><?= $e($nom) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="ft-search">
            <i class="bi bi-search ft-search-icon"></i>
            <input type="text" id="cvd-search" placeholder="Buscar título...">
          </div>
          <?php if ($datos): ?><a class="cvd-btn-xls" href="<?= $e($url_excel) ?>"><i class="bi bi-file-earmark-excel"></i> Exportar Excel</a><?php endif; ?>
        </form>
      </div>

      <?php if (!$datos): ?>
        <div class="modern-card"><div class="cvd-vacio"><i class="bi bi-inbox" style="font-size:28px"></i><br>No hay ventas directas registradas en el período.</div></div>
      <?php endif; ?>

      <?php foreach ($datos as $col):
        $nv = count($col['ventas']);
        $hay_pre = (bool)array_filter($col['ventas'], fn($v) => !$v['cerrada']); ?>
      <div class="modern-card mb-4">
        <div class="card-head" style="flex-wrap:wrap; gap:8px">
          <h5><i class="bi bi-building mr-2"></i> <?= $e($col['colegio']) ?></h5>
          <div class="cvd-resumen">
            <span>DANE <?= $e($col['dane']) ?></span>
            <?php if ($col['ciudad']): ?><span><?= $e($col['ciudad']) ?></span><?php endif; ?>
            <span>Período <?= $e($col['periodo']) ?></span>
            <?php if ($col['numero_adopcion']): ?><span>Adopción No. <?= $e($col['numero_adopcion']) ?></span><?php endif; ?>
            <span><?= (int)$col['adoptados'] ?> títulos adoptados</span>
            <span><?= $nv ?> venta<?= $nv === 1 ? '' : 's' ?></span>
            <span><strong><?= $pesos($col['total_v']) ?></strong> · <?= number_format($col['total_u'], 0, ',', '.') ?> unidades</span>
          </div>
        </div>
        <?php if ($hay_pre): ?>
          <div class="px-3 pb-2"><small class="text-muted"><span class="cvd-pre">PRELIMINAR</span> = venta sin cierre de dinero: las unidades son las del cierre del inventario y el pago aún no está registrado.</small></div>
        <?php endif; ?>
        <div class="cvd-wrap">
          <table class="cvd-tabla">
            <thead>
              <tr>
                <th class="cvd-fija" rowspan="2">Título</th>
                <?php foreach ($col['ventas'] as $v): $d = $v['documentos']; ?>
                  <th colspan="2" class="cvd-venta-h">
                    <a href="ver_formato_venta_directa.php?id=<?= (int)$v['id'] ?>" title="Ver el formato de venta directa">Venta No. <?= (int)$v['consecutivo'] ?></a>
                    <small><?= $e($fecha($v['fecha'])) ?><?= $v['responsable'] !== '' ? ' · ' . $e($v['responsable']) : '' ?></small>
                    <span class="cvd-docs">
                      Pedido: <?= $e($d['pedidos'] ?: '—') ?><br>
                      Remisión WO: <?= $e($d['remisiones'] ?: '—') ?><br>
                      Devolución: <?php if ($d['devoluciones']): echo implode(', ', array_map(fn($x) => '<a href="devolucion_colegio.php?id_pedido=' . (int)$x['id'] . '">' . $e($x['texto']) . '</a>', $d['devoluciones'])); else: ?>—<?php endif; ?>
                    </span>
                    <?php if (!$v['cerrada']): ?><span class="cvd-pre" title="<?= $e($v['estado_texto']) ?>">PRELIMINAR · <?= $e($v['estado_texto']) ?></span><?php endif; ?>
                  </th>
                <?php endforeach; ?>
                <th colspan="2" class="cvd-tot">Total colegio</th>
              </tr>
              <tr>
                <?php for ($i = 0; $i <= $nv; $i++): ?><th<?= $i === $nv ? ' class="cvd-tot"' : '' ?>>Unid.</th><th<?= $i === $nv ? ' class="cvd-tot"' : '' ?>>Valor</th><?php endfor; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($col['grupos'] as $g): ?>
                <tr class="cvd-grupo"><td class="cvd-fija"><?= $e($g['grupo']) ?> <span style="font-weight:500">(<?= count($g['filas']) ?>)</span></td><td colspan="<?= 2 * ($nv + 1) ?>"></td></tr>
                <?php foreach ($g['filas'] as $r): ?>
                <tr class="cvd-fila<?= $r['adoptado'] ? '' : ' cvd-fuera' ?>">
                  <td class="cvd-fija"><?= $e($r['libro']) ?></td>
                  <?php foreach ($col['ventas'] as $v): $x = $r['ventas'][$v['id']] ?? ['u' => 0, 'v' => 0]; ?>
                    <td class="n"><?= $num($x['u']) ?></td><td class="n"><?= $x['v'] ? $pesos($x['v']) : '<span class="cvd-cero">—</span>' ?></td>
                  <?php endforeach; ?>
                  <td class="n cvd-tot"><?= $num($r['total_u']) ?></td><td class="n cvd-tot"><?= $r['total_v'] ? $pesos($r['total_v']) : '<span class="cvd-cero">—</span>' ?></td>
                </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr class="cvd-sep">
                <td class="cvd-fija">TOTAL VENDIDO POR TÍTULOS</td>
                <?php foreach ($col['ventas'] as $v): $t = $col['totales'][$v['id']]; ?>
                  <td class="n"><?= number_format($t['u'], 0, ',', '.') ?></td><td class="n"><?= $pesos($t['v']) ?></td>
                <?php endforeach; ?>
                <td class="n cvd-tot"><?= number_format($col['total_u'], 0, ',', '.') ?></td><td class="n cvd-tot"><?= $pesos($col['total_v']) ?></td>
              </tr>
              <tr>
                <td class="cvd-fija">Kits vendidos</td>
                <?php foreach ($col['ventas'] as $v): ?><td class="n" colspan="2"><?= (int)$v['kits'] ?></td><?php endforeach; ?>
                <td class="n cvd-tot" colspan="2"><?= array_sum(array_column($col['ventas'], 'kits')) ?></td>
              </tr>
              <?php foreach ($PAGOS as $k => $lbl): ?>
              <tr class="<?= $k === 'total_venta' ? 'cvd-sep' : '' ?><?= $k === 'recaudo' ? ' cvd-recaudo' : '' ?>">
                <td class="cvd-fija"><?= $e($lbl) ?></td>
                <?php foreach ($col['ventas'] as $v): $val = $v[$k]; $pend = !$v['cerrada'] && $k !== 'total_venta'; ?>
                  <td class="n<?= $k === 'diferencia' && $val < 0 ? ' cvd-neg' : '' ?>" colspan="2"><?= $pend ? '<span class="cvd-cero">Pendiente</span>' : $pesos($val) ?></td>
                <?php endforeach; ?>
                <td class="n cvd-tot<?= $k === 'diferencia' && $col['pago'][$k] < 0 ? ' cvd-neg' : '' ?>" colspan="2"><?= $pesos($col['pago'][$k]) ?></td>
              </tr>
              <?php endforeach; ?>
            </tfoot>
          </table>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php include("template/footer.php"); ?>
  </div>
</div>
<script src="vendors/scripts/core.js"></script>
<script src="vendors/scripts/script.min.js"></script>
<script src="vendors/scripts/process.js"></script>
<script src="vendors/scripts/layout-settings.js"></script>
<script src="src/ink-alerts.js"></script>
<script>
$(function () {
  // La segunda fila del encabezado se pega debajo de la primera (su alto depende de los documentos de cada venta).
  $('.cvd-tabla').each(function () { this.style.setProperty('--cvd-h1', $(this).find('thead tr:first').outerHeight() + 'px'); });
  // Búsqueda por título: oculta las filas que no coinciden y los grupos que quedan vacíos.
  $('#cvd-search').on('keyup', function () {
    var q = this.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
    $('.cvd-tabla tbody').each(function () {
      var $grupo = null, visibles = 0;
      $(this).children('tr').each(function () {
        var $tr = $(this);
        if ($tr.hasClass('cvd-grupo')) { if ($grupo) $grupo.toggle(visibles > 0 || !q); $grupo = $tr; visibles = 0; return; }
        var ok = !q || $tr.children('td:first').text().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').indexOf(q) >= 0;
        $tr.toggle(ok);
        if (ok) visibles++;
      });
      if ($grupo) $grupo.toggle(visibles > 0 || !q);
    });
  });
  $('#cvd-form').on('submit', function () { $('#cvd-search').prop('disabled', true); });
});
</script>
</body>
</html>
