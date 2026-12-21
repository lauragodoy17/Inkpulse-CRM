<?php
/** Excel de "Pedidos por colegio" (reporte_pedidos.php). Datos: includes/reporte_pedidos_colegio.php. */
require_once("../php/aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/reporte_pedidos_colegio.php");
include("../lib/autoload-phpspreadsheet.php");
require_once("../lib/ZipStream/src/Option/Archive.php");
require_once("../lib/MyCLabs/Enum/Enum.php");
require_once("../lib/ZipStream/src/Option/Method.php");
require_once("../lib/ZipStream/src/ZipStream.php");
require_once("../lib/ZipStream/src/Bigint.php");
require_once("../lib/ZipStream/src/Option/File.php");
require_once("../lib/ZipStream/src/File.php");
require_once("../lib/ZipStream/src/Option/Version.php");
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

if (!rpc_tiene_acceso()) { http_response_code(403); exit('No autorizado.'); }
$f = rpc_filtros($bdd, $_POST);
if ($f['error']) {
	header('Location: ../reporte_pedidos.php?ink_status=error&ink_msg=' . urlencode($f['error']));
	exit;
}
$pedidos = rpc_pedidos($bdd, $f['colegio']['id'], $f['desde'], $f['hasta']);

$libro = new Spreadsheet();
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Pedidos');
$hoja->setCellValueExplicit('A1', 'Pedidos de ' . trim($f['colegio']['colegio']), DataType::TYPE_STRING);
$hoja->setCellValue('A2', 'Rango: ' . $f['desde'] . ' a ' . $f['hasta'] . ' · Generado: ' . date('Y-m-d H:i'));
$hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);

$columnas = ['id' => '# Pedido', 'fecha' => 'Fecha', 'periodo' => 'Período', 'usuario' => 'Solicitado por', 'cliente' => 'Cliente',
	'unidades' => 'Unidades', 'op' => 'OP', 'documento' => 'Documento', 'estado' => 'Estado'];
$hoja->fromArray(array_values($columnas), null, 'A4');
$hoja->getStyle('A4:I4')->getFont()->setBold(true);
$hoja->getStyle('A4:I4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('00FF84');

$n = 5;
foreach ($pedidos as $p) {
	foreach (array_keys($columnas) as $i => $k) {
		$celda = chr(65 + $i) . $n;
		if ($k === 'id' || $k === 'unidades') $hoja->setCellValue($celda, $p[$k]);
		else $hoja->setCellValueExplicit($celda, (string)$p[$k], DataType::TYPE_STRING);
	}
	$n++;
}
$hoja->setCellValue('E' . $n, 'Total: ' . count($pedidos) . ' pedidos');
$hoja->setCellValue('F' . $n, array_sum(array_column($pedidos, 'unidades')));
$hoja->getStyle("E$n:F$n")->getFont()->setBold(true);
foreach (range('B', 'I') as $c) $hoja->getColumnDimension($c)->setAutoSize(true);
$hoja->getColumnDimension('A')->setWidth(12);
$hoja->freezePane('A5');

$nombre = trim(preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $f['colegio']['colegio'])), '_');
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="pedidos_' . $nombre . '_' . $f['desde'] . '_' . $f['hasta'] . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
