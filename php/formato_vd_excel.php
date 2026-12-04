<?php
/**
 * /php/formato_vd_excel.php?id=N
 * Descarga en Excel del formato de venta directa (2026-11-19, la usuaria): lo mismo del "formato completo" de
 * ver_formato_venta_directa.php (datos de la venta, inventario y ventas, caja y observaciones), sin el historial de etapas.
 * 2026-11-23 (la usuaria): número de la adopción junto al colegio, pedidos y remisiones en el encabezado de Solicitud e Inventario
 * entregado, "Recibido final", libros sueltos por curso, y "Datos de la operación" / "Cierre de dinero" lado a lado como
 * en la pantalla.
 * 2026-11-30 (la usuaria): como el cierre de formato_venta_directa.php: solo el juego de inventario (Solicitado, Remisionado,
 * Devuelto, Vendido) a precio de venta a padre, con los documentos de cada columna, y sin datos de la operación.
 * 2026-12-04 (la usuaria): vuelve el cierre de dinero (base de caja, recaudo con efectivo, QR y datáfono, y cuadre).
 */
require_once("aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/formatos_vd_datos.php");

dm_validar_acceso(false, "../");
fvd_asegurar_tablas($bdd);

$f = fvd_obtener($bdd, (int)($_GET['id'] ?? 0));
if (!$f) {
    header('Location: ../formatos_venta_directa.php?ink_status=error&ink_msg=' . urlencode('El formato no existe o no está en tu alcance.'));
    exit;
}
if ($f['automatico'] && $f['activo'] && $f['etapa'] < FVD_ETAPA_CERRADO) {
    header('Location: ../formato_venta_directa.php?id=' . (int)$f['id'] . '&ink_status=info&ink_msg=' . urlencode('El formato se genera al confirmar el cierre de dinero.'));
    exit;
}
if ($f['automatico'] && fvd_completar_datos_venta($bdd, $f['id'])) $f = fvd_obtener($bdd, $f['id']);
if (fvd_asegurar_referencias($bdd, $f)) $f = fvd_obtener($bdd, $f['id']);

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
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$entregado = $f['etapa'] >= FVD_ETAPA_ENTREGADO;
$devuelto = $f['etapa'] >= FVD_ETAPA_DEV_GENERADA;
$conciliado = $f['etapa'] >= FVD_ETAPA_CONCILIADO;
$recibido = $f['etapa'] >= FVD_ETAPA_RECIBIDO;
$sin_bodega = !empty($f['automatico']);
$con_rec = $recibido && !$sin_bodega;
$horas = trim(($f['hora_inicio'] ? date('g:i A', strtotime($f['hora_inicio'])) : '') . ($f['hora_fin'] ? ' - ' . date('g:i A', strtotime($f['hora_fin'])) : ''));
$PESOS = '"$" #,##0;-"$" #,##0';
// Tabla por grado del cierre de ventas (2026-11-26, includes/formatos_vd_libros.php): si el formato la tiene, va en lugar de la
// tabla de paquetes y libros sueltos.
$cl_filas = fvdl_sincronizar($bdd, $f);
$cl = $cl_filas ? fvdl_calcular($bdd, $f, $cl_filas) : null;
// Amarillo (2026-11-27, la usuaria): libro remisionado por debajo de lo solicitado (incluye 0) y paquete con algún libro así
// o que no se remisionó (no está en la tabla), igual que en la pantalla.
$AMARILLO = 'FDE047';
// Naranja (2026-11-27, la usuaria): kits vendidos con libros sin inventario, igual que en la pantalla (paquete más oscuro que el libro).
$NARANJA_PAQ = 'FED7AA';
$NARANJA = 'FFEDD5';
$paq_incompleto = function (array $pq) use ($cl) {
    foreach ($pq['libros'] as $l) if ($l['fila'] === null || !empty($cl['filas'][$l['fila']]['faltante'])) return true;
    return false;
};

$libro = new Spreadsheet();
$libro->getProperties()->setCreator('Inkpulse')->setTitle(fvd_numero($f['consecutivo']));
$hoja = $libro->getActiveSheet();
$hoja->setTitle('Formato ' . (int)$f['consecutivo']);
$hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_LETTER)
     ->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0);
// Columnas: A título, B detalle, C solicitud, D entregado, E devueltas,
// F recibido final, G vendidas, H precio, I total, (J recibidas bodega)
// Venta cerrada con la tabla por grado (2026-11-26): estructura del formato en Excel de la usuaria (php/formato_vd_excel_cierre.php).
// 2026-11-30 (la usuaria): sin el Excel del cierre (formato_vd_excel_cierre.php) ni el cierre de dinero; con la tabla por grado va el juego de inventario a precio de venta a padre (A:G).
$ult = $cl ? 'G' : ($con_rec ? 'J' : 'I');
$borde = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]]];
$relleno = function ($rango, $color) use ($hoja) { $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color); };
$texto = function ($celda, $v) use ($hoja) { $hoja->setCellValueExplicit($celda, (string)$v, DataType::TYPE_STRING); };
// En el Excel sin "(se vendieron N)" (2026-11-27, la usuaria): sí se vendieron, solo que no había inventario.
$sin_vendidos = fn($t) => preg_replace('/ \(se vendieron -?\d+\)/u', '', (string)$t);
// Avisos de kits vendidos sin inventario (2026-11-27): un renglón naranja por paquete, de A a $hasta. Devuelve la fila siguiente.
$escribir_avisos = function ($fila, $hasta) use ($hoja, $cl, $relleno, $texto, $NARANJA_PAQ, $sin_vendidos) {
    if (!$cl || empty($cl['avisos'])) return $fila;
    foreach ($cl['avisos'] as $av) {
        $av = $sin_vendidos($av);
        $texto("A$fila", '⚠ ' . $av);
        $hoja->mergeCells("A$fila:$hasta$fila");
        $hoja->getStyle("A$fila")->getFont()->setBold(true)->getColor()->setRGB('9A3412');
        $hoja->getStyle("A$fila")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $hoja->getRowDimension($fila)->setRowHeight(max(15, 15 * (int)ceil(mb_strlen($av) / 120)));
        $relleno("A$fila:$hasta$fila", $NARANJA_PAQ);
        $fila++;
    }
    return $fila + 1;
};
$seccion = function ($fila, $txt, $desde = 'A', $hasta = null) use ($hoja, $ult, $relleno) {
    $hasta = $hasta ?? $ult;
    $hoja->setCellValue("$desde$fila", mb_strtoupper($txt));
    $hoja->mergeCells("$desde$fila:$hasta$fila");
    $hoja->getStyle("$desde$fila")->getFont()->setBold(true);
    $relleno("$desde$fila:$hasta$fila", 'E2E8F0');
};

// Encabezado
$hoja->setCellValue('A1', mb_strtoupper(fvd_numero($f['consecutivo'])) . (!$f['activo'] ? ' (ANULADO)' : ''));
$hoja->mergeCells("A1:{$ult}1");
$hoja->setCellValue('A2', mb_strtoupper($f['colegio']) . ($f['numero_adopcion'] ? ' (' . $f['numero_adopcion'] . ')' : ''));
$hoja->mergeCells("A2:{$ult}2");
$hoja->getStyle("A1:A2")->getFont()->setBold(true);
$hoja->getStyle('A1')->getFont()->setSize(14);
$hoja->getStyle("A1:A2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$pedidos = implode(', ', array_map(fn($c) => '#' . (int)substr($c, 1), array_filter(explode(',', (string)$f['ids_pedidos']))));
// Pedidos de faltantes anclados al formato (2026-11-30).
$nv_ped = fvdn_pedidos($bdd, $f['id']);
if ($nv_ped) $pedidos .= ' · Faltantes: ' . implode(', ', array_map(fn($p) => '#' . $p['id'] . ' (' . $p['estado_texto'] . ')', $nv_ped));
$datos = [
    ['Fecha venta', $f['fecha_venta'] ? fvd_fechas_texto($f) : '', 'Hora de venta', $horas],
    ['Responsable venta', $f['responsable'], 'Tel del responsable', $f['tel_responsable']],
    ['Responsable colegio', $f['contacto_colegio'], 'Tel contacto', $f['tel_contacto']],
    ['Dirección', $f['direccion'], 'Auxiliares', fvd_auxiliares_texto($f)],
    ['Pedidos', $pedidos . ' · Período ' . $f['periodo'], 'Solicitó', ($f['usuario'] ?: '—') . ' · ' . date('d/m/Y g:i A', strtotime($f['created_at']))],
];
$fila = 4;
foreach ($datos as $d) {
    $hoja->setCellValue("A$fila", $d[0]); $texto("B$fila", $d[1]);
    $hoja->mergeCells("B$fila:D$fila");
    $hoja->setCellValue("E$fila", $d[2]); $texto("F$fila", $d[3]);
    $hoja->mergeCells("F$fila:$ult$fila");
    $hoja->getStyle("A$fila")->getFont()->setBold(true);
    $hoja->getStyle("E$fila")->getFont()->setBold(true);
    $fila++;
}
$hoja->getStyle("A4:$ult" . ($fila - 1))->applyFromArray($borde);

// Inventario y ventas
$fila++;
$seccion($fila, 'Inventario y ventas');
$fila++;
if ($cl) {
    // Juego de inventario a precio de venta a padre (2026-11-30, la usuaria), igual que la pantalla: A libro, B solicitado,
    // C remisionado, D devuelto, E vendido, F precio venta padre, G total (sueltos × F). Debajo de los títulos, los documentos
    // de cada columna: pedidos, remisiones que WO tiene hoy en la OP del pedido y devoluciones. Cada paquete: paquetes × precio.
    $cp = fvdl_todo_suelto($bdd, $f, $cl_filas);
    $dc = fvd_documentos_columnas($bdd, $f);
    $varios_ped = count($dc['pedidos']) > 1;
    $hoja->fromArray(['Libro', 'Solicitado', 'Remisionado', 'Devuelto', 'Vendido', 'Precio venta padre', 'Total'], null, "A$fila");
    $hoja->getStyle("A$fila:G$fila")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $hoja->getStyle("A$fila:G$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
    $relleno("A$fila:G$fila", '1F3864');
    $hoja->getRowDimension($fila)->setRowHeight(30);
    $cab = $fila;
    $fila++;
    $rems = [];
    if ($dc['error_wo']) $rems[] = 'No se pudo consultar World Office';
    else foreach ($dc['remisiones'] as $rm) {
        $pref = $varios_ped ? ' (#' . (int)$rm['pedido'] . ')' : '';
        if ($rm['documentos']) foreach ($rm['documentos'] as $doc) $rems[] = $doc . $pref;
        else $rems[] = ($varios_ped ? '#' . (int)$rm['pedido'] . ': ' : '') . 'Sin remisión en WO';
    }
    $docs = ['Documentos', implode("\n", array_map(fn($id) => 'Pedido #' . $id, $dc['pedidos'])), implode("\n", $rems),
             $dc['devoluciones'] ? implode("\n", array_map(fn($id) => 'Devolución #' . $id, $dc['devoluciones'])) : 'Sin devolución', fvd_numero($f['consecutivo']), '', ''];
    foreach ($docs as $i => $v) $texto(chr(65 + $i) . $fila, $v);
    $hoja->getStyle("A$fila:G$fila")->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('3730A3');
    $hoja->getStyle("A$fila:G$fila")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP)->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $hoja->getStyle("A$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
    $hoja->getRowDimension($fila)->setRowHeight(13 * max(1, count($dc['pedidos']), count($rems), count($dc['devoluciones'])) + 4);
    $relleno("A$fila:G$fila", 'EEF2FF');
    $fila++;
    $ini = $fila;
    foreach ($cp['grados'] as $g) {
        $texto("A$fila", mb_strtoupper($g['grado']) . ($g['faltante'] ? ' · REMISIONADO MENOR QUE LO SOLICITADO' : ''));
        $hoja->mergeCells("A$fila:G$fila");
        $hoja->getStyle("A$fila:G$fila")->getFont()->setBold(true);
        $relleno("A$fila:G$fila", $g['faltante'] ? 'FDE047' : 'E0E7FF');
        $fila++;
        foreach ($g['paquetes'] as $pq) {
            // Paquetes completos × precio del paquete (2026-12-04, la usuaria): F precio del paquete, G = paquetes × F. La
            // columna E (vendido) queda vacía para no sumar los paquetes con los libros.
            $texto("A$fila", $pq['paquete'] . ' — lleva: ' . implode(', ', array_column($pq['libros'], 'nombre'))
                . ' · ' . (int)$pq['kits'] . ' paquete' . ((int)$pq['kits'] === 1 ? '' : 's') . ' × precio del paquete');
            $hoja->getStyle("A$fila")->getAlignment()->setWrapText(true);
            $hoja->mergeCells("A$fila:E$fila");
            $hoja->setCellValue("F$fila", (float)$pq['precio_adopcion']);
            $hoja->setCellValue("G$fila", '=' . (int)$pq['kits'] . "*F$fila");
            $hoja->getStyle("A$fila")->getFont()->setBold(true);
            $hoja->getRowDimension($fila)->setRowHeight(max(15, 15 * (int)ceil(mb_strlen($pq['paquete'] . implode(', ', array_column($pq['libros'], 'nombre'))) / 130)));
            $relleno("A$fila:G$fila", 'F5F3FF');
            $fila++;
        }
        foreach ($g['filas'] as $r) {
            $texto("A$fila", $r['libro'] . ($r['curso'] ? ' (solo ' . $r['grado'] . ')' : '') . ($r['plan_lector'] ? ' (Plan lector)' : '')
                . ((int)$r['en_kit'] > 0 ? ' — ' . (int)$r['en_kit'] . ' en paquete, ' . (int)$r['suelto_ef'] . ' suelto' . ((int)$r['suelto_ef'] === 1 ? '' : 's') : ''));
            $hoja->fromArray([(int)$r['solicitado'], (int)$r['remisionado'], (int)$r['devuelto'], (int)$r['vendido'], (float)$r['precio_suelto']], null, "B$fila", true);
            // Total = sueltos × precio venta padre (lo que va en paquete se cobra en la fila del paquete).
            $hoja->setCellValue("G$fila", '=' . (int)$r['suelto_ef'] . "*F$fila");
            if ($r['faltante']) $relleno("C$fila", $AMARILLO);
            if ((float)$r['precio_suelto'] <= 0) $hoja->getStyle("F$fila")->getFont()->setBold(true)->getColor()->setRGB('DC2626');
            $fila++;
        }
    }
    $fin = $fila - 1;
    $hoja->setCellValue("A$fila", 'TOTAL');
    foreach (['B', 'C', 'D', 'E', 'G'] as $c) $hoja->setCellValue("$c$fila", $fin >= $ini ? "=SUM($c$ini:$c$fin)" : 0);
    $hoja->getStyle("A$fila:G$fila")->getFont()->setBold(true);
    $relleno("A$fila:G$fila", 'EFF6FF');
    $hoja->getStyle("F$ini:G$fila")->getNumberFormat()->setFormatCode($PESOS);
    $hoja->getStyle("B$ini:E$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $hoja->getStyle("A$cab:G$fila")->applyFromArray($borde);
    $fila++;
    if ($cp['sin_precio']) {
        $texto("A$fila", 'Falta el precio de venta a padre de: ' . implode(', ', $cp['sin_precio']) . '.');
        $hoja->getStyle("A$fila")->getFont()->getColor()->setRGB('DC2626');
        $fila++;
    }
    if ($f['etapa'] >= FVD_ETAPA_CERRADO && round((float)$f['total_venta']) != round((float)$cp['gran_total'])) {
        $texto("A$fila", 'Este formato se cerró con otro cálculo por un total de $ ' . number_format((float)$f['total_venta'], 0, ',', '.') . '; la tabla muestra lo vendido a precio de venta a padre de hoy.');
        $hoja->getStyle("A$fila")->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('64748B');
        $fila++;
    }
    $fila++;
} else {
// Pedidos y remisiones del formato solo en el encabezado de Solicitud / Inventario entregado (2026-11-23).
$enc_sol = fvd_encabezado_solicitud($f);
$enc_rem = fvd_encabezado_remisiones($f);
$tit = ['Título', 'Detalle', 'Solicitud' . ($enc_sol !== '' ? "\n" . $enc_sol : ''), 'Inventario entregado' . ($enc_rem !== '' ? "\n" . $enc_rem : ''),
        'Unidades devueltas', 'Recibido final', 'Unidades vendidas', 'Precio venta', 'Total venta'];
if ($con_rec) $tit[] = 'Recibidas bodega';
$hoja->fromArray($tit, null, "A$fila");
$hoja->getStyle("A$fila:$ult$fila")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$hoja->getStyle("A$fila:$ult$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
$relleno("A$fila:$ult$fila", '1F3864');
$hoja->getRowDimension($fila)->setRowHeight(max(32, 13 * (1 + (int)ceil(mb_strlen($enc_rem) / 22))));
$cab = $fila;
$fila++;
$ini = $fila;
$filasCurso = [];
foreach (fvd_filas_por_curso($bdd, $f) as $x) {
    if (isset($x['curso'])) { // libros sueltos y plan lector por curso de la adopción (2026-11-23)
        $plan = strpos($x['curso'], 'Plan lector') === 0;
        $hoja->setCellValue("A$fila", mb_strtoupper($x['curso']));
        $hoja->mergeCells("A$fila:$ult$fila");
        $hoja->getStyle("A$fila")->getFont()->setBold(true)->setSize(9);
        if ($plan) $hoja->getStyle("A$fila")->getFont()->getColor()->setRGB('166534');
        $relleno("A$fila:$ult$fila", $plan ? 'DCFCE7' : 'E2E8F0');
        $filasCurso[] = $fila;
        $fila++;
        continue;
    }
    $it = $x['item'];
    $texto("A$fila", $it['descripcion']);
    // 2 precios (2026-11-24): en el detalle, cuántas vendidas fueron a cada precio.
    $n2_x = $conciliado ? min(max(0, (int)($it['vendidas_2'] ?? 0)), max(0, (int)$it['vendidas'])) : 0;
    $p2_x = (float)($it['precio_2'] ?? 0) ?: (float)$it['precio'];
    $texto("B$fila", trim((string)$it['detalle'] . ($n2_x ? ' · Vendidas: ' . ((int)$it['vendidas'] - $n2_x) . ' × $' . number_format((float)$it['precio'], 0, ',', '.')
                                                          . ' + ' . $n2_x . ' × $' . number_format($p2_x, 0, ',', '.') : ''), ' ·'));
    $hoja->setCellValue("C$fila", (int)$it['solicitud']);
    if ($entregado) $hoja->setCellValue("D$fila", (int)$it['inv_inicial']);
    if ($devuelto) $hoja->setCellValue("E$fila", (int)$it['devueltas']);
    if ($conciliado) {
        $hoja->setCellValue("F$fila", (int)$it['inv_final']);
        $hoja->setCellValue("G$fila", (int)$it['vendidas']);
        $hoja->setCellValue("H$fila", (float)$it['precio']);
        $hoja->setCellValue("I$fila", (float)$it['total']);
    }
    if ($con_rec) $hoja->setCellValue("J$fila", (int)$it['recibidas']);
    $fila++;
}
$fin = $fila - 1;
$hoja->setCellValue("A$fila", 'TOTALES');
foreach (array_merge(['C', 'D', 'E', 'F', 'G', 'I'], $con_rec ? ['J'] : []) as $c) {
    if ($fin >= $ini) $hoja->setCellValue("$c$fila", "=SUM($c$ini:$c$fin)");
}
$hoja->getStyle("A$fila:$ult$fila")->getFont()->setBold(true);
$relleno("A$fila:$ult$fila", 'F1F5F9');
$hoja->getStyle("H$ini:I$fila")->getNumberFormat()->setFormatCode($PESOS);
$hoja->getStyle("C$ini:G$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
if ($con_rec) $hoja->getStyle("J$ini:J$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
if ($fin >= $ini) {
    $hoja->getStyle("B$ini:B$fin")->getFont()->setSize(9)->getColor()->setRGB('475569');
    $hoja->getStyle("A$ini:$ult$fin")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
    $hoja->getStyle("A$ini:B$fin")->getAlignment()->setWrapText(true);
    foreach ($filasCurso as $fc) $hoja->getStyle("A$fc")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(false);
}
$hoja->getStyle("A$cab:$ult$fila")->applyFromArray($borde);
$fila += 2;
}

// Cierre de dinero por fecha de venta (2026-12-04, la usuaria): una fila por fecha con base de caja (base entregada, gastos,
// base devuelta) y recaudo (efectivo, QR, datáfono, recaudo del día), la fila de totales y el cuadre contra el total de venta.
if ($recibido) {
    $dinero = fvd_dinero_por_fecha($bdd, $f);
    $seccion($fila, 'Cierre de dinero por fecha de venta', 'A', max($ult, 'H'));
    $fila++;
    $colsD = ['A' => 'Fecha de venta', 'B' => 'Base entregada', 'C' => 'Gastos', 'D' => 'Base devuelta', 'E' => 'Efectivo', 'F' => 'QR (Bre-B)', 'G' => 'Datáfono', 'H' => 'Recaudo del día'];
    foreach ($colsD as $c => $t) $hoja->setCellValue("$c$fila", $t);
    $hoja->getStyle("A$fila:H$fila")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $hoja->getStyle("A$fila:H$fila")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
    $relleno("A$fila:H$fila", '1F3864');
    $cabD = $fila;
    $fila++;
    $iniD = $fila;
    foreach ($dinero as $fecha_d => $dn) {
        $texto("A$fila", date('d/m/Y', strtotime($fecha_d)));
        $hoja->fromArray([$dn['base_entregada'], $dn['gastos']], null, "B$fila", true);
        $hoja->setCellValue("D$fila", "=B$fila-C$fila");
        $hoja->fromArray([$dn['efectivo'], $dn['breb'], $dn['datafono']], null, "E$fila", true);
        $hoja->setCellValue("H$fila", "=SUM(E$fila:G$fila)");
        $fila++;
    }
    $finD = $fila - 1;
    $hoja->setCellValue("A$fila", 'TOTAL');
    foreach (['B', 'C', 'D', 'E', 'F', 'G', 'H'] as $c) $hoja->setCellValue("$c$fila", "=SUM($c$iniD:$c$finD)");
    $hoja->getStyle("A$fila:H$fila")->getFont()->setBold(true);
    $relleno("A$fila:H$fila", 'EFF6FF');
    $totD = $fila;
    $fila++;
    // Cuadre
    $cuadre = [['Total venta', (float)$f['total_venta']], ['Suma total recaudada', "=H$totD"], ['Diferencia (recaudo − total venta)', '=H' . $totD . '-H' . ($fila)]];
    foreach ($cuadre as $i => $cq) {
        $hoja->setCellValue("E$fila", $cq[0]); $hoja->mergeCells("E$fila:G$fila");
        $hoja->setCellValue("H$fila", $cq[1]);
        $hoja->getStyle("E$fila")->getFont()->setBold(true);
        if ($i === 2) $relleno("E$fila:H$fila", round((float)$f['diferencia']) == 0 ? 'DCFCE7' : 'FEE2E2');
        $fila++;
    }
    $hoja->getStyle("B$iniD:H" . ($fila - 1))->getNumberFormat()->setFormatCode($PESOS);
    $hoja->getStyle("A$iniD:A$totD")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $hoja->getStyle("A$cabD:H" . ($fila - 1))->applyFromArray($borde);
    $fila++;
}

// Observaciones (con las del cierre de dinero, 2026-12-04)
$obs = trim((string)$f['observaciones']
    . ($f['obs_recepcion'] && !$sin_bodega ? "\n\nRecepción en bodega: " . $f['obs_recepcion'] : '')
    . (trim((string)$f['obs_cierre']) !== '' ? "\n\nCierre de dinero: " . $f['obs_cierre'] : ''));
$seccion($fila, 'Observaciones');
$fila++;
$texto("A$fila", $obs);
$hoja->mergeCells("A$fila:$ult$fila");
$hoja->getStyle("A$fila")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
$hoja->getRowDimension($fila)->setRowHeight(max(30, 15 * (substr_count($obs, "\n") + 2)));
$hoja->getStyle("A$fila:$ult$fila")->applyFromArray($borde);
$fila += 2;
$hoja->setCellValue("A$fila", fvd_numero($f['consecutivo']) . ' · ' . $f['colegio'] . ' · Descargado el ' . date('d/m/Y g:i A'));
$hoja->getStyle("A$fila")->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('64748B');

foreach (['A' => 46, 'B' => 30, 'C' => 18, 'D' => 24, 'E' => 13, 'F' => 13, 'G' => 13, 'H' => 15, 'I' => 16, 'J' => 13] as $c => $w) $hoja->getColumnDimension($c)->setWidth($w);

$nombre = 'Formato_venta_directa_' . (int)$f['consecutivo'] . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $f['colegio']) ?: 'colegio');
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . trim($nombre, '_') . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($libro))->save('php://output');
