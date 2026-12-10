<?php
/**
 * /php/mercado_colegio_excel.php
 * Reporte de mercado editorial por asesor y colegio (reporte_mercado_colegio.php): un renglón por colegio que
 * tiene títulos cargados en la pestaña "Mercado editorial" del periodo, solo colegios de zonas EUREKA
 * (zonas.zona LIKE 'EUREKA%'; los distribuidores quedan fuera). Lista los títulos (con su editorial) y totaliza títulos, editoriales, ejemplares y
 * venta potencial con mercado_calcular(). Alcance por usuario: mismo criterio que php/mercado_reporte_excel.php.
 */
require_once("aut.php");

ini_set('memory_limit', '512M');
set_time_limit(120);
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
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

require_once("../conexion/bdd.php");
require_once("../includes/excel_formato.php");
require_once("../includes/mercado_editorial_datos.php");

$periodo = mercado_periodo($bdd, (int)($_POST['periodo'] ?? 0));
if (!$periodo) {
    header("Location: ../reporte_mercado_colegio.php");
    exit;
}
$req = $bdd->prepare("SELECT id_calendario FROM periodos WHERE id=?");
$req->execute([$periodo['id']]);
$calendario = (int)$req->fetchColumn();

// ── Alcance según quien descarga (mismo criterio que php/mercado_reporte_excel.php) ──
$tipo_sesion = (int)($_SESSION['tipo'] ?? 0);
$filtro = '';
$params = [$periodo['id'], $calendario];
$asesor_label = 'Todos';
if (in_array($tipo_sesion, [1, 2, 7], true)) {
    $promotor = (int)($_POST['promotor'] ?? 0);
    if ($promotor) {
        $req = $bdd->prepare("SELECT tipo, CONCAT(nombres, ' ', apellidos) FROM usuarios WHERE id=?");
        $req->execute([$promotor]);
        [$tipo_promotor, $asesor_label] = $req->fetch(PDO::FETCH_NUM) ?: [0, ''];
        $filtro = (in_array((int)$tipo_promotor, [3, 6], true) || $promotor === 69) ? ' AND owner.id=?' : ' AND m.id_usuario=?';
        $params[] = $promotor;
    }
} elseif ($tipo_sesion === 10) {
    $filtro = ' AND m.id_usuario=?';
    $params[] = $_SESSION['id'];
    $asesor_label = excel_usuario_descarga($bdd);
} else {
    $filtro = ' AND owner.id=?';
    $params[] = $_SESSION['id'];
    $asesor_label = excel_usuario_descarga($bdd);
}

mercado_asegurar_columna_otra($bdd);
$sql = "SELECT m.id, m.id_colegio, m.id_grado, m.libro, m.precio, m.tasa_compra, m.descuento, m.id_usuario, m.created_at,
               c.colegio, c.dane, c.departamento, c.ciudad, c.sub_zona, z.zona,
               COALESCE(UPPER(CONCAT(owner.nombres, ' ', owner.apellidos)), 'Sin asesor asignado') as promotor,
               " . mercado_sql_editorial() . " AS editorial, NULL as tipo
        FROM mercado_editorial m
        JOIN colegios c    ON c.id = m.id_colegio
        JOIN zonas z       ON z.codigo = c.cod_zona AND z.zona LIKE 'EUREKA%'
        JOIN editoriales e ON e.id = m.editorial
        LEFT JOIN usuarios owner ON owner.cod_zona = c.cod_zona AND owner.cod_zona <> '' AND owner.act = 1 AND (owner.tipo IN (3, 6) OR owner.id = 69)
        WHERE m.id_periodo=? AND c.id_calendario=?" . $filtro . "
        GROUP BY m.id
        ORDER BY promotor, c.colegio";
$req = $bdd->prepare($sql);
$req->execute($params);
$filas = $req->fetchAll(PDO::FETCH_ASSOC);

// ── Pre-fetch: alumnos por colegio/grado, departamentos, sub-zonas y quién cargó ──
$cole_ids = array_values(array_unique(array_column($filas, 'id_colegio')));
$alumnos = [];
if ($cole_ids) {
    $ph = implode(',', array_fill(0, count($cole_ids), '?'));
    $req = $bdd->prepare("SELECT id_colegio, id_grado, SUM(alumnos) as n FROM grados_paralelos
                          WHERE id_periodo=? AND id_colegio IN ($ph) GROUP BY id_colegio, id_grado");
    $req->execute(array_merge([$periodo['id']], $cole_ids));
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $r) $alumnos[$r['id_colegio']][$r['id_grado']] = (int)$r['n'];
}
$dep_map = $bdd->query("SELECT id, departamento FROM departamentos")->fetchAll(PDO::FETCH_KEY_PAIR);
$sz_map  = $bdd->query("SELECT id, sub_zona FROM sub_zonas")->fetchAll(PDO::FETCH_KEY_PAIR);
$usr_ids = array_values(array_unique(array_map('intval', array_column($filas, 'id_usuario'))));
$usr_map = [];
if ($usr_ids) {
    $ph = implode(',', array_fill(0, count($usr_ids), '?'));
    $req = $bdd->prepare("SELECT id, UPPER(CONCAT(nombres, ' ', apellidos)) FROM usuarios WHERE id IN ($ph)");
    $req->execute($usr_ids);
    $usr_map = $req->fetchAll(PDO::FETCH_KEY_PAIR);
}

// ── Agrupar por colegio ──
$colegios = [];
foreach ($filas as $f) {
    mercado_calcular($f, $periodo, $alumnos[$f['id_colegio']][$f['id_grado']] ?? 0);
    $id = $f['id_colegio'];
    if (!isset($colegios[$id])) {
        [, $zona] = array_pad(explode('/', $f['zona'] ?? ''), 2, '');
        if ($zona === '') $zona = $sz_map[$f['sub_zona']] ?? '';
        $colegios[$id] = [
            'asesor' => $f['promotor'], 'colegio' => $f['colegio'], 'dane' => (string)$f['dane'], 'zona' => $zona,
            'departamento' => $dep_map[$f['departamento']] ?? '', 'ciudad' => $f['ciudad'],
            'titulos' => 0, 'libros' => [], 'editoriales' => [], 'ejemplares' => 0, 'venta' => 0.0, 'subido_por' => [], 'ultima' => '',
        ];
    }
    $c = &$colegios[$id];
    $c['titulos']++;
    $c['libros'][] = trim($f['libro']) . ' (' . $f['editorial'] . ')';
    $c['editoriales'][$f['editorial']] = true;
    $c['ejemplares'] += $f['ejemplares'];
    $c['venta']      += $f['venta'];
    $c['subido_por'][$usr_map[$f['id_usuario']] ?? 'Usuario ' . $f['id_usuario']] = true;
    if ((string)$f['created_at'] > $c['ultima']) $c['ultima'] = (string)$f['created_at'];
    unset($c);
}

$objSpreadsheet = new Spreadsheet();
$objSpreadsheet->getProperties()->setCreator("Ing. Alejandro Rangel");
$objSpreadsheet->getProperties()->setTitle("Mercado editorial por asesor y colegio");
$hoja = $objSpreadsheet->getActiveSheet();
$hoja->setTitle("MERCADO POR COLEGIO");
$hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$hoja->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
$hoja->getPageSetup()->setFitToPage(true);
$hoja->getPageSetup()->setFitToWidth(1);
$hoja->getPageSetup()->setFitToHeight(0);

excel_encabezado($hoja, $bdd, 'MERCADO EDITORIAL POR ASESOR Y COLEGIO — EUREKA',
    'Periodo: ' . $periodo['periodo'] . ' — Usuario: ' . $asesor_label);

$fila = EXCEL_FILA_ENCABEZADOS;
$hoja->fromArray(['Asesor', 'Colegio', 'Dane', 'Zona', 'Departamento', 'Ciudad', '# Títulos', 'Títulos', '# Editoriales',
    'Editoriales', 'Ejemplares potenciales', 'Venta potencial', 'Subido por', 'Última carga'], null, 'A' . $fila);
excel_estilo_encabezados($hoja, 'A' . $fila . ':N' . $fila);
$fila++;

$inicioDatos = $fila;
foreach ($colegios as $c) {
    $editoriales = array_keys($c['editoriales']);
    sort($editoriales, SORT_NATURAL | SORT_FLAG_CASE);
    $hoja->fromArray([$c['asesor'], $c['colegio']], null, 'A' . $fila);
    $hoja->setCellValueExplicit('C' . $fila, $c['dane'], DataType::TYPE_STRING);
    $hoja->fromArray([$c['zona'], $c['departamento'], $c['ciudad'], $c['titulos'],
        implode("\n", $c['libros']), count($editoriales),
        implode(', ', $editoriales), $c['ejemplares'], $c['venta'], implode(', ', array_keys($c['subido_por'])),
        $c['ultima'] !== '' ? substr($c['ultima'], 0, 10) : ''], null, 'D' . $fila, true);
    $fila++;
}

if ($colegios) {
    $finDatos = $fila - 1;
    $hoja->setCellValue('A' . $fila, 'TOTAL (' . count($colegios) . ' colegios)');
    foreach (['G', 'K', 'L'] as $col) {
        $hoja->setCellValue($col . $fila, '=SUM(' . $col . $inicioDatos . ':' . $col . $finDatos . ')');
    }
    $hoja->getStyle('A' . $fila . ':N' . $fila)->applyFromArray([
        'font' => ['bold' => true],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
    ]);
} else {
    $hoja->setCellValue('A' . $fila, 'Ningún colegio de EUREKA tiene mercado editorial cargado para los filtros seleccionados.');
}

$hoja->getStyle('G' . $inicioDatos . ':G' . $fila)->getNumberFormat()->setFormatCode('#,##0');
$hoja->getStyle('I' . $inicioDatos . ':I' . $fila)->getNumberFormat()->setFormatCode('#,##0');
$hoja->getStyle('K' . $inicioDatos . ':K' . $fila)->getNumberFormat()->setFormatCode('#,##0');
$hoja->getStyle('L' . $inicioDatos . ':L' . $fila)->getNumberFormat()->setFormatCode('"$"#,##0');
foreach (['G', 'I', 'K', 'N'] as $col) {
    $hoja->getStyle($col . EXCEL_FILA_ENCABEZADOS . ':' . $col . $fila)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
}
foreach (range('A', 'N') as $col) {
    $hoja->getColumnDimension($col)->setAutoSize(true);
}
foreach (['H' => 60, 'J' => 40] as $col => $ancho) {
    $hoja->getColumnDimension($col)->setAutoSize(false)->setWidth($ancho);
    $hoja->getStyle($col . $inicioDatos . ':' . $col . $fila)->getAlignment()->setWrapText(true);
}
$hoja->getStyle('A' . $inicioDatos . ':N' . $fila)->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
$hoja->setAutoFilter('A' . EXCEL_FILA_ENCABEZADOS . ':N' . max($inicioDatos, $fila - 1));
$hoja->freezePane('C' . $inicioDatos);

$objWriter = new Xlsx($objSpreadsheet);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="mercado_por_colegio_eureka_' . preg_replace('/[^A-Za-z0-9]+/', '_', $periodo['periodo']) . '_' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: max-age=0');
header('Expires: 0');
header('Pragma: public');
$objWriter->save('php://output');
