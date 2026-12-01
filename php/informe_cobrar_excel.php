<?php
/**
 * /php/informe_cobrar_excel.php
 * Descarga del informe de ventas por cobrar por cliente, ver includes/informe_cobrar_datos.php y
 * includes/informe_cobrar_excel.php.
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

require_once("../includes/informe_cobrar_datos.php");
require_once("../includes/informe_cobrar_excel.php");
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

$corte = informe_cobrar_fecha_valida($_GET['corte'] ?? '', date('Y-m-d'));
$desde = informe_cobrar_fecha_valida($_GET['desde'] ?? '', substr($corte, 0, 4) . '-01-01');
$hasta = informe_cobrar_fecha_valida($_GET['hasta'] ?? '', $corte);

$datos = obtener_informe_cobrar($corte, $desde, $hasta);
if (isset($datos['error'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo generar el informe. ' . $datos['error'];
    exit;
}

$libro = construir_excel_informe_cobrar($datos, $corte);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Informe_Ventas_por_Cobrar_por_Cliente_' . $corte . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
