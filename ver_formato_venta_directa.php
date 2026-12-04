<?php
/**
 * /ver_formato_venta_directa.php?id=N[&acta=entrega|recepcion]
 * Impresiones del formato de venta directa (se firma en papel, pedido de la usuaria 2026-10-22). Cada acta
 * con firmas arrastra lo de los pasos anteriores para que se pueda verificar en papel:
 *   acta=entrega    datos generales + solicitud + inventario a entregar/entregado, cajas y firmas de
 *                   aux. de bodega que entrega y responsable de la venta.
 *   acta=recepcion  lo anterior + devolución documentada (devueltas por fila, documento y saldo) con
 *                   columnas de recibido/diferencia y firma del aux. de bodega que recibe.
 *   (sin acta)      formato completo, mismo orden del Excel que reemplaza: inventario, caja, firmas,
 *                   observaciones e historial de etapas.
 * Una firma ya registrada (dibujada o subida) sale impresa; si no, queda el espacio para firmar.
 * Se diligencia en formato_venta_directa.php. Ver includes/formatos_vd_datos.php.
 */
require_once("php/aut.php");
require_once("conexion/bdd.php");
require_once("includes/formatos_vd_datos.php");

dm_validar_acceso();
fvd_asegurar_tablas($bdd);

$f = fvd_obtener($bdd, (int)($_GET['id'] ?? 0));
if (!$f) {
  header('Location: formatos_venta_directa.php?ink_status=error&ink_msg=' . urlencode('El formato no existe o no está en tu alcance.'));
  exit;
}
// 2026-11-24 (la usuaria): el formato se consulta en cualquier momento (antes solo al confirmar el cierre de dinero de un
// formato automático) y se actualiza en vivo: solicitado, remisionado, devuelto y vendido (ajax/formatos_vd_avance.php).
// Datos de la venta que falten (jornada, contacto y dirección del colegio, responsable del pedido).
if ($f['automatico'] && fvd_completar_datos_venta($bdd, $f['id'])) $f = fvd_obtener($bdd, $f['id']);
// Pedido y remisiones de cada fila (2026-11-23): se consultan una vez y quedan guardados.
if (fvd_asegurar_referencias($bdd, $f)) $f = fvd_obtener($bdd, $f['id']);
$acta = !$f['automatico'] && in_array($_GET['acta'] ?? '', ['entrega', 'recepcion'], true) ? $_GET['acta'] : 'completo';
if ($acta === 'recepcion' && !$f['legalizacion'] && $f['etapa'] < FVD_ETAPA_RECIBIDO) $acta = 'completo'; // sin devolución no hay acta de recepción
$anulado = !$f['activo'];
$hist = fvd_historial($bdd, $f['id']);
$entregado = $f['etapa'] >= FVD_ETAPA_ENTREGADO;
$devuelto = $f['etapa'] >= FVD_ETAPA_DEV_GENERADA;
$conciliado = $f['etapa'] >= FVD_ETAPA_CONCILIADO; // vendidas, inventario final y precios guardados
$recibido = $f['etapa'] >= FVD_ETAPA_RECIBIDO;
// Formato automático (2026-11-13): sin entrega ni recepción en bodega; no lleva auxiliares de bodega, firmas ni recibidas.
$sin_bodega = !empty($f['automatico']);
$pesos = fn($v) => '$ ' . number_format((float)$v, 0, ',', '.');
$h = fn($v) => htmlspecialchars((string)$v);
$horas = trim(($f['hora_inicio'] ? date('g:i A', strtotime($f['hora_inicio'])) : '') . ($f['hora_fin'] ? ' - ' . date('g:i A', strtotime($f['hora_fin'])) : ''));
$t = ['sol' => 0, 'prop' => 0, 'ini' => 0, 'dev' => 0, 'fin' => 0, 'vend' => 0, 'rec' => 0];
foreach ($f['items'] as $it) {
  // Los libros de un paquete abierto ya cuentan en la fila del paquete (solicitud / entregado).
  if (!fvd_item_de_devolucion($it) || $it['tipo'] === FVD_TIPO_SUELTO_PAQ) { $t['sol'] += $it['solicitud']; $t['prop'] += $it['inv_propuesto']; $t['ini'] += $it['inv_inicial']; }
  $t['dev'] += (int)$it['devueltas'];
  $t['fin'] += $it['inv_final']; $t['vend'] += $it['vendidas']; $t['rec'] += (int)$it['recibidas'];
  // Vendidas según la devolución: el libro suelto de un paquete abierto resta.
  $t['vend_dev'] = ($t['vend_dev'] ?? 0) + fvd_vendidas_item($it);
}
// Fecha en que se completó una etapa (último registro del historial).
$fecha_etapa = function ($et) use ($hist) {
  $r = null;
  foreach ($hist as $x) if ($x['modulo'] === FVD_MODULO_ETAPAS && (int)$x['estado'] === (int)$et) $r = $x;
  return $r ? date('d/m/Y g:i A', strtotime($r['fecha'])) : '';
};
$firma = function ($tipo) use ($f, $h) {
  $fi = $f['firmas'][$tipo] ?? null;
  if (!$fi) return '';
  return ($fi['es_pdf'] ? '<a href="' . $h($fi['url']) . '" target="_blank">Firma (PDF)</a>' : '<img src="' . $h($fi['url']) . '" alt="Firma">')
       . '<div class="fx-det">' . $h($fi['nombre']) . ' · ' . $h(date('d/m/Y g:i A', strtotime($fi['created_at']))) . '</div>';
};
/** Recuadro para firmar en papel: la firma registrada si existe; si no, el espacio en blanco. */
$caja_firma = function ($tipo, $nombre, $fecha) use ($f, $h) {
  $fi = $f['firmas'][$tipo] ?? null; ?>
  <div class="fx-fbox">
    <div class="fx-fbox-tit"><?= $h(FVD_FIRMAS[$tipo]) ?></div>
    <div class="fx-fbox-area"><?php if ($fi && !$fi['es_pdf']): ?><img src="<?= $h($fi['url']) ?>" alt="Firma"><?php elseif ($fi): ?><a href="<?= $h($fi['url']) ?>" target="_blank">Firma registrada (PDF)</a><?php endif; ?></div>
    <div class="fx-fbox-lin"><span>Firma</span></div>
    <div class="fx-fbox-dato">Nombre: <b><?= $h($nombre) ?></b></div>
    <div class="fx-fbox-dato">Fecha y hora: <b><?= $h($fecha) ?></b></div>
  </div>
<?php };
$st = $bdd->prepare("SELECT CONCAT(TRIM(nombres), ' ', TRIM(apellidos)) FROM usuarios WHERE id = ?");
$st->execute([(int)$_SESSION['id']]);
$impreso_por = (string)$st->fetchColumn();
$titulo_acta = ['entrega' => 'Acta de entrega de inventario', 'recepcion' => 'Acta de recepción de devolución', 'completo' => ''][$acta];
// Valores en vivo (2026-11-24): con el cierre del inventario hecho, los precios guardados; antes, los vigentes (provisional).
$en_vivo = $f['activo'] && $f['etapa'] < FVD_ETAPA_CERRADO;
$con_devolucion = $devuelto || (bool)$f['legalizacion'];
[$conc_v, $tot_v] = fvd_conciliar($f, $conciliado ? null : fvd_precios_actuales($bdd, $f));
$conc_por_id = array_column($conc_v, null, 'id');
// Tabla por grado del cierre de ventas (2026-11-26, includes/formatos_vd_libros.php): si el formato la tiene, el formato
// completo la muestra en lugar de la tabla de paquetes y libros sueltos.
$cl_filas = fvdl_sincronizar($bdd, $f);
$cl = $cl_filas ? fvdl_calcular($bdd, $f, $cl_filas) : null;
$huella = fvd_huella($bdd, $f['id']);
// Momento de la operación (2026-11-24, la usuaria): se ve en la etiqueta del título y en las columnas pendientes de la tabla.
$n_devs = count($f['legalizacion']['ids'] ?? []);
$momento = $f['reservado'] ? 'Consecutivo reservado · falta la devolución' : ($f['etapa'] >= FVD_ETAPA_CERRADO ? 'Operación cerrada'
  : ($con_devolucion ? ($n_devs > 1 ? '2ª devolución registrada · falta el cierre de dinero' : 'Devolución registrada · falta el cierre de dinero')
  : ($entregado ? 'Remisionado · falta la devolución' : 'Solicitado · falta la entrega')));
$pend = fn($ok) => $ok ? '' : '<div class="fx-th-pend fx-noprint">Pendiente</div>';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - <?= $h(($titulo_acta ? $titulo_acta . ' · ' : '') . fvd_numero($f['consecutivo'])) ?></title>
  <link rel="apple-touch-icon" sizes="180x180" href="vendors/images/apple-touch-icon.png" />
  <link rel="icon" type="image/png" sizes="32x32" href="vendors/images/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="vendors/images/favicon-16x16.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/core.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/icon-font.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/style.css" />
  <style>
    .fx-doc { background:#fff; border-radius:16px; box-shadow:0 2px 12px rgba(15,23,42,.07); padding:26px 30px; }
    .fx-tit { text-align:center; font-size:1.15rem; font-weight:800; color:#0f172a; border:1px solid #cbd5e1; padding:8px; margin:0; }
    .fx-tit small { display:block; font-size:.8rem; font-weight:700; color:#475569; }
    .fx-col { text-align:center; font-weight:800; border:1px solid #cbd5e1; border-top:none; padding:6px; }
    .fx-anulado { display:inline-block; background:#fee2e2; color:#dc2626; border-radius:20px; padding:2px 12px; font-size:.78rem; font-weight:700; margin-left:8px; vertical-align:middle; }
    .fx-pend { display:inline-block; background:#fef3c7; color:#b45309; border-radius:20px; padding:2px 12px; font-size:.78rem; font-weight:700; margin-left:8px; vertical-align:middle; }
    .fx-leg { display:inline-block; background:#dcfce7; color:#15803d; border-radius:20px; padding:2px 12px; font-size:.78rem; font-weight:700; margin-left:8px; vertical-align:middle; }
    .fx-datos { display:grid; grid-template-columns:1fr 1fr; border:1px solid #cbd5e1; border-top:none; font-size:.85rem; }
    .fx-datos div { padding:5px 10px; border-bottom:1px solid #e2e8f0; }
    .fx-datos b { text-transform:uppercase; font-size:.78rem; }
    .fx-sec { font-size:.8rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#0f172a; background:#e2e8f0; border:1px solid #cbd5e1; padding:5px 10px; margin:16px 0 0; }
    .fx-tabla { width:100%; font-size:.84rem; border-collapse:collapse; margin-top:14px; }
    .fx-sec + .table-responsive .fx-tabla, .fx-sec + .fx-tabla { margin-top:0; }
    .fx-tabla th { background:#f1f5f9; color:#0f172a; font-size:.72rem; font-weight:800; padding:7px; text-align:center; border:1px solid #cbd5e1; text-transform:uppercase; }
    .fx-tabla td { padding:6px 8px; border:1px solid #cbd5e1; }
    .fx-tabla tbody tr:nth-child(even) td { background:#f8fafc; }
    .fx-tabla .c { text-align:center; } .fx-tabla .r { text-align:right; white-space:nowrap; }
    .fx-tabla td.fx-blanco { min-width:90px; background:#fff !important; }
    .fx-tabla tfoot td { font-weight:800; border-top:2px solid #0f172a; }
    .fx-tabla tbody tr.fx-curso.fx-plan td { background:#dcfce7 !important; color:#166534; }
    .fx-tabla th .fx-th-ref { font-size:.68rem; font-weight:700; color:#1d4ed8; text-transform:none; margin-top:2px; }
    .fx-tabla tbody tr.fx-curso td { background:#e2e8f0 !important; font-weight:800; font-size:.74rem; text-transform:uppercase; letter-spacing:.03em; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    .fx-tabla tbody tr.fx-grado td { background:#e0e7ff !important; color:#1e1b4b; font-weight:800; font-size:.76rem; letter-spacing:.03em; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    .fx-tabla tbody tr.fx-grado.fx-grado-falta td { background:#fde047 !important; color:#713f12; }
    .fx-det { font-size:.74rem; color:#475569; }
    .fx-resumen { display:grid; grid-template-columns:repeat(3,1fr); border:1px solid #cbd5e1; border-top:none; font-size:.84rem; }
    .fx-resumen div { padding:5px 10px; border-right:1px solid #e2e8f0; }
    .fx-resumen b { text-transform:uppercase; font-size:.74rem; }
    .fx-caja { display:grid; grid-template-columns:minmax(260px,1.2fr) 1fr; gap:18px; margin-top:18px; }
    .fx-caja table { width:100%; font-size:.84rem; border-collapse:collapse; }
    .fx-caja td { padding:5px 10px; border:1px solid #cbd5e1; }
    .fx-caja td:first-child { background:#e5e7eb; font-weight:700; text-transform:uppercase; font-size:.76rem; }
    .fx-caja td.r { text-align:right; white-space:nowrap; width:42%; }
    .fx-firmas td { height:70px; vertical-align:top; text-align:center; font-weight:800; font-size:.8rem; background:#fff !important; text-transform:uppercase; }
    .fx-firmas img { max-width:220px; max-height:70px; display:block; margin:4px auto 0; }
    .fx-firmas .fx-det { text-transform:none; font-weight:500; }
    .fx-fboxes { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:16px; margin-top:16px; page-break-inside:avoid; }
    .fx-fbox { border:1px solid #cbd5e1; padding:10px 12px; font-size:.82rem; }
    .fx-fbox.ref { opacity:.85; }
    .fx-fbox-tit { font-weight:800; text-transform:uppercase; font-size:.74rem; text-align:center; }
    .fx-fbox-area { height:78px; display:flex; align-items:flex-end; justify-content:center; }
    .fx-fbox-area img { max-width:100%; max-height:74px; }
    .fx-fbox-lin { border-top:1.5px solid #0f172a; text-align:center; font-size:.7rem; color:#475569; margin-bottom:6px; }
    .fx-fbox-dato { margin-top:3px; } .fx-fbox-dato b { font-weight:600; display:inline-block; min-width:60%; border-bottom:1px dotted #94a3b8; }
    .fx-obs { border:1px solid #cbd5e1; margin-top:18px; }
    .fx-obs div:first-child { text-align:center; font-weight:800; padding:6px; border-bottom:1px solid #cbd5e1; text-transform:uppercase; font-size:.82rem; }
    .fx-obs div:last-child { padding:10px; min-height:60px; font-size:.85rem; white-space:pre-wrap; }
    .fx-pie { margin-top:14px; font-size:.72rem; color:#64748b; display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap; }
    .fx-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 14px; border-radius:8px; font-size:13px; font-weight:600; border:1.5px solid #1d4ed8; color:#1d4ed8; background:#fff; text-decoration:none; cursor:pointer; }
    .fx-btn:hover { background:#1d4ed8; color:#fff; text-decoration:none; }
    .fx-btn.prim, .fx-btn.on { background:#1d4ed8; color:#fff; } .fx-btn.prim:hover { opacity:.9; }
    .fx-th-pend { font-size:.64rem; font-weight:700; color:#b45309; text-transform:none; margin-top:2px; }
    @media (max-width:768px) { .fx-datos, .fx-caja, .fx-resumen { grid-template-columns:1fr; } }
    @media print {
      .left-side-bar, .header, .footer-wrap, .fx-acciones, .mobile-menu-overlay, .fx-noprint { display:none !important; }
      .main-container { padding:0 !important; margin:0 !important; }
      .fx-doc { box-shadow:none; padding:0; }
      a[href]:after { content:none !important; }
      .fx-tabla th, .fx-sec { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    }
  </style>
</head>
<body>
<?php include("template/nav_side.php"); ?>
<div class="main-container">
  <div class="pd-ltr-20 xs-pd-20-10">
    <div class="min-height-200px">
      <div class="fx-acciones" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;gap:10px;flex-wrap:wrap;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <?php if (!$sin_bodega): /* Formato automático (2026-11-19): sin actas de entrega ni de recepción */ ?>
          <a href="ver_formato_venta_directa.php?id=<?= (int)$f['id'] ?>&acta=entrega" class="fx-btn <?= $acta === 'entrega' ? 'on' : '' ?>"><i class="bi bi-box-seam"></i> Acta de entrega</a>
          <?php if ($f['legalizacion'] || $recibido): ?><a href="ver_formato_venta_directa.php?id=<?= (int)$f['id'] ?>&acta=recepcion" class="fx-btn <?= $acta === 'recepcion' ? 'on' : '' ?>"><i class="bi bi-box-arrow-in-down"></i> Acta de recepción</a><?php endif; ?>
          <a href="ver_formato_venta_directa.php?id=<?= (int)$f['id'] ?>" class="fx-btn <?= $acta === 'completo' ? 'on' : '' ?>"><i class="bi bi-file-earmark-text"></i> Formato completo</a>
          <?php endif; ?>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
          <a href="php/formato_vd_excel.php?id=<?= (int)$f['id'] ?>" class="fx-btn"><i class="bi bi-file-earmark-excel"></i> Descargar Excel</a>
          <button type="button" class="fx-btn" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
          <?php if ($en_vivo && !$f['reservado']): ?><a href="formato_venta_directa.php?id=<?= (int)$f['id'] ?>" class="fx-btn prim" title="Cierre del formato"><i class="bi bi-pencil-square"></i> Diligenciar</a><?php endif; ?>
          <?php /* Formato cerrado (2026-11-30, la usuaria): pedido de faltantes y Excel adjuntos después del cierre. */ if ($f['activo'] && !$f['reservado'] && $f['etapa'] >= FVD_ETAPA_CERRADO): ?><a href="formato_venta_directa.php?id=<?= (int)$f['id'] ?>&vista=novedades#fv-novedades" class="fx-btn prim" title="Pedido de faltantes y Excel adjuntos"><i class="bi bi-exclamation-diamond"></i> Novedades</a><?php endif; ?>
        </div>
      </div>

      <?php if ($anulado) echo html_motivo_anulacion(obtener_historial_estado($bdd, FVD_MODULO_HISTORIAL, $f['id'], ESTADO_ANULADO), 'Formato anulado'); ?>

      <div class="fx-doc">
        <p class="fx-tit"><?= $titulo_acta ? $h(mb_strtoupper($titulo_acta)) . '<small>' . $h(fvd_numero($f['consecutivo'])) . '</small>' : $h(mb_strtoupper(fvd_numero($f['consecutivo']))) ?>
          <?= $anulado ? '<span class="fx-anulado">Anulado</span>' : ($f['etapa'] >= FVD_ETAPA_CERRADO ? '<span class="fx-leg fx-noprint">Operación cerrada</span>' : '<span class="fx-pend fx-noprint">' . $h($momento) . '</span>') ?></p>
        <div class="fx-col"><?= $h(mb_strtoupper($f['colegio'])) ?><?= $f['numero_adopcion'] ? ' (' . $h($f['numero_adopcion']) . ')' : '' ?></div>
        <div class="fx-datos">
          <div><b><?= count(fvd_fechas_venta($f)) > 1 ? 'Fechas venta' : 'Fecha venta' ?>:</b> <?= $h(fvd_fechas_texto($f)) ?></div>
          <div><b>Hora de venta:</b> <?= $h($horas) ?></div>
          <div><b>Responsable venta:</b> <?= $h($f['responsable']) ?></div>
          <div><b>Tel del responsable:</b> <?= $h($f['tel_responsable']) ?></div>
          <div><b>Responsable colegio:</b> <?= $h($f['contacto_colegio']) ?></div>
          <div><b>Tel contacto:</b> <?= $h($f['tel_contacto']) ?></div>
          <div><b>Dirección:</b> <?= $h($f['direccion']) ?></div>
          <div><b>Auxiliares:</b> <?= $h(fvd_auxiliares_texto($f)) ?><?= $f['auxiliares_total'] ? ' · Total ' . $pesos($f['auxiliares_total']) : '' ?></div>
          <div><b>Pedidos:</b>
            <?php if ($f['reservado']): ?>Aún sin pedidos<?php endif; ?>
            <?php foreach (array_values(array_filter(explode(',', (string)$f['ids_pedidos']))) as $i => $c): $idp = (int)substr($c, 1); ?><?= $i ? ', ' : '' ?><a href="pedido_colegio.php?id_pedido=<?= $idp ?>" target="_blank">#<?= $idp ?></a><?php endforeach; ?>
            · Período <?= $h($f['periodo']) ?>
            <?php /* Pedidos de faltantes anclados al formato (2026-11-30) */ $nv_ped = fvdn_pedidos($bdd, $f['id']); if ($nv_ped): ?> · Faltantes:
              <?php foreach ($nv_ped as $i => $p): ?><?= $i ? ', ' : '' ?><a href="pedido_colegio.php?id_pedido=<?= (int)$p['id'] ?>" target="_blank">#<?= (int)$p['id'] ?></a> (<?= $h($p['estado_texto']) ?>)<?php endforeach; endif; ?></div>
          <?php $nv_adj = fvdn_adjuntos($bdd, $f['id']); if ($nv_adj): ?><div class="fx-noprint"><b>Adjuntos:</b>
            <?php foreach ($nv_adj as $i => $a): ?><?= $i ? ', ' : '' ?><a href="php/formato_vd_adjunto.php?id=<?= (int)$f['id'] ?>&adj=<?= (int)$a['id'] ?>"><?= $h($a['nombre']) ?></a><?php endforeach; ?></div><?php endif; ?>
          <div><b>Solicitó:</b> <?= $h($f['usuario'] ?: '—') ?> · <?= $h(date('d/m/Y g:i A', strtotime($f['created_at']))) ?></div>
        </div>

<?php if ($acta === 'entrega'): ?>
        <p class="fx-sec">1. Solicitud y entrega de inventario</p>
        <div class="table-responsive">
          <table class="fx-tabla">
            <thead><tr><th style="text-align:left;">Paquete / título</th><th>Solicitud</th><?php if (!$entregado): ?><th>Despachado (propuesto)</th><?php endif; ?><th>Inventario entregado</th></tr></thead>
            <tbody>
              <?php foreach ($f['items'] as $it): if (fvd_item_de_devolucion($it)) continue; /* no se entregan: salen en la devolución */ ?>
              <tr>
                <td><?= $h($it['descripcion']) ?><?php if ((string)$it['detalle'] !== ''): ?><div class="fx-det"><?= $h($it['detalle']) ?></div><?php endif; ?></td>
                <td class="c"><?= (int)$it['solicitud'] ?></td>
                <?php if (!$entregado): ?><td class="c"><?= (int)$it['inv_propuesto'] ?></td><td class="fx-blanco"></td>
                <?php else: ?><td class="c"><strong><?= (int)$it['inv_inicial'] ?></strong></td><?php endif; ?>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td class="c">TOTALES</td><td class="c"><?= $t['sol'] ?></td><?php if (!$entregado): ?><td class="c"><?= $t['prop'] ?></td><td></td><?php else: ?><td class="c"><?= $t['ini'] ?></td><?php endif; ?></tr></tfoot>
          </table>
        </div>
        <div class="fx-resumen">
          <div><b>Total de cajas:</b> <?= $entregado ? (int)$f['total_cajas'] : '________' ?></div>
          <div><b>Aux. bodega que entrega:</b> <?= $h($f['aux_entrega']) ?></div>
          <div><b>Entrega confirmada:</b> <?= $h($fecha_etapa(FVD_ETAPA_ENTREGADO)) ?></div>
        </div>
        <div class="fx-fboxes">
          <?php $caja_firma('entrega_aux', $f['aux_entrega'], isset($f['firmas']['entrega_aux']) ? date('d/m/Y g:i A', strtotime($f['firmas']['entrega_aux']['created_at'])) : ''); ?>
          <?php $caja_firma('entrega_resp', $f['responsable'], isset($f['firmas']['entrega_resp']) ? date('d/m/Y g:i A', strtotime($f['firmas']['entrega_resp']['created_at'])) : ''); ?>
        </div>
        <div class="fx-det" style="margin-top:8px;">El responsable de la venta recibe el inventario relacionado para la venta en el colegio y responde por él hasta su devolución a bodega.</div>
        <div class="fx-obs"><div>Observaciones</div><div><?= $h($f['observaciones']) ?></div></div>

<?php elseif ($acta === 'recepcion'): ?>
        <p class="fx-sec">1. Entrega de inventario (confirmada <?= $h($fecha_etapa(FVD_ETAPA_ENTREGADO)) ?>)</p>
        <div class="fx-resumen" style="border-top:1px solid #cbd5e1;">
          <div><b>Aux. bodega que entregó:</b> <?= $h($f['aux_entrega']) ?></div>
          <div><b>Responsable de la venta:</b> <?= $h($f['responsable']) ?></div>
          <div><b>Total de cajas:</b> <?= (int)$f['total_cajas'] ?></div>
        </div>
        <p class="fx-sec">2. Devolución documentada en InkPulse <?php foreach ($f['legalizacion']['todas'] ?? [] as $dv_x): $sal = dvd_saldo_de_devolucion($bdd, (int)$dv_x['id']); ?> · Devolución #<?= (int)$dv_x['id'] ?> del <?= $h(date('d/m/Y g:i A', strtotime($dv_x['fecha']))) ?><?= $sal ? ' · Saldo ' . $h($sal['numero']) : '' ?><?php endforeach; ?><?= $f['legalizacion'] ? '' : ' · Devolución #0' ?></p>
        <div class="table-responsive">
          <table class="fx-tabla">
            <thead><tr><th style="text-align:left;">Paquete / título</th><th>Solicitud</th><th>Inventario entregado</th><th>Unidades devueltas (documento)</th><th>Unidades vendidas</th><th>Cantidad recibida en bodega</th><th>Diferencia</th></tr></thead>
            <tbody>
              <?php foreach ($f['items'] as $it): $dif = (int)$it['recibidas'] - (int)$it['devueltas']; ?>
              <tr>
                <td><?= $h($it['descripcion']) ?><?php if ($it['tipo'] === 'paquete'): ?><div class="fx-det">Cada paquete: <?= $h($it['detalle']) ?></div><?php if ((int)($it['abiertos'] ?? 0) > 0): ?><div class="fx-det"><?= (int)$it['abiertos'] ?> abierto(s): sus libros se venden por separado</div><?php endif; ?><?php elseif ($it['tipo'] === FVD_TIPO_SUELTO_PAQ): ?><div class="fx-det"><?= $h($it['detalle']) ?> (se resta de la venta)</div><?php elseif ($it['tipo'] === FVD_TIPO_ABIERTO): ?><div class="fx-det"><?= $h($it['detalle']) ?> (se vende por libro)</div><?php endif; ?></td>
                <td class="c"><?= (int)$it['solicitud'] ?></td>
                <td class="c"><?= (int)$it['inv_inicial'] ?></td>
                <td class="c"><strong><?= (int)$it['devueltas'] ?></strong></td>
                <td class="c"><?= fvd_vendidas_item($it) ?></td>
                <?php if ($recibido): ?><td class="c"><strong><?= (int)$it['recibidas'] ?></strong></td><td class="c"<?= $dif ? ' style="color:#dc2626;font-weight:700;"' : '' ?>><?= $dif > 0 ? '+' . $dif : $dif ?></td>
                <?php else: ?><td class="fx-blanco"></td><td class="fx-blanco"></td><?php endif; ?>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td class="c">TOTALES</td><td class="c"><?= $t['sol'] ?></td><td class="c"><?= $t['ini'] ?></td><td class="c"><?= $t['dev'] ?></td><td class="c"><?= $t['vend_dev'] ?></td>
              <?php if ($recibido): ?><td class="c"><?= $t['rec'] ?></td><td class="c"><?= $t['rec'] - $t['dev'] ?></td><?php else: ?><td></td><td></td><?php endif; ?></tr></tfoot>
          </table>
        </div>
        <?php $det_doc = fvd_detalle_documento($bdd, $f); ?>
        <p class="fx-sec">Detalle por libro del documento (cada paquete = una unidad de cada uno de sus títulos)</p>
        <table class="fx-tabla">
          <thead><tr><th style="text-align:left;">Libro</th><th>ISBN</th><th style="text-align:left;">Sale de</th><th>Libros en el documento</th><th>En el saldo (vendido)</th></tr></thead>
          <tbody>
            <?php foreach ($det_doc as $r): ?>
            <tr><td><?= $h($r['libro'] ?? ('Libro #' . $r['id_libro'])) ?></td><td class="c"><?= $h($r['isbn'] ?? '') ?></td><td class="fx-det"><?= $h(implode(' + ', $r['origen']) ?: '—') ?></td>
              <td class="c"><strong><?= $r['en_documento'] ?></strong></td><td class="c"><?= $r['en_saldo'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr><td class="c" colspan="3">TOTALES</td><td class="c"><?= array_sum(array_column($det_doc, 'en_documento')) ?></td><td class="c"><?= array_sum(array_column($det_doc, 'en_saldo')) ?></td></tr></tfoot>
        </table>
        <p class="fx-sec">3. Recepción en bodega</p>
        <div class="fx-fboxes" style="margin-top:10px;">
          <?php $caja_firma('recibe_aux', $f['aux_recibe'], $f['recibido_at'] ? date('d/m/Y g:i A', strtotime($f['recibido_at'])) : ''); ?>
          <div class="fx-fbox ref"><div class="fx-fbox-tit">Firmas de la entrega (referencia)</div>
            <?php foreach (['entrega_aux' => $f['aux_entrega'], 'entrega_resp' => $f['responsable']] as $tp => $nom): $fi = $f['firmas'][$tp] ?? null; ?>
              <div style="display:flex;align-items:center;gap:8px;margin-top:6px;"><?php if ($fi && !$fi['es_pdf']): ?><img src="<?= $h($fi['url']) ?>" alt="Firma" style="max-width:110px;max-height:40px;"><?php endif; ?>
                <div class="fx-det"><b><?= $h(FVD_FIRMAS[$tp]) ?>:</b> <?= $h($nom) ?><?= $fi ? ' · ' . ($fi['origen'] === 'archivo' ? 'firma en papel subida' : 'firmó en pantalla') : '' ?></div></div>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="fx-obs"><div>Observaciones de la recepción (justifica cualquier diferencia)</div><div><?= $h($f['obs_recepcion']) ?></div></div>

<?php else: ?>
<?php if ($cl): /* Juego de inventario a precio de venta a padre (2026-11-30, la usuaria): igual que el cierre de
   formato_venta_directa.php; cada columna lleva sus documentos (pedidos, remisiones de WO hoy y devoluciones). */
  $cp = fvdl_todo_suelto($bdd, $f, $cl_filas);
  $dc = fvd_documentos_columnas($bdd, $f);
  $varios_ped = count($dc['pedidos']) > 1;
  $cp_tot = ['sol' => 0, 'rem' => 0, 'dev' => 0, 'vend' => 0];
  foreach ($cp['filas'] as $r) { $cp_tot['sol'] += (int)$r['solicitado']; $cp_tot['rem'] += (int)$r['remisionado']; $cp_tot['dev'] += (int)$r['devuelto']; $cp_tot['vend'] += (int)$r['vendido']; } ?>
        <p class="fx-sec">Juego de inventario</p>
        <div class="table-responsive">
          <table class="fx-tabla">
            <thead><tr><th style="text-align:left;">Libro</th>
              <th>Solicitado<?php foreach ($dc['pedidos'] as $idp): ?><div class="fx-th-ref"><a href="pedido_colegio.php?id_pedido=<?= (int)$idp ?>" target="_blank">Pedido #<?= (int)$idp ?></a></div><?php endforeach; ?></th>
              <th>Remisionado<?php if ($dc['error_wo']): ?><div class="fx-th-ref">No se pudo consultar World Office</div>
                <?php else: foreach ($dc['remisiones'] as $rm): if ($rm['documentos']): foreach ($rm['documentos'] as $doc): ?><div class="fx-th-ref"><?= $h($doc) ?><?= $varios_ped ? ' (#' . (int)$rm['pedido'] . ')' : '' ?></div><?php endforeach; else: ?><div class="fx-th-ref"><?= $varios_ped ? '#' . (int)$rm['pedido'] . ': ' : '' ?>Sin remisión en WO</div><?php endif; endforeach; endif; ?></th>
              <th>Devuelto<?php foreach ($dc['devoluciones'] as $i_dv => $idd): ?><div class="fx-th-ref"><?= count($dc['devoluciones']) > 1 ? ($i_dv + 1) . 'ª: ' : '' ?><a href="devolucion_colegio.php?id_pedido=<?= (int)$idd ?>" target="_blank">Devolución #<?= (int)$idd ?></a></div><?php endforeach; ?><?= $dc['devoluciones'] ? '' : '<div class="fx-th-ref">Sin devolución</div>' ?></th>
              <th>Vendido<div class="fx-th-ref"><?= $h(fvd_numero($f['consecutivo'])) ?></div></th><th>Precio venta padre</th><th>Total</th></tr></thead>
            <?php foreach ($cp['grados'] as $g): ?>
            <tbody>
              <tr class="fx-grado<?= $g['faltante'] ? ' fx-grado-falta' : '' ?>"><td colspan="7"><?= $h(mb_strtoupper($g['grado'])) ?><?= $g['faltante'] ? ' · REMISIONADO MENOR QUE LO SOLICITADO' : '' ?></td></tr>
              <?php foreach ($g['paquetes'] as $p): /* paquetes completos × precio del paquete (2026-12-04) */ ?>
              <tr style="background:#f5f3ff;"><td colspan="4"><b><?= $h($p['paquete']) ?></b><div class="fx-det">Lleva: <?= $h(implode(', ', array_column($p['libros'], 'nombre'))) ?></div></td>
                <td class="c"><b><?= (int)$p['kits'] ?></b><div class="fx-det">paquete<?= (int)$p['kits'] === 1 ? '' : 's' ?></div></td>
                <td class="r"><?= (float)$p['precio_adopcion'] > 0 ? $pesos($p['precio_adopcion']) : 'Sin precio' ?><div class="fx-det">Precio del paquete</div></td><td class="r"><b><?= $pesos($p['total']) ?></b></td></tr>
              <?php endforeach; ?>
              <?php foreach ($g['filas'] as $r): ?>
              <tr><td><?= $h($r['libro']) ?><?= $r['curso'] ? ' <span class="fx-det">(solo ' . $h($r['grado']) . ')</span>' : '' ?><?= $r['plan_lector'] ? ' <span class="fx-det">(Plan lector)</span>' : '' ?></td>
                <td class="c"><?= (int)$r['solicitado'] ?></td><td class="c"<?= $r['faltante'] ? ' style="background:#fde047;font-weight:800;"' : '' ?>><?= (int)$r['remisionado'] ?></td><td class="c"><?= (int)$r['devuelto'] ?></td><td class="c"><b><?= (int)$r['vendido'] ?></b><?php if ((int)$r['en_kit'] > 0): ?><div class="fx-det"><?= (int)$r['en_kit'] ?> en paquete · <?= (int)$r['suelto_ef'] ?> suelto<?= (int)$r['suelto_ef'] === 1 ? '' : 's' ?></div><?php endif; ?></td>
                <td class="r"><?= (float)$r['precio_suelto'] > 0 ? $pesos($r['precio_suelto']) : ((int)$r['suelto_ef'] > 0 ? 'Sin precio' : '—') ?></td><td class="r"><?= $pesos($r['total_suelto']) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
            <?php endforeach; ?>
            <tfoot><tr><td class="c">TOTAL</td><td class="c"><?= $cp_tot['sol'] ?></td><td class="c"><?= $cp_tot['rem'] ?></td><td class="c"><?= $cp_tot['dev'] ?></td><td class="c"><?= $cp_tot['vend'] ?></td><td></td><td class="r"><?= $pesos($cp['gran_total']) ?></td></tr></tfoot>
          </table>
        </div>
        <?php if ($cp['sin_precio']): ?><div class="fx-det" style="margin-top:6px;color:#dc2626;">Falta el precio de venta a padre de: <?= $h(implode(', ', $cp['sin_precio'])) ?>.</div><?php endif; ?>
        <?php if ($f['etapa'] >= FVD_ETAPA_CERRADO && round((float)$f['total_venta']) != round((float)$cp['gran_total'])): ?><div class="fx-det fx-noprint" style="margin-top:6px;">Este formato se cerró con otro cálculo por un total de <?= $pesos($f['total_venta']) ?>; la tabla muestra lo vendido a precio de venta a padre de hoy.</div><?php endif; ?>
<?php else: ?>
        <div class="table-responsive">
          <table class="fx-tabla">
            <?php $n_cols = 8 + ($recibido && !$sin_bodega ? 1 : 0); ?>
            <thead><tr><th style="text-align:left;">Título</th><?php $enc_sol = fvd_encabezado_solicitud($f); $enc_rem = fvd_encabezado_remisiones($f); /* pedidos y remisiones solo en el encabezado (2026-11-23) */ ?>
              <th>Solicitud<?php if ($enc_sol !== ''): ?><div class="fx-th-ref"><?= $h($enc_sol) ?></div><?php endif; ?></th>
              <th>Inventario entregado<?php if ($enc_rem !== ''): ?><div class="fx-th-ref"><?= $h($enc_rem) ?></div><?php endif; ?><?= $pend($entregado) ?></th><th>Unidades devueltas<?php /* devoluciones registradas del formato (2026-11-24), como las remisiones en el entregado */ foreach ($f['legalizacion']['todas'] ?? [] as $i_dv => $dv_h): ?><div class="fx-th-ref"><?= $n_devs > 1 ? ($i_dv + 1) . 'ª: ' : '' ?><a href="devolucion_colegio.php?id_pedido=<?= (int)$dv_h['id'] ?>" target="_blank">Devolución #<?= (int)$dv_h['id'] ?></a></div><?php endforeach; ?><?= $pend($con_devolucion) ?></th><th>Recibido final<?= $pend($con_devolucion) ?></th><th>Unidades vendidas<?= $pend($con_devolucion) ?></th><th>Precio venta<?= $pend($con_devolucion) ?></th><th>Total venta<?= $pend($con_devolucion) ?></th><?php if ($recibido && !$sin_bodega): ?><th>Recibidas bodega</th><?php endif; ?></tr></thead>
            <tbody>
              <?php if ($f['reservado']): /* consecutivo reservado el día de la venta, sin pedidos (2026-11-24) */ ?>
              <tr><td colspan="<?= $n_cols ?>" class="c" style="padding:18px;color:#475569;">Consecutivo reservado para la venta del <?= $h(fvd_fechas_texto($f)) ?>. Los pedidos y sus títulos aparecen al registrar la devolución eligiendo esta venta (Devoluciones → Devolución de venta directa).</td></tr>
              <?php endif; ?>
              <?php foreach (fvd_filas_por_curso($bdd, $f) as $fila): if (isset($fila['curso'])): /* libros sueltos y plan lector por curso de la adopción (2026-11-23) */ ?>
              <tr class="fx-curso<?= strpos($fila['curso'], 'Plan lector') === 0 ? ' fx-plan' : '' ?>"><td colspan="<?= $n_cols ?>"><?= $h($fila['curso']) ?></td></tr>
              <?php continue; endif; $it = $fila['item']; $cv = $conc_por_id[(int)$it['id']] ?? null; ?>
              <tr>
                <td><?= $h($it['descripcion']) ?><?php if ($it['detalle'] !== '' && $it['detalle'] !== null): ?><div class="fx-det"><?= $h($it['detalle']) ?></div><?php endif; ?></td>
                <td class="c"><?= (int)$it['solicitud'] ?></td>
                <td class="c"><?= $entregado ? (int)$it['inv_inicial'] : '' ?></td>
                <?php /* En vivo (2026-11-24): devueltas, vendidas y total de fvd_conciliar (con 2 precios: vend1 + n2). */
                      $vc = $con_devolucion && $cv; $n2_p = $vc ? (int)$cv['n2'] : 0; ?>
                <?php $dev2_f = min((int)$it['devueltas'], (int)($it['devueltas_2'] ?? 0)); ?>
                <td class="c"><?= $con_devolucion ? (int)$it['devueltas'] : '' ?><?php if ($con_devolucion && $n_devs > 1 && (int)$it['devueltas'] > 0): /* cuánto volvió en cada devolución */ ?><div class="fx-det">1ª: <?= (int)$it['devueltas'] - $dev2_f ?> · 2ª: <?= $dev2_f ?></div><?php endif; ?></td>
                <td class="c"><?= $vc ? (int)$cv['fin'] : '' ?></td>
                <td class="c"><?= $vc ? (int)$cv['vend'] : '' ?><?php if ($n2_p): ?><div class="fx-det"><?= (int)$cv['vend1'] ?> + <?= $n2_p ?></div><?php endif; ?></td>
                <td class="r"><?= $vc ? ($cv['precio_v'] ? $pesos($cv['precio_v']) : ($cv['sin_precio'] ? 'Sin precio' : '')) : '' ?><?php if ($n2_p): ?><div class="fx-det">Precio 2: <?= $pesos($cv['precio2_v']) ?></div><?php endif; ?></td>
                <td class="r"><?= $vc && $cv['total_v'] !== null ? $pesos($cv['total_v']) : '' ?></td>
                <?php if ($recibido && !$sin_bodega): ?><td class="c"<?= (int)$it['recibidas'] !== (int)$it['devueltas'] ? ' style="color:#dc2626;font-weight:700;"' : '' ?>><?= (int)$it['recibidas'] ?></td><?php endif; ?>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td class="c">TOTALES</td><td class="c"><?= $t['sol'] ?></td><td class="c"><?= $entregado ? $t['ini'] : '' ?></td><td class="c"><?= $con_devolucion ? $t['dev'] : '' ?></td>
              <td class="c"><?= $con_devolucion ? (int)$tot_v['inv_final'] : '' ?></td><td class="c"><?= $con_devolucion ? (int)$tot_v['vendidas'] : '' ?></td><td></td><td class="r"><?= $con_devolucion && !$tot_v['sin_precio'] ? $pesos($tot_v['total_venta']) : '' ?></td><?php if ($recibido && !$sin_bodega): ?><td class="c"><?= $t['rec'] ?></td><?php endif; ?></tr></tfoot>
          </table>
        </div>
<?php endif; /* fin tabla por grado / tabla anterior */ ?>

        <?php /* Cierre de dinero por fecha de venta (2026-12-04, la usuaria): con el formato cerrado se ve la base de caja y el
             recaudo de cada fecha (fvd_dinero_por_fecha), los totales y el cuadre contra el total de venta. */
        if ($f['etapa'] >= FVD_ETAPA_CERRADO): $dinero = fvd_dinero_por_fecha($bdd, $f);
          $td = array_fill_keys(['base_entregada', 'gastos', 'base_devuelta', 'efectivo', 'breb', 'datafono', 'suma'], 0.0);
          foreach ($dinero as $dn) foreach ($td as $k => $_) $td[$k] += $dn[$k];
          $dif_d = $td['suma'] - (float)$f['total_venta']; ?>
        <p class="fx-sec">Cierre de dinero por fecha de venta</p>
        <div class="table-responsive">
          <table class="fx-tabla">
            <thead><tr><th>Fecha de venta</th><th>Base entregada</th><th>Gastos</th><th>Base devuelta</th><th>Efectivo</th><th>QR (Bre-B)</th><th>Datáfono</th><th>Recaudo del día</th></tr></thead>
            <tbody>
              <?php foreach ($dinero as $fecha_d => $dn): ?>
              <tr><td class="c"><?= $h(date('d/m/Y', strtotime($fecha_d))) ?></td><td class="r"><?= $pesos($dn['base_entregada']) ?></td><td class="r"><?= $pesos($dn['gastos']) ?></td><td class="r"><?= $pesos($dn['base_devuelta']) ?></td>
                <td class="r"><?= $pesos($dn['efectivo']) ?></td><td class="r"><?= $pesos($dn['breb']) ?></td><td class="r"><?= $pesos($dn['datafono']) ?></td><td class="r"><b><?= $pesos($dn['suma']) ?></b></td></tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr><td class="c">TOTAL</td><td class="r"><?= $pesos($td['base_entregada']) ?></td><td class="r"><?= $pesos($td['gastos']) ?></td><td class="r"><?= $pesos($td['base_devuelta']) ?></td><td class="r"><?= $pesos($td['efectivo']) ?></td><td class="r"><?= $pesos($td['breb']) ?></td><td class="r"><?= $pesos($td['datafono']) ?></td><td class="r"><?= $pesos($td['suma']) ?></td></tr>
              <tr><td colspan="7" class="r">Total venta</td><td class="r"><?= $pesos($f['total_venta']) ?></td></tr>
              <tr><td colspan="7" class="r">Suma total recaudada</td><td class="r"><?= $pesos($td['suma']) ?></td></tr>
              <tr><td colspan="7" class="r">Diferencia (recaudo − total venta)</td><td class="r" style="color:<?= round($dif_d) == 0 ? '#15803d' : '#dc2626' ?>;"><?= $pesos($dif_d) ?></td></tr>
            </tfoot>
          </table>
        </div>
        <?php endif; ?>

        <?php /* Sin datos de la operación (2026-11-30, la usuaria): solo las firmas de bodega (formatos no automáticos). */ if (!$sin_bodega): ?>
        <div class="fx-caja">
          <table class="fx-firmas">
            <tr><td>Firma aux. bodega que entrega<?= $firma('entrega_aux') ?></td></tr>
            <tr><td>Firma responsable de la venta<?= $firma('entrega_resp') ?></td></tr>
            <tr><td>Firma aux. bodega que recibe<?= $firma('recibe_aux') ?></td></tr>
          </table>
        </div>
        <?php endif; ?>

        <div class="fx-obs"><div>Observaciones</div><div><?= $h($f['observaciones']) ?><?= $f['obs_recepcion'] && !$sin_bodega ? "\n\nRecepción en bodega: " . $h($f['obs_recepcion']) : '' ?><?= trim((string)$f['obs_cierre']) !== '' ? "\n\nCierre de dinero: " . $h($f['obs_cierre']) : '' ?></div></div>
        <?php /* Historial de etapas: ya no se muestra en el formato (2026-11-19, la usuaria). */ ?>
<?php endif; ?>
        <div class="fx-pie"><span><?= $h(fvd_numero($f['consecutivo'])) ?> · <?= $h($f['colegio']) ?></span><span>Impreso el <?= date('d/m/Y g:i A') ?> por <?= $h($impreso_por ?: '—') ?></span></div>
      </div>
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
// Hoja en vivo (2026-11-24): cada 15 s se consulta la huella del formato; si cambió (devolución nueva, precios, cierre...),
// se vuelve a pintar la hoja sin recargar la página. Con la pestaña oculta no consulta.
(function () {
  var huella = <?= json_encode($huella) ?>, url = 'ajax/formatos_vd_avance.php?id=<?= (int)$f['id'] ?>';
  function revisar() {
    if (document.hidden) return;
    $.getJSON(url, { _: Date.now() }).done(function (r) {
      if (!r || !r.ok || r.huella === huella) return;
      $.get(location.href, { _: Date.now() }).done(function (html) {
        var $nuevo = $('<div>').append($.parseHTML(html)).find('.fx-doc');
        if (!$nuevo.length) return;
        $('.fx-doc').replaceWith($nuevo);
        huella = r.huella;
      });
    });
  }
  setInterval(revisar, 15000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) revisar(); });
})();
</script>
</body>
</html>
