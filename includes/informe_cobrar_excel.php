<?php
/**
 * /includes/informe_cobrar_excel.php
 * Arma el libro del informe de ventas por cobrar con la misma forma de la hoja "Informe por cliente"
 * de Informe_Ventas_por_Cobrar_por_Cliente.xlsx (las otras dos hojas del modelo se quitaron a pedido
 * de la usuaria 2026-11-03). Por cada cliente aplica lo que se hizo en el modelo con ALEXANDER NUÑEZ
 * ESCOBAR: SUBTOTAL DESPACHOS, SUB TOTAL ABONOS y NETO, con fórmulas. Requiere PhpSpreadsheet ya cargado.
 */
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelFecha;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

const INFORME_COBRAR_FMT_VALOR = '#,##0;\(#,##0\);\-';
const INFORME_COBRAR_FMT_FECHA = 'dd/mm/yyyy';

function informe_cobrar_excel_serial($fechaSql) {
    return $fechaSql ? ExcelFecha::PHPToExcel(strtotime($fechaSql . ' 00:00:00 UTC')) : null;
}

function informe_cobrar_excel_relleno($hoja, $rango, $color) {
    $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
}

function informe_cobrar_excel_encabezados($hoja, array $titulos, $fila) {
    $col = 'A';
    foreach ($titulos as $titulo) {
        $hoja->setCellValue($col . $fila, $titulo);
        $ultima = $col;
        $col++;
    }
    $estilo = $hoja->getStyle("A$fila:$ultima$fila");
    $estilo->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $estilo->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
    informe_cobrar_excel_relleno($hoja, "A$fila:$ultima$fila", '1F3864');
}

/** Filas de documentos de un bloque. Devuelve [primera fila, última fila, siguiente fila libre]. */
function informe_cobrar_excel_documentos($hoja, array $cliente, array $docs, $fila) {
    $primera = $fila;
    foreach ($docs as $d) {
        $hoja->setCellValueExplicit("A$fila", $cliente['id'], DataType::TYPE_STRING);
        $hoja->setCellValue("B$fila", $cliente['nombre']);
        $hoja->setCellValue("C$fila", $d['clasificacion']);
        $hoja->setCellValue("D$fila", $d['codigo']);
        $hoja->setCellValue("E$fila", $d['documento']);
        $hoja->setCellValue("F$fila", informe_cobrar_excel_serial($d['fecha']));
        if ($d['vencimiento']) {
            $hoja->setCellValue("G$fila", informe_cobrar_excel_serial($d['vencimiento']));
            $hoja->setCellValue("K$fila", "=MAX(0,\$C\$3-G$fila)");
        }
        if ($d['cuenta'] !== '') $hoja->setCellValue("H$fila", ctype_digit($d['cuenta']) ? (int)$d['cuenta'] : $d['cuenta']);
        $hoja->setCellValueExplicit("I$fila", $d['concepto'], DataType::TYPE_STRING);
        $hoja->setCellValue("J$fila", $d['valor']);
        $hoja->setCellValue("L$fila", $d['origen']);
        $hoja->getRowDimension($fila)->setOutlineLevel(1);
        $fila++;
    }
    return [$primera, $fila - 1, $fila];
}

/** Fila de subtotal (texto en I, fórmula en J). Sin documentos, el subtotal es 0. */
function informe_cobrar_excel_subtotal($hoja, $fila, $texto, $primera, $ultima) {
    $hoja->setCellValue("I$fila", $texto);
    $hoja->setCellValue("J$fila", $ultima >= $primera ? "=SUM(J$primera:J$ultima)" : 0);
    $hoja->getStyle("I$fila:J$fila")->getFont()->setBold(true);
    $hoja->getRowDimension($fila)->setOutlineLevel(1);
}

function construir_excel_informe_cobrar(array $datos, $corte) {
    $libro = new Spreadsheet();
    $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

    // ── Informe por cliente ──
    $hoja = $libro->getActiveSheet();
    $hoja->setTitle('Informe por cliente');
    $hoja->setCellValue('A1', 'EUREKA CONTENIDOS EDUCATIVOS SAS - NIT 900677076-1');
    $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $hoja->setCellValue('A2', 'Informe de ventas por cobrar por cliente: cartera, remisiones y devoluciones de remisiones, documento por documento (COP)');
    $hoja->setCellValue('A3', 'Fecha de corte:');
    $hoja->getStyle('A3')->getFont()->setBold(true);
    $hoja->setCellValue('C3', informe_cobrar_excel_serial($corte));
    $hoja->getStyle('C3')->getNumberFormat()->setFormatCode(INFORME_COBRAR_FMT_FECHA);
    $hoja->getStyle('C3')->getFont()->setBold(true)->getColor()->setRGB('0000FF');
    informe_cobrar_excel_encabezados($hoja, ['Identificación', 'Cliente', 'Clasificación', 'Prefijo', 'Documento', 'Fecha', 'Vencimiento', 'Cuenta', 'Concepto', 'Valor (COP)', 'Días vencido', 'Origen'], 5);
    foreach (['A' => 16, 'B' => 46.66, 'C' => 24, 'D' => 9, 'E' => 18, 'F' => 12, 'G' => 13, 'H' => 11, 'I' => 55, 'J' => 17, 'K' => 11, 'L' => 12] as $col => $ancho) {
        $hoja->getColumnDimension($col)->setWidth($ancho);
    }
    $hoja->freezePane('C6');
    $hoja->setShowSummaryBelow(true);

    $fila = 6;
    foreach ($datos['clientes'] as $c) {
        $hoja->setCellValueExplicit("A$fila", $c['id'], DataType::TYPE_STRING);
        $hoja->setCellValue("B$fila", $c['nombre']);
        $hoja->getStyle("A$fila:L$fila")->getFont()->setBold(true);
        informe_cobrar_excel_relleno($hoja, "A$fila:L$fila", 'D9E1F2');
        $fila++;

        [$iniDesp, $finDesp, $fila] = informe_cobrar_excel_documentos($hoja, $c, $c['despachos'], $fila);
        $filaSubDesp = $fila;
        informe_cobrar_excel_subtotal($hoja, $filaSubDesp, 'SUBTOTAL DESPACHOS', $iniDesp, $finDesp);
        $fila += 2;

        [$iniAbo, $finAbo, $fila] = informe_cobrar_excel_documentos($hoja, $c, $c['abonos'], $fila);
        $filaSubAbo = $fila;
        informe_cobrar_excel_subtotal($hoja, $filaSubAbo, 'SUB TOTAL ABONOS', $iniAbo, $finAbo);
        $fila++;

        $hoja->setCellValue("B$fila", $c['nombre']);
        $hoja->setCellValue("C$fila", 'Total cliente');
        $hoja->setCellValue("I$fila", 'NETO');
        $hoja->setCellValue("J$fila", "=+J$filaSubDesp+J$filaSubAbo");
        $hoja->getStyle("A$fila:L$fila")->getFont()->setBold(true);
        informe_cobrar_excel_relleno($hoja, "A$fila:L$fila", 'F2F2F2');
        $fila += 2;
    }
    $ultimaDatos = max(6, $fila - 1);

    $hoja->setCellValue("C$fila", 'TOTAL GENERAL');
    $hoja->setCellValue("J$fila", "=SUMIFS(J6:J$ultimaDatos,C6:C$ultimaDatos,\"Total cliente\")");
    $hoja->getStyle("A$fila:L$fila")->getFont()->setBold(true);
    informe_cobrar_excel_relleno($hoja, "A$fila:L$fila", 'D9E1F2');
    $filaTotal = $fila;
    $fila += 2;
    $hoja->setCellValue("C$fila", 'Control cartera origen');
    $hoja->setCellValue("J$fila", $datos['control_cartera']);
    $filaCartera = $fila++;
    $hoja->setCellValue("C$fila", 'Control remisiones netas origen');
    $hoja->setCellValue("J$fila", $datos['control_remisiones']);
    $filaRemisiones = $fila++;
    $hoja->setCellValue("C$fila", 'Diferencia (debe ser 0)');
    $hoja->setCellValue("J$fila", "=ROUND(J$filaTotal-J$filaCartera-J$filaRemisiones,0)");
    $hoja->getStyle("C$fila:J$fila")->getFont()->setBold(true);

    $hoja->getStyle("A6:A$fila")->getNumberFormat()->setFormatCode('@');
    $hoja->getStyle("F6:G$fila")->getNumberFormat()->setFormatCode(INFORME_COBRAR_FMT_FECHA);
    $hoja->getStyle("J6:J$fila")->getNumberFormat()->setFormatCode(INFORME_COBRAR_FMT_VALOR);

    $libro->setActiveSheetIndex(0);
    return $libro;
}
