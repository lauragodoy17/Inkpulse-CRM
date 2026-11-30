<?php
/**
 * /php/vd_consolidado_excel.php?periodo=N&colegio=N
 * Excel del consolidado de venta directa (reporte_vd_consolidado.php, 2026-11-30):
 *  - Hoja "Consolidado": un bloque por colegio. Encabezado de cada venta (No. consecutivo, fecha, responsable, pedidos,
 *    remisiones de WO, devoluciones, estado); filas = títulos adoptados por curso con Unidades y Valor por venta y el total
 *    del colegio; al pie total vendido, kits y el pago (total venta, efectivo, datáfono, Bre-B, recaudo, diferencia).
 *  - Hoja "Ventas": una fila por venta con sus documentos y medios de pago.
 */
require_once("aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/consolidado_vd_datos.php");
require_once("../includes/excel_formato.php");

dm_validar_acceso(false, "../");
fvd_asegurar_tablas($bdd);
set_time_limit(180);
session_write_close();

$idPeriodo = (int)($_GET['periodo'] ?? 0);
$idColegio = (int)($_GET['colegio'] ?? 0);
$datos = $idPeriodo ? cvd_consolidado($bdd, $idPeriodo, $idColegio) : [];
if (!$datos) {
    header('Location: ../reporte_vd_consolidado.php?periodo=' . $idPeriodo . '&ink_status=info&ink_msg=' . urlencode('No hay ventas directas para exportar.'));
    exit;
}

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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$PESOS = '"$"#,##0;[Red]-"$"#,##0';
$col = fn($i) => Coordinate::stringFromColumnIndex($i);
$fecha = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
$fino = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]]];
$fondo = function ($hoja, $rango, $rgb) { $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb); };
$periodoTxt = $datos[0]['periodo'];

$libro = new Spreadsheet();
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Consolidado');
excel_encabezado($hoja, $bdd, 'CONSOLIDADO DE VENTA DIRECTA POR COLEGIO', 'Período: ' . $periodoTxt, 'D');
$hoja->getColumnDimension('A')->setWidth(22);
$hoja->getColumnDimension('B')->setWidth(48);
$maxCol = 2;

$fila = EXCEL_FILA_ENCABEZADOS;
foreach ($datos as $c) {
    $nv = count($c['ventas']);
    $ult = 2 + 2 * ($nv + 1);
    $maxCol = max($maxCol, $ult);
    $U = $col($ult);

    // Colegio.
    $hoja->setCellValue("A$fila", $c['colegio'] . '  ·  DANE ' . $c['dane'] . ($c['ciudad'] ? '  ·  ' . $c['ciudad'] : '') . '  ·  Período ' . $c['periodo']
        . ($c['numero_adopcion'] ? '  ·  Adopción No. ' . $c['numero_adopcion'] : '') . '  ·  ' . $c['adoptados'] . ' títulos adoptados');
    $hoja->mergeCells("A$fila:$U$fila");
    $hoja->getStyle("A$fila")->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('FFFFFF');
    $fondo($hoja, "A$fila:$U$fila", '1F3864');
    $hoja->getRowDimension($fila)->setRowHeight(22);
    $fila++;

    // Encabezado de cada venta: una fila por dato.
    $iniEnc = $fila;
    $infos = [
        'Venta No.' => fn($v) => (int)$v['consecutivo'],
        'Fecha de venta' => fn($v) => $fecha($v['fecha']),
        'Responsable' => fn($v) => $v['responsable'],
        'Pedidos' => fn($v) => $v['documentos']['pedidos'] ?: '—',
        'Remisión WO' => fn($v) => $v['documentos']['remisiones'] ?: '—',
        'Devoluciones' => fn($v) => $v['documentos']['devoluciones'] ? implode(', ', array_column($v['documentos']['devoluciones'], 'texto')) : '—',
        'Estado' => fn($v) => $v['cerrada'] ? 'Cerrada' : 'PRELIMINAR · ' . $v['estado_texto'],
    ];
    foreach ($infos as $lbl => $fn) {
        $hoja->setCellValue("B$fila", $lbl);
        foreach ($c['ventas'] as $i => $v) {
            $a = $col(3 + 2 * $i); $b = $col(4 + 2 * $i);
            $hoja->setCellValueExplicit("$a$fila", (string)$fn($v), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $hoja->mergeCells("$a$fila:$b$fila");
            if (!$v['cerrada'] && $lbl === 'Estado') $fondo($hoja, "$a$fila:$b$fila", 'FEF3C7');
        }
        $fila++;
    }
    $hoja->setCellValue($col($ult - 1) . $iniEnc, 'TOTAL COLEGIO');
    $hoja->mergeCells($col($ult - 1) . "$iniEnc:$U" . ($fila - 1));
    $hoja->getStyle("B$iniEnc:B" . ($fila - 1))->getFont()->setBold(true);
    $hoja->getStyle("C$iniEnc:$U" . ($fila - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
    $hoja->getStyle("C$iniEnc:$U$iniEnc")->getFont()->setBold(true)->setSize(12);
    $fondo($hoja, "A$iniEnc:$U" . ($fila - 1), 'DBEAFE');

    // Fila de columnas.
    $hoja->setCellValue("A$fila", 'Curso');
    $hoja->setCellValue("B$fila", 'Título');
    for ($i = 0; $i <= $nv; $i++) { $hoja->setCellValue($col(3 + 2 * $i) . $fila, 'Unidades'); $hoja->setCellValue($col(4 + 2 * $i) . $fila, 'Valor'); }
    $hoja->getStyle("A$fila:$U$fila")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $hoja->getStyle("A$fila:$U$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $fondo($hoja, "A$fila:$U$fila", '1D4ED8');
    $hoja->getStyle("A$iniEnc:$U$fila")->applyFromArray($fino);
    $fila++;

    // Títulos.
    $ini = $fila;
    foreach ($c['grupos'] as $g) {
        foreach ($g['filas'] as $r) {
            $hoja->setCellValue("A$fila", $g['grupo']);
            $hoja->setCellValue("B$fila", $r['libro']);
            foreach ($c['ventas'] as $i => $v) {
                $x = $r['ventas'][$v['id']] ?? ['u' => 0, 'v' => 0];
                $hoja->setCellValue($col(3 + 2 * $i) . $fila, (int)$x['u']);
                $hoja->setCellValue($col(4 + 2 * $i) . $fila, round((float)$x['v']));
            }
            $su = []; $sv = [];
            for ($i = 0; $i < $nv; $i++) { $su[] = $col(3 + 2 * $i) . $fila; $sv[] = $col(4 + 2 * $i) . $fila; }
            $hoja->setCellValue($col($ult - 1) . $fila, '=' . implode('+', $su));
            $hoja->setCellValue("$U$fila", '=' . implode('+', $sv));
            if (!$r['adoptado']) $hoja->getStyle("A$fila:$U$fila")->getFont()->getColor()->setRGB('9A3412');
            $fila++;
        }
    }
    $fin = $fila - 1;
    if ($fin >= $ini) {
        $hoja->getStyle("A$ini:$U$fin")->applyFromArray($fino);
        $fondo($hoja, $col($ult - 1) . "$ini:$U$fin", 'EFF6FF');
        for ($i = 0; $i <= $nv; $i++) $hoja->getStyle($col(4 + 2 * $i) . "$ini:" . $col(4 + 2 * $i) . $fin)->getNumberFormat()->setFormatCode($PESOS);
    }

    // Totales y pago.
    $hoja->setCellValue("A$fila", 'TOTAL VENDIDO POR TÍTULOS');
    for ($i = 0; $i <= $nv; $i++) foreach ([3, 4] as $d) { $l = $col($d + 2 * $i); $hoja->setCellValue("$l$fila", $fin >= $ini ? "=SUM($l$ini:$l$fin)" : 0); }
    for ($i = 0; $i <= $nv; $i++) $hoja->getStyle($col(4 + 2 * $i) . $fila)->getNumberFormat()->setFormatCode($PESOS);
    $hoja->getStyle("A$fila:$U$fila")->getFont()->setBold(true);
    $fondo($hoja, "A$fila:$U$fila", 'E2E8F0');
    $hoja->getStyle("A$fila:$U$fila")->applyFromArray($fino);
    $fila++;

    $pie = ['kits' => 'Kits vendidos', 'total_venta' => 'Total venta', 'efectivo' => 'Efectivo', 'datafono' => 'Datáfono', 'breb' => 'Bre-B',
            'recaudo' => 'Recaudo (efectivo + datáfono + Bre-B)', 'diferencia' => 'Diferencia (recaudo − total venta)'];
    foreach ($pie as $k => $lbl) {
        $hoja->setCellValue("A$fila", $lbl);
        $hoja->mergeCells("A$fila:B$fila");
        $vals = [];
        foreach ($c['ventas'] as $i => $v) {
            $a = $col(3 + 2 * $i); $b = $col(4 + 2 * $i);
            if (!$v['cerrada'] && !in_array($k, ['kits', 'total_venta'], true)) $hoja->setCellValue("$a$fila", 'Pendiente');
            else $hoja->setCellValue("$a$fila", $k === 'kits' ? (int)$v['kits'] : (float)$v[$k]);
            $hoja->mergeCells("$a$fila:$b$fila");
            $vals[] = "$a$fila";
        }
        $t = $col($ult - 1);
        $hoja->setCellValue("$t$fila", '=SUM(' . implode(',', $vals) . ')');
        $hoja->mergeCells("$t$fila:$U$fila");
        if ($k !== 'kits') $hoja->getStyle("C$fila:$U$fila")->getNumberFormat()->setFormatCode($PESOS);
        $hoja->getStyle("C$fila:$U$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $hoja->getStyle("A$fila")->getFont()->setBold(true);
        if ($k === 'recaudo') $fondo($hoja, "A$fila:$U$fila", 'FEF9C3');
        if ($k === 'total_venta') $hoja->getStyle("A$fila:$U$fila")->getFont()->setBold(true);
        $hoja->getStyle("A$fila:$U$fila")->applyFromArray($fino);
        $fila++;
    }
    $fila += 2;
}
for ($i = 3; $i <= $maxCol; $i++) $hoja->getColumnDimension($col($i))->setWidth($i % 2 ? 10 : 15);
$hoja->freezePane('C' . (EXCEL_FILA_ENCABEZADOS));

// Hoja "Ventas": una fila por venta.
$h2 = $libro->createSheet();
$h2->setTitle('Ventas');
excel_encabezado($h2, $bdd, 'VENTAS DIRECTAS: DOCUMENTOS Y MEDIOS DE PAGO', 'Período: ' . $periodoTxt, 'D');
$enc = ['Colegio', 'DANE', 'Período', 'Venta No.', 'Fecha de venta', 'Responsable', 'Estado', 'Pedidos', 'Remisión WO', 'Devoluciones',
        'Kits', 'Unidades', 'Total venta', 'Efectivo', 'Datáfono', 'Bre-B', 'Recaudo', 'Diferencia'];
$f2 = EXCEL_FILA_ENCABEZADOS;
$h2->fromArray($enc, null, "A$f2");
$U2 = $col(count($enc));
excel_estilo_encabezados($h2, "A$f2:$U2$f2");
$h2->getStyle("A$f2:$U2$f2")->getFont()->setBold(true);
$f2++;
$ini2 = $f2;
foreach ($datos as $c) foreach ($c['ventas'] as $v) {
    $d = $v['documentos'];
    $h2->fromArray([
        $c['colegio'], (string)$c['dane'], $c['periodo'], (int)$v['consecutivo'], $fecha($v['fecha']), $v['responsable'],
        $v['cerrada'] ? 'Cerrada' : 'PRELIMINAR · ' . $v['estado_texto'], $d['pedidos'], $d['remisiones'],
        implode(', ', array_column($d['devoluciones'], 'texto')), (int)$v['kits'], (int)$c['totales'][$v['id']]['u'],
        $v['total_venta'], $v['efectivo'], $v['datafono'], $v['breb'], $v['recaudo'], $v['diferencia'],
    ], null, "A$f2");
    $h2->setCellValueExplicit("B$f2", (string)$c['dane'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $f2++;
}
$fin2 = $f2 - 1;
$h2->setCellValue("A$f2", 'TOTAL');
foreach (['K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'] as $l) $h2->setCellValue("$l$f2", "=SUM($l$ini2:$l$fin2)");
$h2->getStyle("A$f2:$U2$f2")->getFont()->setBold(true);
$h2->getStyle("M$ini2:R$f2")->getNumberFormat()->setFormatCode($PESOS);
$h2->getStyle("A$ini2:$U2$f2")->applyFromArray($fino);
foreach (range('A', 'R') as $l) $h2->getColumnDimension($l)->setAutoSize(true);
$h2->getColumnDimension('A')->setAutoSize(false)->setWidth(34);

$libro->setActiveSheetIndex(0);
$nombre = 'Consolidado_Venta_Directa_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string)$periodoTxt)
        . ($idColegio && count($datos) === 1 ? '_' . preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $datos[0]['colegio'])) : '') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
