<?php
/**
 * /php/vd_ventas_excel.php?desde=&hasta=&periodo=
 * Excel de las ventas directas por consecutivo (reporte_vd_ventas.php, 2026-11-30): una venta por fila en orden de
 * consecutivo con colegio, fecha, lo vendido y el pago (efectivo, QR / Bre-B, datáfono), y el total. El número de la venta
 * enlaza al formato en Inkpulse.
 */
require_once("aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/consolidado_vd_datos.php");
require_once("../includes/excel_formato.php");

dm_validar_acceso(false, "../");
fvd_asegurar_tablas($bdd);
ini_set('display_errors', 0); // un aviso en la salida corrompe el .xlsx
set_time_limit(180);
session_write_close();

$desde = cvd_fecha_valida($_GET['desde'] ?? '');
$hasta = cvd_fecha_valida($_GET['hasta'] ?? '');
$idPeriodo = (int)($_GET['periodo'] ?? 0);
$ventas = cvd_ventas_lista($bdd, $desde, $hasta, $idPeriodo);

include("../lib/autoload-phpspreadsheet.php");
require_once("../lib/ZipStream/src/Option/Archive.php");
require_once("../lib/MyCLabs/Enum/Enum.php");
require_once("../lib/ZipStream/src/Option/Method.php");
require_once("../lib/ZipStream/src/ZipStream.php");
require_once("../lib/ZipStream/src/Bigint.php");
require_once("../lib/ZipStream/src/Option/File.php");
require_once("../lib/ZipStream/src/File.php");
require_once("../lib/ZipStream/src/Option/Version.php");
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$PESOS = '"$"#,##0;[Red]-"$"#,##0';
$fmt = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
$rango = ($desde !== '' ? 'Desde ' . $fmt($desde) . ' ' : '') . ($hasta !== '' ? 'Hasta ' . $fmt($hasta) : '');
if ($idPeriodo > 0) foreach (cvd_periodos($bdd) as $p) if ((int)$p['id'] === $idPeriodo) $rango .= ' · Período ' . $p['periodo'];
// Enlace al formato: misma carpeta del CRM que este script.
$base = (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\')) : '') . '/';

$libro = new Spreadsheet();
$libro->getProperties()->setCreator("Inkpulse CRM")->setTitle("Ventas directas por consecutivo");
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Ventas directas');
excel_encabezado($hoja, $bdd, 'VENTAS DIRECTAS POR CONSECUTIVO', trim($rango) !== '' ? trim($rango) : 'Todas las ventas a la fecha', 'D');

$cols = ['No. venta', 'Colegio', 'DANE', 'Ciudad', 'Período', 'Fecha de venta', 'Responsable', 'Unidades', 'Total vendido',
         'Efectivo', 'QR (Bre-B)', 'Datáfono', 'Recaudado', 'Diferencia', 'Estado'];
$fe = EXCEL_FILA_ENCABEZADOS;
$hoja->fromArray($cols, null, "A$fe");
excel_estilo_encabezados($hoja, "A$fe:O$fe");
$hoja->getStyle("A$fe:O$fe")->getFont()->setBold(true);
$hoja->getStyle("A$fe:O$fe")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
$hoja->getRowDimension($fe)->setRowHeight(30);

$f = $fe + 1;
if (!$ventas) { $hoja->setCellValue("A$f", 'No hay ventas directas en el rango seleccionado.'); $hoja->mergeCells("A$f:O$f"); $f++; }
foreach ($ventas as $v) {
    $hoja->setCellValue("A$f", (int)$v['consecutivo']);
    if ($base !== '/') {
        $hoja->getCell("A$f")->getHyperlink()->setUrl($base . 'ver_formato_venta_directa.php?id=' . (int)$v['id'])->setTooltip('Abrir el formato de la venta');
        $hoja->getStyle("A$f")->getFont()->setUnderline(true)->getColor()->setRGB('1D4ED8');
    }
    $hoja->setCellValue("B$f", $v['colegio']);
    $hoja->setCellValueExplicit("C$f", (string)$v['dane'], DataType::TYPE_STRING);
    $hoja->setCellValue("D$f", (string)$v['ciudad']);
    $hoja->setCellValue("E$f", (string)$v['periodo']);
    $hoja->setCellValue("F$f", $fmt($v['fecha']));
    $hoja->setCellValue("G$f", $v['responsable']);
    $hoja->setCellValue("H$f", $v['unidades']);
    $hoja->setCellValue("I$f", $v['total_venta']);
    if ($v['cerrada']) {
        $hoja->fromArray([$v['efectivo'], $v['qr'], $v['datafono'], $v['recaudo'], $v['diferencia']], null, "J$f");
        $hoja->setCellValue("O$f", 'Cerrada');
    } else {
        foreach (['J', 'K', 'L', 'M', 'N'] as $c) $hoja->setCellValue("$c$f", 'Pendiente');
        $hoja->setCellValue("O$f", 'PRELIMINAR · ' . $v['estado_texto']);
        $hoja->getStyle("O$f")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
    }
    $f++;
}
if ($ventas) {
    $ult = $f - 1;
    $ini = $fe + 1;
    $hoja->setCellValue("A$f", 'TOTAL');
    foreach (['H', 'I', 'J', 'K', 'L', 'M', 'N'] as $c) $hoja->setCellValue("$c$f", "=SUM($c$ini:$c$ult)");
    $hoja->getStyle("A$f:O$f")->getFont()->setBold(true);
    $hoja->getStyle("A$f:O$f")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
    $hoja->getStyle("I$ini:N$f")->getNumberFormat()->setFormatCode($PESOS);
    $hoja->getStyle("J$ini:N$ult")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $hoja->getStyle("A$ini:A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $hoja->getStyle("A$fe:O$f")->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]]]);
    $hoja->setAutoFilter("A$fe:O$ult");
}
foreach (range('A', 'O') as $c) $hoja->getColumnDimension($c)->setAutoSize(true);
$hoja->getColumnDimension('B')->setAutoSize(false)->setWidth(38);
$hoja->freezePane('C' . ($fe + 1));

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="ventas_directas_por_consecutivo_' . ($hasta ?: date('Y-m-d')) . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
exit;
