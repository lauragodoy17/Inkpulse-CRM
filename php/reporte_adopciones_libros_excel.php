<?php
// Libros consolidados de las adopciones en Excel: cada libro una sola vez, con ISBN y precio
// y los # de reporte de adopción donde está (includes/reporte_adopciones_datos.php). Sin errores en la salida: se meterían dentro del .xlsx.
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
use PhpOffice\PhpSpreadsheet\Cell\DataType;

require_once("../php/aut.php");
include("../conexion/bdd.php");
require_once("../includes/excel_formato.php");
require_once("../includes/reporte_adopciones_datos.php");

$idPeriodo = (int)($_POST['periodo'] ?? 0);
$estado = $_POST['estado'] ?? 'todas';
if (!isset(RA_ESTADOS[$estado])) $estado = 'todas';
// Administración y gerencia ven todos los colegios; los demás, solo los de su zona.
$verTodo = in_array((int)$_SESSION['tipo'], [1, 2, 7], true);
$libros = ra_libros_consolidados($bdd, $idPeriodo, $estado, $verTodo ? null : ($_SESSION['zona'] ?? ''));

$stmt = $bdd->prepare("SELECT periodo FROM periodos WHERE id = ?");
$stmt->execute([$idPeriodo]);
$periodo = (string)$stmt->fetchColumn();

$libro = new Spreadsheet();
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Libros consolidados');
$hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$hoja->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
$hoja->getPageSetup()->setFitToPage(true);
$hoja->getPageSetup()->setFitToWidth(1);
$hoja->getPageSetup()->setFitToHeight(0);

$rango = "Periodo: $periodo" . ($estado !== 'todas' ? ' - Adopciones ' . strtolower(RA_ESTADOS[$estado]) : '');
excel_encabezado($hoja, $bdd, 'Libros consolidados de las adopciones', $rango, 'B');

$hoja->fromArray(['ISBN', 'Libro', 'Editorial', 'Precio', 'Colegios', '# Reportes de adopción'], null, 'A6');
excel_estilo_encabezados($hoja, 'A6:F6');
$hoja->getStyle('A6:F6')->getFont()->setBold(true);

$fila = 7;
foreach ($libros as $l) {
    // ISBN como texto: si no, Excel lo muestra en notación científica.
    $hoja->setCellValueExplicit("A$fila", (string)$l['isbn'], DataType::TYPE_STRING);
    $hoja->setCellValue("B$fila", $l['libro']);
    $hoja->setCellValue("C$fila", (string)$l['editorial']);
    $hoja->setCellValue("D$fila", (float)$l['precio']);
    $hoja->setCellValue("E$fila", (int)$l['colegios']);
    $hoja->setCellValue("F$fila", (string)$l['reportes']);
    $fila++;
}
$ultima = max(6, $fila - 1);

$hoja->getStyle("D7:D$ultima")->getNumberFormat()->setFormatCode('_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)');
$hoja->getStyle("E7:E$ultima")->getNumberFormat()->setFormatCode('0');
$hoja->getStyle("A6:F$ultima")->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);
$hoja->getStyle("E7:E$ultima")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$hoja->setAutoFilter("A6:F$ultima");
foreach (range('A', 'E') as $col) $hoja->getColumnDimension($col)->setAutoSize(true);
// La lista de reportes puede ser larga: ancho fijo y texto ajustado en vez de una columna kilométrica.
$hoja->getColumnDimension('F')->setWidth(60);
$hoja->getStyle("F7:F$ultima")->getAlignment()->setWrapText(true);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Libros_consolidados_adopciones_' . preg_replace('/[^A-Za-z0-9_-]/', '', $periodo) . '.xlsx"');
header('Cache-Control: max-age=0');
header('Expires: 0');
header('Pragma: public');
(new Xlsx($libro))->save('php://output');
