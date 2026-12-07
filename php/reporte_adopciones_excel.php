<?php
// Reporte de adopciones en Excel: # de reporte, asesor, colegio, valor neto, descuento promedio y estado
// (includes/reporte_adopciones_datos.php). Sin errores en la salida: se meterían dentro del .xlsx.
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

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
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

require_once("../php/aut.php");
include("../conexion/bdd.php");
require_once("../includes/excel_formato.php");
require_once("../includes/reporte_adopciones_datos.php");

$idPeriodo = (int)($_POST['periodo'] ?? 0);
$estado = $_POST['estado'] ?? 'todas';
if (!isset(RA_ESTADOS[$estado])) $estado = 'todas';
// Administración y gerencia ven todos los colegios; los demás, solo los de su zona.
$verTodo = in_array((int)$_SESSION['tipo'], [1, 2, 7], true);
$filas = ra_filas($bdd, $idPeriodo, $estado, $verTodo ? null : ($_SESSION['zona'] ?? ''));

$stmt = $bdd->prepare("SELECT periodo FROM periodos WHERE id = ?");
$stmt->execute([$idPeriodo]);
$periodo = (string)$stmt->fetchColumn();

$libro = new Spreadsheet();
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Adopciones');
$hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$hoja->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
$hoja->getPageSetup()->setFitToPage(true);
$hoja->getPageSetup()->setFitToWidth(1);
$hoja->getPageSetup()->setFitToHeight(0);

$rango = "Periodo: $periodo" . ($estado !== 'todas' ? ' - ' . RA_ESTADOS[$estado] : '');
excel_encabezado($hoja, $bdd, 'Reporte de adopciones', $rango, 'C');

$enc = ['# Reporte adopción', 'Asesor', 'Colegio', 'Valor adopción neto', 'Descuento promedio %', 'Estado'];
$hoja->fromArray($enc, null, 'A6');
excel_estilo_encabezados($hoja, 'A6:F6');
$hoja->getStyle('A6:F6')->getFont()->setBold(true);

$fila = 7;
$total = 0;
foreach ($filas as $f) {
    $hoja->setCellValue("A$fila", $f['reporte']);
    $hoja->setCellValue("B$fila", $f['asesor']);
    $hoja->setCellValue("C$fila", $f['colegio']);
    $hoja->setCellValue("D$fila", $f['valor_neto']);
    $hoja->setCellValue("E$fila", $f['descuento']);
    $hoja->setCellValue("F$fila", $f['cerrada'] ? 'Cerrada' : 'Abierta');
    $total += $f['valor_neto'];
    $fila++;
}
$hoja->setCellValue("C$fila", 'TOTAL');
$hoja->setCellValue("D$fila", $total);
$hoja->getStyle("A$fila:F$fila")->getFont()->setBold(true);

$hoja->getStyle("D7:D$fila")->getNumberFormat()->setFormatCode('_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)');
$hoja->getStyle("A6:F$fila")->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);
$hoja->getStyle("A7:A$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$hoja->getStyle("E7:F$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$hoja->setAutoFilter("A6:F" . ($fila - 1));
foreach (range('A', 'F') as $col) $hoja->getColumnDimension($col)->setAutoSize(true);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Reporte_adopciones_' . preg_replace('/[^A-Za-z0-9_-]/', '', $periodo) . '.xlsx"');
header('Cache-Control: max-age=0');
header('Expires: 0');
header('Pragma: public');
(new Xlsx($libro))->save('php://output');
