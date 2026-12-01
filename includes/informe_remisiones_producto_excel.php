<?php
/**
 * /includes/informe_remisiones_producto_excel.php
 * Libro del informe de remisiones por cliente agrupado por producto, con la forma de Hector_2026.xlsx
 * más la columna Concepto: por cliente y libro, filas de documentos (primero REM, luego DREM),
 * "Total <libro>", "Total <cliente>" y "Total general". Los totales son SUBTOTAL(9, ...), que no
 * vuelve a sumar los subtotales de adentro. Requiere PhpSpreadsheet ya cargado.
 */
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelFecha;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

const INFORME_REMPROD_FMT_NUMERO = '#,##0.00';
const INFORME_REMPROD_COLOR_TITULO = '000080';

function informe_remprod_excel_fecha_texto($fechaSql) {
    return date('j/n/Y', strtotime($fechaSql));
}

function construir_excel_informe_remisiones_producto(array $datos, $desde, $hasta) {
    $libro = new Spreadsheet();
    $libro->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
    $hoja = $libro->getActiveSheet();
    $hoja->setTitle('Remisiones libro a libro');

    $hoja->setCellValue('A1', 'EUREKA CONTENIDOS EDUCATIVOS SAS');
    $hoja->setCellValue('A2', 'Remisiones por cliente libro a libro entre '
        . informe_remprod_excel_fecha_texto($desde) . ' y ' . informe_remprod_excel_fecha_texto($hasta));
    $hoja->mergeCells('A1:H1');
    $hoja->mergeCells('A2:H2');
    $titulos = ['Nombres', 'Productos', 'Fecha', 'Documento', 'Concepto', 'Cantidad', 'Total Ingresos', 'Precio Promedio'];
    foreach ($titulos as $i => $t) $hoja->setCellValue(chr(65 + $i) . '3', $t);
    $estilo = $hoja->getStyle('A1:H3');
    $estilo->getFont()->setBold(true)->getColor()->setRGB(INFORME_REMPROD_COLOR_TITULO);
    $estilo->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    foreach (['A' => 36.33, 'B' => 66.89, 'C' => 10.66, 'D' => 16.89, 'E' => 60, 'F' => 10, 'G' => 15.66, 'H' => 15.66] as $col => $ancho) {
        $hoja->getColumnDimension($col)->setWidth($ancho);
    }
    $hoja->freezePane('A4');

    $fila = 4;
    foreach ($datos['clientes'] as $c) {
        $iniCliente = $fila;
        $primeraDelCliente = true;
        foreach ($c['productos'] as $p) {
            $iniProducto = $fila;
            $primeraDelProducto = true;
            foreach ($p['documentos'] as $d) {
                $hoja->setCellValue("A$fila", $primeraDelCliente ? $c['nombre'] : '');
                $hoja->setCellValue("B$fila", $primeraDelProducto ? $p['nombre'] : '');
                if ($d['fecha']) $hoja->setCellValue("C$fila", ExcelFecha::PHPToExcel(strtotime($d['fecha'] . ' 00:00:00 UTC')));
                $hoja->setCellValue("D$fila", $d['documento']);
                $hoja->setCellValueExplicit("E$fila", $d['concepto'], DataType::TYPE_STRING);
                $hoja->setCellValue("F$fila", $d['cantidad']);
                $hoja->setCellValue("G$fila", $d['total']);
                $hoja->setCellValue("H$fila", "=IFERROR(G$fila/F$fila,0)");
                $primeraDelCliente = $primeraDelProducto = false;
                $fila++;
            }
            $finProducto = $fila - 1;
            $hoja->setCellValue("B$fila", 'Total ' . $p['nombre']);
            $hoja->setCellValue("F$fila", "=SUBTOTAL(9,F$iniProducto:F$finProducto)");
            $hoja->setCellValue("G$fila", "=SUBTOTAL(9,G$iniProducto:G$finProducto)");
            $hoja->getStyle("B$fila")->getFont()->setBold(true);
            $fila++;
        }
        $finCliente = $fila - 1;
        $hoja->setCellValue("A$fila", 'Total ' . $c['nombre']);
        $hoja->setCellValue("F$fila", "=SUBTOTAL(9,F$iniCliente:F$finCliente)");
        $hoja->setCellValue("G$fila", "=SUBTOTAL(9,G$iniCliente:G$finCliente)");
        $hoja->getStyle("A$fila")->getFont()->setBold(true);
        $fila++;
    }
    $finDatos = max(4, $fila - 1);
    $hoja->setCellValue("A$fila", 'Total general');
    $hoja->setCellValue("F$fila", $fila > 4 ? "=SUBTOTAL(9,F4:F$finDatos)" : 0);
    $hoja->setCellValue("G$fila", $fila > 4 ? "=SUBTOTAL(9,G4:G$finDatos)" : 0);
    $hoja->getStyle("A$fila")->getFont()->setBold(true);

    $hoja->getStyle("C4:C$fila")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $hoja->getStyle("F4:H$fila")->getNumberFormat()->setFormatCode(INFORME_REMPROD_FMT_NUMERO);

    $libro->setActiveSheetIndex(0);
    return $libro;
}
