<?php
/**
 * Informe en Excel de Faltantes página web (faltantes_paquetes.php). Filtros GET: estado ('' | faltante | llego) y
 * q (pedido / colegio / paquete / libro). Hoja 1: cada libro registrado con su estado; hoja 2: lo que falta por libro;
 * hoja 3: las llegadas registradas. Formato estándar de informes (includes/excel_formato.php).
 */
require_once("aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/faltantes_paquetes_datos.php");

if (!fp_tiene_acceso()) { header('Location: ../index.php'); exit; }
// Un aviso impreso en la salida corrompe el .xlsx.
ini_set('display_errors', 0);
session_write_close();

include("../lib/autoload-phpspreadsheet.php");
require_once("../lib/ZipStream/src/Option/Archive.php");
require_once("../lib/MyCLabs/Enum/Enum.php");
require_once("../lib/ZipStream/src/Option/Method.php");
require_once("../lib/ZipStream/src/ZipStream.php");
require_once("../lib/ZipStream/src/Bigint.php");
require_once("../lib/ZipStream/src/Option/File.php");
require_once("../lib/ZipStream/src/File.php");
require_once("../lib/ZipStream/src/Option/Version.php");
require_once("../includes/excel_formato.php");
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$estado = in_array($_GET['estado'] ?? '', ['faltante', 'llego'], true) ? $_GET['estado'] : '';
$q = trim((string)($_GET['q'] ?? ''));
$lineas = fp_lineas($bdd, ['estado' => $estado, 'q' => $q]);
$filtros = [];
if ($estado !== '') $filtros[] = 'Estado: ' . ($estado === 'faltante' ? 'Faltante' : 'Llegó');
if ($q !== '') $filtros[] = 'Búsqueda: ' . $q;
$fmt = fn($f) => $f ? date('d/m/Y H:i', strtotime($f)) : '';

$libro = new Spreadsheet();
$libro->getProperties()->setCreator('Inkpulse CRM')->setTitle('Faltantes página web');

// ── Hoja 1: libros registrados ───────────────────────────────────────────────
$h = $libro->getActiveSheet();
$h->setTitle('Libros');
excel_encabezado($h, $bdd, 'Faltantes página web', $filtros ? implode('   ·   ', $filtros) : null);
$cols = ['Número de pedido', 'Paquete', 'Colegio', 'Libro', 'ISBN', 'Cantidad', 'Llegaron', 'Faltan', 'Estado',
         'Fecha de registro', 'Registrado por', 'Última llegada', 'Llegada registrada por', 'Observaciones'];
foreach ($cols as $i => $c) $h->setCellValueByColumnAndRow($i + 1, EXCEL_FILA_ENCABEZADOS, $c);
$rangoEnc = 'A' . EXCEL_FILA_ENCABEZADOS . ':N' . EXCEL_FILA_ENCABEZADOS;
excel_estilo_encabezados($h, $rangoEnc);
$h->getStyle($rangoEnc)->getFont()->setBold(true);
$r = EXCEL_FILA_ENCABEZADOS + 1;
$tot = ['cantidad' => 0, 'llegada' => 0, 'pendiente' => 0];
foreach ($lineas as $x) {
    $h->setCellValueExplicit("A$r", $x['numero_pedido'], DataType::TYPE_STRING);
    $h->setCellValue("B$r", $x['paquete']);
    $h->setCellValue("C$r", $x['colegio']);
    $h->setCellValue("D$r", $x['libro']);
    $h->setCellValueExplicit("E$r", $x['isbn'], DataType::TYPE_STRING);
    $h->setCellValue("F$r", $x['cantidad']);
    $h->setCellValue("G$r", min($x['llegada'], $x['cantidad']));
    $h->setCellValue("H$r", $x['pendiente']);
    $h->setCellValue("I$r", $x['estado']);
    $h->setCellValue("J$r", $fmt($x['created_at']));
    $h->setCellValue("K$r", trim((string)$x['usuario']));
    $h->setCellValue("L$r", $fmt($x['fecha_llegada']));
    $h->setCellValue("M$r", trim((string)$x['usuario_llegada']));
    $h->setCellValue("N$r", (string)$x['observaciones']);
    if ($x['pendiente'] > 0) $h->getStyle("I$r")->getFont()->getColor()->setRGB('DC2626');
    else $h->getStyle("I$r")->getFont()->getColor()->setRGB('15803D');
    $tot['cantidad'] += $x['cantidad'];
    $tot['llegada'] += min($x['llegada'], $x['cantidad']);
    $tot['pendiente'] += $x['pendiente'];
    $r++;
}
$h->setCellValue("E$r", 'Total');
$h->setCellValue("F$r", $tot['cantidad']);
$h->setCellValue("G$r", $tot['llegada']);
$h->setCellValue("H$r", $tot['pendiente']);
$h->getStyle("E$r:H$r")->getFont()->setBold(true);
foreach (range('A', 'M') as $c) $h->getColumnDimension($c)->setAutoSize(true);
$h->getColumnDimension('N')->setWidth(60);

// ── Hoja 2: faltantes por libro ──────────────────────────────────────────────
$fal = fp_faltantes_por_libro($bdd);
$h2 = $libro->createSheet();
$h2->setTitle('Faltantes por libro');
excel_encabezado($h2, $bdd, 'Faltantes página web — por libro');
foreach (['Libro', 'ISBN', 'Faltan', 'Pedidos que lo esperan'] as $i => $c) $h2->setCellValueByColumnAndRow($i + 1, EXCEL_FILA_ENCABEZADOS, $c);
$rangoEnc = 'A' . EXCEL_FILA_ENCABEZADOS . ':D' . EXCEL_FILA_ENCABEZADOS;
excel_estilo_encabezados($h2, $rangoEnc);
$h2->getStyle($rangoEnc)->getFont()->setBold(true);
$r = EXCEL_FILA_ENCABEZADOS + 1;
foreach ($fal['libros'] as $l) {
    $h2->setCellValue("A$r", $l['libro']);
    $h2->setCellValueExplicit("B$r", $l['isbn'], DataType::TYPE_STRING);
    $h2->setCellValue("C$r", $l['faltan']);
    $h2->setCellValue("D$r", implode(', ', array_map(fn($p) => $p['numero'] . ' (' . $p['faltan'] . ')', $l['pedidos'])));
    $r++;
}
$h2->setCellValue("B$r", 'Total');
$h2->setCellValue("C$r", $fal['estadisticas']['total']);
$h2->getStyle("B$r:C$r")->getFont()->setBold(true);
foreach (['A', 'B', 'C'] as $c) $h2->getColumnDimension($c)->setAutoSize(true);
$h2->getColumnDimension('D')->setWidth(70);

// ── Hoja 3: llegadas ─────────────────────────────────────────────────────────
$h3 = $libro->createSheet();
$h3->setTitle('Llegadas');
excel_encabezado($h3, $bdd, 'Faltantes página web — llegadas');
foreach (['Fecha', 'Número de pedido', 'Paquete', 'Colegio', 'Libro', 'ISBN', 'Cantidad', 'Registrada por'] as $i => $c) $h3->setCellValueByColumnAndRow($i + 1, EXCEL_FILA_ENCABEZADOS, $c);
$rangoEnc = 'A' . EXCEL_FILA_ENCABEZADOS . ':H' . EXCEL_FILA_ENCABEZADOS;
excel_estilo_encabezados($h3, $rangoEnc);
$h3->getStyle($rangoEnc)->getFont()->setBold(true);
$r = EXCEL_FILA_ENCABEZADOS + 1;
foreach (fp_llegadas($bdd) as $x) {
    $h3->setCellValue("A$r", $fmt($x['fecha']));
    $h3->setCellValueExplicit("B$r", $x['numero_pedido'], DataType::TYPE_STRING);
    $h3->setCellValue("C$r", $x['paquete']);
    $h3->setCellValue("D$r", $x['colegio']);
    $h3->setCellValue("E$r", $x['libro']);
    $h3->setCellValueExplicit("F$r", $x['isbn'], DataType::TYPE_STRING);
    $h3->setCellValue("G$r", (int)$x['cantidad']);
    $h3->setCellValue("H$r", trim((string)$x['usuario']));
    $r++;
}
foreach (range('A', 'H') as $c) $h3->getColumnDimension($c)->setAutoSize(true);

$libro->setActiveSheetIndex(0);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="faltantes_pagina_web_' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
