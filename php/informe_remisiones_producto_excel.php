<?php
/**
 * /php/informe_remisiones_producto_excel.php
 * Descarga del informe de remisiones por cliente agrupado por producto, ver
 * includes/informe_remisiones_producto_datos.php e includes/informe_remisiones_producto_excel.php.
 */
require_once("aut.php");

$tipo_sesion = intval($_SESSION["tipo"] ?? 0);
if (!in_array($tipo_sesion, [1, 2], true)) {
    header("Location: index.php");
    exit;
}

set_time_limit(180);
ini_set('memory_limit', '512M');
// Libera el lock de sesión: la consulta a World Office no debe bloquear otras pestañas.
session_write_close();

require_once("../includes/informe_remisiones_producto_datos.php");
require_once("../includes/informe_remisiones_producto_excel.php");
include("../lib/autoload-phpspreadsheet.php");
require_once("../lib/ZipStream/src/Option/Archive.php");
require_once("../lib/MyCLabs/Enum/Enum.php");
require_once("../lib/ZipStream/src/Option/Method.php");
require_once("../lib/ZipStream/src/ZipStream.php");
require_once("../lib/ZipStream/src/Bigint.php");
require_once("../lib/ZipStream/src/Option/File.php");
require_once("../lib/ZipStream/src/File.php");
require_once("../lib/ZipStream/src/Option/Version.php");

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$hasta = informe_cobrar_fecha_valida($_GET['hasta'] ?? '', date('Y-m-d'));
$desde = informe_cobrar_fecha_valida($_GET['desde'] ?? '', substr($hasta, 0, 4) . '-01-01');
$cliente = trim((string)($_GET['cliente'] ?? ''));

$datos = obtener_informe_remisiones_producto($desde, $hasta, $cliente);
if (isset($datos['error'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo generar el informe. ' . $datos['error'];
    exit;
}

$libro = construir_excel_informe_remisiones_producto($datos, $desde, $hasta);
$sufijo = $cliente !== '' ? '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $cliente) : '';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Remisiones_por_Cliente_Libro_a_Libro' . $sufijo . '_' . $desde . '_' . $hasta . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
