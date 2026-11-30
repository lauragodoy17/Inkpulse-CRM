<?php
/**
 * /php/ordenes_compra_excel.php?q=&estado=
 * Excel de las órdenes de compra de World Office (ordenes_compra.php, 2026-11-30), con los mismos filtros de la pantalla:
 * búsqueda en número, proveedor y concepto (q) y estado de recepción del CRM (estado).
 *  - Hoja "Órdenes de compra": una orden por fila (datos de WO + estado de recepción) con el total.
 *  - Hoja "Productos": los renglones de cada orden (WO) con lo recibido en el CRM, lo pendiente y su estado.
 * Solo lectura: no cambia nada en World Office ni en el CRM.
 */
require_once("aut.php");

if (!in_array(intval($_SESSION["tipo"] ?? 0), [1, 2], true)) {
    header("Location: ../index.php");
    exit;
}
// Un notice en la salida corrompe el .xlsx.
ini_set('display_errors', 0);
set_time_limit(300);
session_write_close();

require_once("../conexion/bdd.php");
require_once("../includes/ordenes_compra_datos.php");
require_once("../includes/excel_formato.php");

$res = oc_listar_ordenes($bdd);
if (!$res['ok']) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo generar el Excel. ' . $res['error'];
    exit;
}

// ── Filtros (mismo criterio que la pantalla) ───────────────────────
$fQ = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$fEstado = (string)($_GET['estado'] ?? '');
if ($fEstado !== '' && !isset(OC_ESTADOS_ORDEN[$fEstado])) $fEstado = '';
$ordenes = array_values(array_filter($res['data'], function ($o) use ($fQ, $fEstado) {
    if ($fEstado !== '' && $o['estado_recepcion'] !== $fEstado) return false;
    if ($fQ === '') return true;
    foreach ([$o['numero_completo'] ?: $o['id'], $o['terceroExterno'] ?? '', $o['concepto'] ?? ''] as $v) {
        if (mb_strpos(mb_strtolower((string)$v), $fQ) !== false) return true;
    }
    return false;
}));
usort($ordenes, fn($a, $b) => [$b['fecha_iso'], (int)$b['numero']] <=> [$a['fecha_iso'], (int)$a['numero']]); // más recientes primero
$filtrosTxt = ['Estado: ' . ($fEstado === '' ? 'Todos' : OC_ESTADOS_ORDEN[$fEstado])];
if ($fQ !== '') $filtrosTxt[] = 'Búsqueda: ' . trim((string)$_GET['q']);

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
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$PESOS = '"$"#,##0';
$estiloEncabezado = [
    'font' => ['bold' => true],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00FF84']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
];
$coloresOrden = ['pendiente' => 'FEF3C7', 'parcial' => 'DBEAFE', 'completa' => 'DCFCE7', 'excedentes' => 'FEE2E2'];
$coloresProducto = ['pendiente' => 'FEF3C7', 'parcial' => 'DBEAFE', 'completado' => 'DCFCE7', 'excedente' => 'FEE2E2'];
$pintar = fn($hoja, $celda, $rgb) => $hoja->getStyle($celda)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);

$libro = new Spreadsheet();
$libro->getProperties()->setCreator("Inkpulse CRM")->setTitle("Órdenes de compra");

// ── Hoja 1: órdenes ────────────────────────────────────────────────
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Órdenes de compra');
excel_encabezado($hoja, $bdd, 'Órdenes de compra (World Office)');
$hoja->setCellValue('D4', implode('   ·   ', $filtrosTxt));
$columnas = ['N.º orden', 'Fecha', 'Empresa', 'Proveedor', 'Concepto', 'Responsable', 'Forma de pago', 'Valor total',
             'Estado de recepción', 'Anulada', 'Creada por', 'Fecha de creación'];
$filaEnc = EXCEL_FILA_ENCABEZADOS;
$hoja->fromArray($columnas, null, "A$filaEnc");
$hoja->getStyle("A$filaEnc:L$filaEnc")->applyFromArray($estiloEncabezado);
$hoja->getRowDimension($filaEnc)->setRowHeight(30);
$fila = $filaEnc + 1;
if (!$ordenes) {
    $hoja->setCellValue("A$fila", 'No hay órdenes de compra con los filtros seleccionados.');
    $hoja->mergeCells("A$fila:L$fila");
    $fila++;
}
foreach ($ordenes as $o) {
    $hoja->setCellValueExplicit("A$fila", (string)($o['numero_completo'] ?: $o['id']), DataType::TYPE_STRING);
    $hoja->setCellValue("B$fila", (string)($o['fecha'] ?? ''));
    $hoja->setCellValue("C$fila", (string)($o['empresa'] ?? ''));
    $hoja->setCellValue("D$fila", (string)($o['terceroExterno'] ?? ''));
    $hoja->setCellValue("E$fila", trim((string)($o['concepto'] ?? '')));
    $hoja->setCellValue("F$fila", (string)($o['responsable'] ?? ''));
    $hoja->setCellValue("G$fila", (string)($o['formaPago'] ?? ''));
    $hoja->setCellValue("H$fila", oc_num($o['valorTotal'] ?? 0));
    $hoja->setCellValue("I$fila", $o['estado_recepcion_label']);
    $hoja->setCellValue("J$fila", !empty($o['senAnulado']) ? 'Sí' : 'No');
    $hoja->setCellValue("K$fila", (string)($o['creadoPor'] ?? ''));
    $hoja->setCellValue("L$fila", (string)($o['fechaCreacion'] ?? ''));
    $pintar($hoja, "I$fila", $coloresOrden[$o['estado_recepcion']] ?? 'FFFFFF');
    if (!empty($o['senAnulado'])) $hoja->getStyle("A$fila:L$fila")->getFont()->getColor()->setRGB('B91C1C');
    $fila++;
}
if ($ordenes) {
    $ultima = $fila - 1;
    $hoja->setCellValue("G$fila", 'TOTAL');
    $hoja->setCellValue("H$fila", "=SUM(H" . ($filaEnc + 1) . ":H$ultima)");
    $hoja->getStyle("A$fila:L$fila")->getFont()->setBold(true);
    $pintar($hoja, "A$fila:L$fila", 'F1F5F9');
    $hoja->getStyle("H" . ($filaEnc + 1) . ":H$fila")->getNumberFormat()->setFormatCode($PESOS);
    $hoja->setAutoFilter("A$filaEnc:L$ultima");
}
foreach (range('A', 'L') as $c) $hoja->getColumnDimension($c)->setAutoSize(true);
$hoja->getColumnDimension('E')->setAutoSize(false)->setWidth(45);
$hoja->getStyle("E" . ($filaEnc + 1) . ":E$fila")->getAlignment()->setWrapText(true);
$hoja->freezePane('A' . ($filaEnc + 1));

// ── Hoja 2: productos de cada orden (renglones de WO + recibido en el CRM) ──
$prod = $libro->createSheet();
$prod->setTitle('Productos');
$colsProd = ['N.º orden', 'Fecha', 'Proveedor', 'Ítem', 'Código', 'Producto', 'Bodega', 'Unidad', 'Cantidad solicitada',
             'Valor unitario', 'Total', 'Cantidad recibida', 'Cantidad pendiente', 'Excedente', 'Estado'];
// El encabezado se escribe antes de los datos (insertar filas después pierde el tipo texto de códigos e ISBN).
excel_encabezado($prod, $bdd, 'Órdenes de compra · productos');
$prod->setCellValue('D4', implode('   ·   ', $filtrosTxt));
$fe = EXCEL_FILA_ENCABEZADOS;
$prod->fromArray($colsProd, null, "A$fe");
$prod->getStyle("A$fe:O$fe")->applyFromArray($estiloEncabezado);
$prod->getRowDimension($fe)->setRowHeight(30);
$ini = $fe + 1;
$f = $ini;
foreach ($ordenes as $o) {
    $num = (string)($o['numero_completo'] ?: $o['id']);
    $d = oc_datos_orden($bdd, (int)$o['id']);
    if (!$d['ok']) {
        $prod->setCellValueExplicit("A$f", $num, DataType::TYPE_STRING);
        $prod->setCellValue("B$f", (string)($o['fecha'] ?? ''));
        $prod->setCellValue("C$f", (string)($o['terceroExterno'] ?? ''));
        $prod->setCellValue("F$f", 'No se pudo consultar el detalle en World Office: ' . $d['error']);
        $prod->getStyle("F$f")->getFont()->getColor()->setRGB('B91C1C');
        $f++;
        continue;
    }
    foreach ($d['productos'] as $p) {
        $prod->setCellValueExplicit("A$f", $num, DataType::TYPE_STRING);
        $prod->setCellValue("B$f", (string)($o['fecha'] ?? ''));
        $prod->setCellValue("C$f", (string)($o['terceroExterno'] ?? ''));
        $prod->setCellValue("D$f", (int)$p['item']);
        // Como texto: si no, Excel muestra el ISBN en notación científica.
        $prod->setCellValueExplicit("E$f", (string)$p['codigo'], DataType::TYPE_STRING);
        $prod->setCellValue("F$f", $p['descripcion']);
        $prod->setCellValue("G$f", $p['bodega']);
        $prod->setCellValue("H$f", $p['unidad']);
        $prod->setCellValue("I$f", $p['cantidad']);
        $prod->setCellValue("J$f", $p['valor_unitario']);
        $prod->setCellValue("K$f", $p['total']);
        $prod->setCellValue("L$f", $p['recibido']);
        $prod->setCellValue("M$f", $p['pendiente']);
        $prod->setCellValue("N$f", $p['excedente']);
        $prod->setCellValue("O$f", OC_ESTADOS_PRODUCTO[$p['estado']] ?? $p['estado']);
        $pintar($prod, "O$f", $coloresProducto[$p['estado']] ?? 'FFFFFF');
        $f++;
    }
}
if ($f === $ini) $prod->setCellValue("A$f", 'Sin productos para las órdenes seleccionadas.');
else {
    $ult = $f - 1;
    $prod->setCellValue("H$f", 'TOTAL');
    foreach (['I', 'K', 'L', 'M', 'N'] as $c) $prod->setCellValue("$c$f", "=SUM({$c}$ini:{$c}$ult)");
    $prod->getStyle("A$f:O$f")->getFont()->setBold(true);
    $pintar($prod, "A$f:O$f", 'F1F5F9');
    foreach (['I', 'L', 'M', 'N'] as $c) $prod->getStyle("{$c}$ini:{$c}$f")->getNumberFormat()->setFormatCode('#,##0.##');
    $prod->getStyle("J$ini:K$f")->getNumberFormat()->setFormatCode($PESOS);
    $prod->setAutoFilter("A$fe:O$ult");
}
foreach (range('A', 'O') as $c) $prod->getColumnDimension($c)->setAutoSize(true);
$prod->getColumnDimension('F')->setAutoSize(false)->setWidth(45);
$prod->freezePane('A' . $ini);

$libro->setActiveSheetIndex(0);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="ordenes_compra_' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: max-age=0');
header('Expires: 0');
header('Pragma: public');
(new Xlsx($libro))->save('php://output');
exit;
