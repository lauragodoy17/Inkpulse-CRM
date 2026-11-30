<?php
/**
 * /php/formato_vd_adjunto.php?id=FORMATO&adj=N
 * Descarga un Excel adjunto al formato de venta directa (2026-11-30, includes/formatos_vd_novedades.php) con su nombre
 * original. Valida que el formato esté en el alcance del usuario.
 */
require_once("aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/formatos_vd_datos.php");

dm_validar_acceso(false, "../");
fvd_asegurar_tablas($bdd);

$f = fvd_obtener($bdd, (int)($_GET['id'] ?? 0));
$a = $f ? fvdn_adjunto($bdd, $f['id'], (int)($_GET['adj'] ?? 0)) : null;
$ruta = $a ? fvdn_dir_adjuntos() . basename($a['archivo']) : null;
if (!$a || !is_file($ruta)) {
    header('Location: ../formatos_venta_directa.php?ink_status=error&ink_msg=' . urlencode('El archivo no existe o no está en tu alcance.'));
    exit;
}
$tipos = ['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
          'xls' => 'application/vnd.ms-excel', 'csv' => 'text/csv'];
$ext = strtolower(pathinfo($a['archivo'], PATHINFO_EXTENSION));
$nombre = str_replace(['"', "\r", "\n"], '', $a['nombre']);
session_write_close();
header('Content-Type: ' . ($tipos[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . (iconv('UTF-8', 'ASCII//TRANSLIT', $nombre) ?: 'adjunto.' . $ext) . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
header('Content-Length: ' . filesize($ruta));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0');
readfile($ruta);
exit;
