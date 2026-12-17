<?php
// No se muestran errores en la salida: cualquier aviso (p. ej. "Deprecated" con PHP 8.5) quedaba escrito dentro del
// .xlsx y Excel no lo abría (2026-11-10). Los errores siguen yendo al log de PHP.
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);
ob_start();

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
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Letra de la columna siguiente ("Z" → "AA"), sin incrementar strings (obsoleto en PHP 8.5). */
function excel_col_siguiente($col) {
	return Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($col) + 1);
}

require_once("../php/aut.php");
include("../conexion/bdd.php");
require_once("../includes/excel_formato.php");

$objSpreadsheet = new Spreadsheet();
$objSpreadsheet->getProperties()->setCreator("Ing. Alejandro Rangel");
$objSpreadsheet->getProperties()->setTitle("Presupuesto en excel");
// Se usa la hoja que ya trae new Spreadsheet(): antes se creaba otra con createSheet(0) y la original
// quedaba vacía al final del libro con el nombre "Worksheet" (2026-11-10).
$objSpreadsheet->setActiveSheetIndex(0);
$objSpreadsheet->getActiveSheet()->setTitle("Presupuesto en excel");
$objSpreadsheet->getActiveSheet()->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$objSpreadsheet->getActiveSheet()->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
$objSpreadsheet->getActiveSheet()->getPageSetup()->setFitToPage(true);
$objSpreadsheet->getActiveSheet()->getPageSetup()->setFitToWidth(1);
$objSpreadsheet->getActiveSheet()->getPageSetup()->setFitToHeight(0);


$estilo_centrar = [
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
    ]
];

$estilo_negrita = array(
    'font' => array(
        'bold' => true
    )
);

$estilo_fuente = array(
    'font' => array(
        'size' => 8.5
    )
);

$estilo_borde = [
    'borders' => [
        'top' => ['style' => Border::BORDER_THIN],
        'right' => ['style' => Border::BORDER_THIN],
        'bottom' => ['style' => Border::BORDER_THIN],
        'left' => ['style' => Border::BORDER_THIN],
    ]

    
];

$estilo_borde = [
    'borders' => [
        'top' => ['style' => Border::BORDER_THIN],
        'right' => ['style' => Border::BORDER_THIN],
        'bottom' => ['style' => Border::BORDER_THIN],
        'left' => ['style' => Border::BORDER_THIN],
    ]

    
];

$estilo_derecha = [
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_RIGHT,
    ],
];






	$sql_cole="SELECT colegio, cod_zona, sub_zona, responsable FROM colegios WHERE id='".$_GET["cole"]."'";

	$req_cole = $bdd->prepare($sql_cole);
	$req_cole->execute();
	$cole = $req_cole->fetch();

	$sql_zona="SELECT zona FROM zonas WHERE codigo='".$cole["cod_zona"]."'";

	$req_zona = $bdd->prepare($sql_zona);
	$req_zona->execute();
	$zona = $req_zona->fetch();


	$sql = "SELECT nombres, apellidos, tipo FROM usuarios WHERE cod_zona='".$cole["cod_zona"]."'";

	$req = $bdd->prepare($sql);
	$req->execute();
	$usuario = $req->fetch();

	$nombre_completo=$usuario["nombres"]." ".$usuario["apellidos"];

	require_once(__DIR__ . "/../includes/sobrecosto_canal.php");
	sobrecosto_asegurar_columna($bdd);
	$sql_rec = "SELECT  fecha, observaciones, id_canal, id_canal2 FROM recursos WHERE id_periodo='".$_GET["periodo"]."' AND id_colegio='".$_GET["cole"]."'";

	$req_rec = $bdd->prepare($sql_rec);
	$req_rec->execute();
	$recurso = $req_rec->fetch();

	$req_periodo_ia = $bdd->prepare("SELECT periodo FROM periodos WHERE id=?");
	$req_periodo_ia->execute([$_GET['periodo']]);
	$periodo_label_excel = $req_periodo_ia->fetch()['periodo'] ?? '';
	$mostrar_ia = ($periodo_label_excel ?: 0) >= 2027 && $_SESSION['tipo'] == 1;

	$sql_costo_ia = "SELECT mt.id AS id_modelo_tokens, COALESCE(mt.valor_entrada * mt.tokens_entrada + mt.valor_salida * mt.tokens_salida, 0) AS costo_ia, mt.costo_almacenamiento
	                  FROM ia_modelos m
	                  JOIN ia_modelo_tokens mt ON mt.id_modelo = m.id
	                  WHERE m.activo = 1
	                  ORDER BY mt.id DESC LIMIT 1";
	$modelo_activo = $bdd->query($sql_costo_ia)->fetch();
	$costo_ia = $modelo_activo['costo_ia'] ?? 0;

	try { $bdd->exec("ALTER TABLE ia_trm ADD COLUMN id_periodo INT NULL"); } catch (Exception $e) {}
	$req_trm = $bdd->prepare("SELECT trm FROM ia_trm WHERE id_periodo = ? ORDER BY fecha DESC, id DESC LIMIT 1");
	$req_trm->execute([$_GET['periodo']]);
	$trm_row = $req_trm->fetch() ?: $bdd->query("SELECT trm FROM ia_trm ORDER BY fecha DESC, id DESC LIMIT 1")->fetch();
	$trm_actual = $trm_row['trm'] ?? 0;
	$costo_ia_cop = $costo_ia * $trm_actual;

	$req_cant_profes = $bdd->prepare("SELECT COUNT(*) AS total FROM trabajadores_colegios WHERE id_colegio=? AND cargo=6 AND activo=1");
	$req_cant_profes->execute([$_GET['cole']]);
	$cantidad_profesores = $req_cant_profes->fetch()['total'];

	// Si ya se guardó una cantidad manual para este colegio+periodo, esa reemplaza
	// el conteo automático de trabajadores_colegios.
	try { $bdd->exec("CREATE TABLE IF NOT EXISTS ia_profesores_colegio (id INT AUTO_INCREMENT PRIMARY KEY, id_colegio INT NOT NULL, id_periodo INT NOT NULL, cantidad_profesores INT NOT NULL, UNIQUE KEY uniq_colegio_periodo (id_colegio, id_periodo))"); } catch (Exception $e) {}
	$req_profes_manual = $bdd->prepare("SELECT cantidad_profesores FROM ia_profesores_colegio WHERE id_colegio=? AND id_periodo=?");
	$req_profes_manual->execute([$_GET['cole'], $_GET['periodo']]);
	$profes_manual = $req_profes_manual->fetch();
	if ($profes_manual) {
		$cantidad_profesores = (int)$profes_manual['cantidad_profesores'];
	}

	$req_interacciones = $bdd->prepare("SELECT interacciones FROM ia_presupuestos WHERE id_modelo_tokens=? AND id_periodo=? ORDER BY id DESC LIMIT 1");
	$req_interacciones->execute([$modelo_activo['id_modelo_tokens'] ?? 0, $_GET['periodo']]);
	$interacciones = $req_interacciones->fetch()['interacciones'] ?? 0;

	$costo_ia_semanal = $costo_ia_cop * $interacciones * $cantidad_profesores;
	$costo_almacenamiento_anual = $modelo_activo['costo_almacenamiento'] ?? 0;
	$costo_almacenamiento_semanal = $costo_almacenamiento_anual / 53;

	$costo_semanal = $costo_ia_semanal + $costo_almacenamiento_semanal;
	$costo_anual = ($costo_ia_semanal * 53) + $costo_almacenamiento_anual;



//~ Ingreo de datos en la hojda de excel



$objSpreadsheet->getActiveSheet()->getStyle('B5')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('B5')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('A5')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('A6')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('A5')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('A6')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('E4')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('E4')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('E5')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('E5')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('E6')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('E6')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('A10:L10')->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('A9:L9')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('A10:L10')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('F11:J11')->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('F11:J11')->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->SetCellValue("C5", "          ");
$objSpreadsheet->getActiveSheet()->SetCellValue("E6", "          ");
$objSpreadsheet->getActiveSheet()->SetCellValue("F4", "                 ");
$objSpreadsheet->getActiveSheet()->SetCellValue("K4", "                 ");
$objSpreadsheet->getActiveSheet()->SetCellValue("L4", "                 ");


$sql_periodo="SELECT id, periodo FROM periodos WHERE id='".$_GET['periodo']."' ";

$req_periodo = $bdd->prepare($sql_periodo);
$req_periodo->execute();
$gp_periodo = $req_periodo->fetch();

if ($usuario['tipo']!=6) {
	list($empresa,$n_zona) = explode("/", $zona["zona"]);
	$objSpreadsheet->getActiveSheet()->SetCellValue("D4", "Empresa:");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E4", "$empresa");
	$objSpreadsheet->getActiveSheet()->SetCellValue("D5", "Zona:");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E5", "$n_zona");
	$objSpreadsheet->getActiveSheet()->SetCellValue("D6", "Periodo:");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E6", "$gp_periodo[periodo]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("A6", "Asesor: $nombre_completo");
	//$objSpreadsheet->getActiveSheet()->SetCellValue("B6", "$nombre_completo");
}else{

	$sql_sz="SELECT sub_zona FROM sub_zonas WHERE id='".$cole["sub_zona"]."'";
    $req_sz = $bdd->prepare($sql_sz);
    $req_sz->execute();
    $sub_zona = $req_sz->fetch();

    $objSpreadsheet->getActiveSheet()->SetCellValue("D4", "Empresa:");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E4", "$zona[zona]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("D5", "Zona:");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E5", "$sub_zona[sub_zona]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("D5", "Periodo:");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E5", "$gp_periodo[periodo]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("A6", "Asesor: $cole[responsable]");
	//$objSpreadsheet->getActiveSheet()->SetCellValue("B6", "$cole[responsable]");

}

//$objSpreadsheet->getActiveSheet()->mergeCells('B5:C5');
//$objSpreadsheet->getActiveSheet()->mergeCells('B6:C6');
$objSpreadsheet->getActiveSheet()->SetCellValue("A5", "$cole[colegio]");
//$objSpreadsheet->getActiveSheet()->SetCellValue("B5", "$cole[colegio]");

$objSpreadsheet->getActiveSheet()->mergeCells('G5:H5');
$objSpreadsheet->getActiveSheet()->mergeCells('G6:H6');
$objSpreadsheet->getActiveSheet()->mergeCells('G7:H7');
$objSpreadsheet->getActiveSheet()->mergeCells('G8:H8');
$objSpreadsheet->getActiveSheet()->mergeCells('G9:H9');
$objSpreadsheet->getActiveSheet()->mergeCells('J9:K9');




$sql_descuento =  "SELECT avg(descuento_d) as descuento_pactado FROM presupuestos p WHERE p.id_colegio='".$_GET["cole"]."' AND p.id_periodo='".$_GET["periodo"]."' AND p.definido='1' ";

$req_descuento = $bdd->prepare($sql_descuento);
$req_descuento->execute();
$descuento = $req_descuento->fetch();

if ($descuento["descuento_pactado"] == 0.0000) {
	
	$sql_descuento =  "SELECT avg(descuento) as descuento_pactado FROM presupuestos p WHERE p.id_colegio='".$_GET["cole"]."' AND p.id_periodo='".$_GET["periodo"]."' AND p.definido='1' ";

	$req_descuento = $bdd->prepare($sql_descuento);
	$req_descuento->execute();
	$descuento = $req_descuento->fetch();
}

$descuento_pactado= round($descuento["descuento_pactado"] * 100);


$objSpreadsheet->getActiveSheet()->mergeCells('A10:A11');
$objSpreadsheet->getActiveSheet()->mergeCells('B10:B11');
$objSpreadsheet->getActiveSheet()->mergeCells('C10:C11');
$objSpreadsheet->getActiveSheet()->mergeCells('D10:D11');
$objSpreadsheet->getActiveSheet()->mergeCells('E10:E11');
$objSpreadsheet->getActiveSheet()->mergeCells('F10:J10');
$objSpreadsheet->getActiveSheet()->mergeCells('K10:K11');
$objSpreadsheet->getActiveSheet()->mergeCells('L10:L11');

$objSpreadsheet->getActiveSheet()->getStyle('E10')->applyFromArray($estilo_centrar);

$objSpreadsheet->getActiveSheet()->getStyle('A10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('B10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('C10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('D10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('E10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('F10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('G10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('H10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('I10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('J10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('K10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('L10')->applyFromArray($estilo_borde);
//$objSpreadsheet->getActiveSheet()->getStyle('N10')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('F11')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('G11')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('H11')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('I11')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('J11')->applyFromArray($estilo_borde);

$objSpreadsheet->getActiveSheet()->SetCellValue("A10", "TITULO");
$objSpreadsheet->getActiveSheet()->SetCellValue("B10", "GRADO");
$objSpreadsheet->getActiveSheet()->SetCellValue("C10", "ALUMNOS");
$objSpreadsheet->getActiveSheet()->SetCellValue("D10", "% COMPRADORES");
$objSpreadsheet->getActiveSheet()->SetCellValue("F10", "VENTA");
$objSpreadsheet->getActiveSheet()->SetCellValue("E10", "COMPRADORES ACTIVOS");

$objSpreadsheet->getActiveSheet()->SetCellValue("K10", "PRECIO VENTA PADRE");
$objSpreadsheet->getActiveSheet()->SetCellValue("L10", "VENTA REAL");
//$objSpreadsheet->getActiveSheet()->SetCellValue("N10", "DIFEREN \n CIA");


$sql_periodo="SELECT id FROM periodos ORDER BY id DESC";

$req_periodo = $bdd->prepare($sql_periodo);
$req_periodo->execute();
$gp_periodo = $req_periodo->fetch();



	$sql = "SELECT l.libro, l.id_grado, l.id_materia, g.grado, m.materia, p.precio,p.tasa_compra,p.descuento, p.tasa_compra_d, p.descuento_d, p.precio_venta_final, p.id_libro, p.cod_area, p.uni_vr FROM libros l JOIN presupuestos p ON l.id=p.id_libro JOIN grados g ON l.id_grado=g.id JOIN materias m ON m.id=l.id_materia WHERE p.id_periodo='".$_GET["periodo"]."' AND p.definido='1' AND p.id_colegio='".$_GET["cole"]."'";
	$req = $bdd->prepare($sql);
	$req->execute();
	$adopciones = $req->fetchAll();

	if (empty($adopciones) ) {
 		echo "<script>alert('Aun no hay adopciones en este colegio');window.location='../reporte_adopcion.php'</script>";
 	}else {

	// ── Pre-fetch para eliminar N+1 ──────────────────────────────────
	$ao_map_adop = [];
	$ao_materia_adop = [];
	// Solo áreas con código (2026-12-07): hay áreas objetivas con código vacío y curso asignado, y los libros normales
	// tienen cod_area vacío; sin este filtro todos caían en el curso de esa área (p. ej. todos en "2 (Segundo)").
	$req_ao_adop = $bdd->prepare("SELECT codigo, id_grado_otro, id_materia FROM areas_objetivas WHERE id_colegio=? AND id_periodo=? AND codigo <> ''");
	$req_ao_adop->execute([$_GET["cole"], $_GET["periodo"]]);
	foreach ($req_ao_adop->fetchAll(PDO::FETCH_ASSOC) as $row) {
	    $ao_map_adop[$row['codigo']] = (int)$row['id_grado_otro'];
	    $ao_materia_adop[$row['codigo']] = (int)$row['id_materia'];
	}

	// Orden (2026-11-23): por curso; en cada curso los libros particulares alfabético y luego el plan lector alfabético (includes/plan_lector.php).
	require_once(__DIR__ . "/../includes/plan_lector.php");
	usort($adopciones, function ($a, $b) use ($ao_map_adop, $ao_materia_adop) {
	    $k = function ($r) use ($ao_map_adop, $ao_materia_adop) {
	        $go = $ao_map_adop[$r["cod_area"]] ?? 0;
	        $plan = (int)$r["id_materia"] === MATERIA_PLAN_LECTOR || ($ao_materia_adop[$r["cod_area"]] ?? 0) === MATERIA_PLAN_LECTOR;
	        return ['plan' => $plan, 'grado' => $go ?: (int)$r["id_grado"], 'titulo' => $r["libro"]];
	    };
	    return plan_lector_comparar($k($a), $k($b));
	});

	$gp_map_adop = [];
	$req_gp_adop = $bdd->prepare("SELECT id_grado, SUM(alumnos) as alumnos FROM grados_paralelos WHERE id_colegio=? AND id_periodo=? AND alumnos > 0 GROUP BY id_grado");
	$req_gp_adop->execute([$_GET["cole"], $_GET["periodo"]]);
	foreach ($req_gp_adop->fetchAll(PDO::FETCH_ASSOC) as $row)
	    $gp_map_adop[$row['id_grado']] = (int)$row['alumnos'];

	$grados_map_adop = [];
	foreach ($bdd->query("SELECT id, grado FROM grados")->fetchAll(PDO::FETCH_ASSOC) as $row)
	    $grados_map_adop[$row['id']] = $row['grado'];
	// ── Fin pre-fetch ─────────────────────────────────────────────────

$conta=12;

foreach($adopciones as $adopcion) {

	$grado_otro_id = $ao_map_adop[$adopcion["cod_area"]] ?? 0;
	$go = ['id_grado_otro' => $grado_otro_id];

	if ($grado_otro_id == 0) {
	    $gp = ['alumnos' => $gp_map_adop[$adopcion["id_grado"]] ?? 0];
	} else {
	    $gp = ['alumnos' => $gp_map_adop[$grado_otro_id] ?? 0];
	}

   

    if ($adopcion["tasa_compra_d"] !=0.00) {
    	 $tasa_compra=$adopcion["tasa_compra_d"] * 100;
    	  $comp_activos=$gp["alumnos"] * $adopcion["tasa_compra_d"];
    }else{
    	 $tasa_compra=$adopcion["tasa_compra"] * 100;
    	  $comp_activos=$gp["alumnos"] * $adopcion["tasa_compra"];
    }
   
   
    $comp_activos=floor($comp_activos);
    if ($adopcion["descuento_d"] !=0.0000) {
    	$descuento=$adopcion["descuento_d"] * 100;
    	$precio_fact=$adopcion["precio"] - ($adopcion["precio"] * $adopcion["descuento_d"]);
    }else{
    	 $descuento=$adopcion["descuento"] * 100;
    	 $precio_fact=$adopcion["precio"] - ($adopcion["precio"] * $adopcion["descuento"]);
    }
   
    $venta_bruta=$adopcion["precio"] * $comp_activos;
  
    $venta_estimada=$precio_fact * $comp_activos;
    $venta_real= $precio_fact * $adopcion["uni_vr"];
    //$diferencia=$venta_real - $venta_estimada;

    $objSpreadsheet->getActiveSheet()->getStyle('A'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('C'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('D'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('E'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('F'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('G'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('H'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('I'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('J'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('K'.$conta)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('L'.$conta)->applyFromArray($estilo_borde);
	//$objSpreadsheet->getActiveSheet()->getStyle('N'.$conta)->applyFromArray($estilo_borde);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "$adopcion[libro]");

	if (($go['id_grado_otro'] ?? null) == 0) {

		$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "$adopcion[grado]");
		if ($adopcion["id_grado"] < 4) {
			$p_pre[]=$tasa_compra;
		}elseif ($adopcion["id_grado"] > 3 && $adopcion["id_grado"] < 9) {
			$p_pri[]=$tasa_compra;
		}else {
			$p_sec[]=$tasa_compra;
		}
		if ($adopcion["id_grado"] ==4){

			$t_alumnos_g4[]=$gp["alumnos"];
			$t_compradores_g4[]=$comp_activos;
			$t_descuento_g4[]=$descuento;
			$t_venta_bruta_g4[]=$venta_bruta;
			$t_precio_fact_g4[]=$precio_fact;
			$t_venta_estimada_g4[]=$venta_estimada;
			$t_venta_real_g4[]=$venta_real;

		}
		if ($adopcion["id_grado"] ==5){
			$t_alumnos_g5[]=$gp["alumnos"];
			$t_compradores_g5[]=$comp_activos;
			$t_descuento_g5[]=$descuento;
			$t_venta_bruta_g5[]=$venta_bruta;
			$t_precio_fact_g5[]=$precio_fact;
			$t_venta_estimada_g5[]=$venta_estimada;
			$t_venta_real_g5[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==6){
			$t_alumnos_g6[]=$gp["alumnos"];
			$t_compradores_g6[]=$comp_activos;
			$t_descuento_g6[]=$descuento;
			$t_venta_bruta_g6[]=$venta_bruta;
			$t_precio_fact_g6[]=$precio_fact;
			$t_venta_estimada_g6[]=$venta_estimada;
			$t_venta_real_g6[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==7){
			$t_alumnos_g7[]=$gp["alumnos"];
			$t_compradores_g7[]=$comp_activos;
			$t_descuento_g7[]=$descuento;
			$t_venta_bruta_g7[]=$venta_bruta;
			$t_precio_fact_g7[]=$precio_fact;
			$t_venta_estimada_g7[]=$venta_estimada;
			$t_venta_real_g7[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==8){
			$t_alumnos_g8[]=$gp["alumnos"];
			$t_compradores_g8[]=$comp_activos;
			$t_descuento_g8[]=$descuento;
			$t_venta_bruta_g8[]=$venta_bruta;
			$t_precio_fact_g8[]=$precio_fact;
			$t_venta_estimada_g8[]=$venta_estimada;
			$t_venta_real_g8[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==9){
			$t_alumnos_g9[]=$gp["alumnos"];
			$t_compradores_g9[]=$comp_activos;
			$t_descuento_g9[]=$descuento;
			$t_venta_bruta_g9[]=$venta_bruta;
			$t_precio_fact_g9[]=$precio_fact;
			$t_venta_estimada_g9[]=$venta_estimada;
			$t_venta_real_g9[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==10){
			$t_alumnos_g10[]=$gp["alumnos"];
			$t_compradores_g10[]=$comp_activos;
			$t_descuento_g10[]=$descuento;
			$t_venta_bruta_g10[]=$venta_bruta;
			$t_precio_fact_g10[]=$precio_fact;
			$t_venta_estimada_g10[]=$venta_estimada;
			$t_venta_real_g10[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==11){
			$t_alumnos_g11[]=$gp["alumnos"];
			$t_compradores_g11[]=$comp_activos;
			$t_descuento_g11[]=$descuento;
			$t_venta_bruta_g11[]=$venta_bruta;
			$t_precio_fact_g11[]=$precio_fact;
			$t_venta_estimada_g11[]=$venta_estimada;
			$t_venta_real_g11[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==12){
			$t_alumnos_g12[]=$gp["alumnos"];
			$t_compradores_g12[]=$comp_activos;
			$t_descuento_g12[]=$descuento;
			$t_venta_bruta_g12[]=$venta_bruta;
			$t_precio_fact_g12[]=$precio_fact;
			$t_venta_estimada_g12[]=$venta_estimada;
			$t_venta_real_g12[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==13){
			$t_alumnos_g13[]=$gp["alumnos"];
			$t_compradores_g13[]=$comp_activos;
			$t_descuento_g13[]=$descuento;
			$t_venta_bruta_g13[]=$venta_bruta;
			$t_precio_fact_g13[]=$precio_fact;
			$t_venta_estimada_g13[]=$venta_estimada;
			$t_venta_real_g13[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==14){
			$t_alumnos_g14[]=$gp["alumnos"];
			$t_compradores_g14[]=$comp_activos;
			$t_descuento_g14[]=$descuento;
			$t_venta_bruta_g14[]=$venta_bruta;
			$t_precio_fact_g14[]=$precio_fact;
			$t_venta_estimada_g14[]=$venta_estimada;
			$t_venta_real_g14[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==1){
			$t_alumnos_g1[]=$gp["alumnos"];
			$t_compradores_g1[]=$comp_activos;
			$t_descuento_g1[]=$descuento;
			$t_venta_bruta_g1[]=$venta_bruta;
			$t_precio_fact_g1[]=$precio_fact;
			$t_venta_estimada_g1[]=$venta_estimada;
			$t_venta_real_g1[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==2){
			$t_alumnos_g2[]=$gp["alumnos"];
			$t_compradores_g2[]=$comp_activos;
			$t_descuento_g2[]=$descuento;
			$t_venta_bruta_g2[]=$venta_bruta;
			$t_precio_fact_g2[]=$precio_fact;
			$t_venta_estimada_g2[]=$venta_estimada;
			$t_venta_real_g2[]=$venta_real;
		}

		if ($adopcion["id_grado"] ==3){
			$t_alumnos_g3[]=$gp["alumnos"];
			$t_compradores_g3[]=$comp_activos;
			$t_descuento_g3[]=$descuento;
			$t_venta_bruta_g3[]=$venta_bruta;
			$t_precio_fact_g3[]=$precio_fact;
			$t_venta_estimada_g3[]=$venta_estimada;
			$t_venta_real_g3[]=$venta_real;
		}

	}else{

		$go1 = ['grado' => $grados_map_adop[$go["id_grado_otro"]] ?? ''];

		$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", $go1["grado"]);
		if ($go["id_grado_otro"] < 4) {
			$p_pre[]=$tasa_compra;
		}elseif ($go["id_grado_otro"] > 3 && $go["id_grado_otro"] < 9) {
			$p_pri[]=$tasa_compra;
		}else {
			$p_sec[]=$tasa_compra;
		}

		if ($go["id_grado_otro"] ==4){

			$t_alumnos_g4[]=$gp["alumnos"];
			$t_compradores_g4[]=$comp_activos;
			$t_descuento_g4[]=$descuento;
			$t_precio_fact_g4[]=$precio_fact;
			$t_venta_bruta_g4[]=$venta_bruta;
			$t_venta_estimada_g4[]=$venta_estimada;
			$t_venta_real_g4[]=$venta_real;

		}
		if ($go["id_grado_otro"] ==5){
			$t_alumnos_g5[]=$gp["alumnos"];
			$t_compradores_g5[]=$comp_activos;
			$t_descuento_g5[]=$descuento;
			$t_venta_bruta_g5[]=$venta_bruta;
			$t_precio_fact_g5[]=$precio_fact;
			$t_venta_estimada_g5[]=$venta_estimada;
			$t_venta_real_g5[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==6){
			$t_alumnos_g6[]=$gp["alumnos"];
			$t_compradores_g6[]=$comp_activos;
			$t_descuento_g6[]=$descuento;
			$t_venta_bruta_g6[]=$venta_bruta;
			$t_precio_fact_g6[]=$precio_fact;
			$t_venta_estimada_g6[]=$venta_estimada;
			$t_venta_real_g6[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==7){
			$t_alumnos_g7[]=$gp["alumnos"];
			$t_compradores_g7[]=$comp_activos;
			$t_descuento_g7[]=$descuento;
			$t_venta_bruta_g7[]=$venta_bruta;
			$t_precio_fact_g7[]=$precio_fact;
			$t_venta_estimada_g7[]=$venta_estimada;
			$t_venta_real_g7[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==8){
			$t_alumnos_g8[]=$gp["alumnos"];
			$t_compradores_g8[]=$comp_activos;
			$t_descuento_g8[]=$descuento;
			$t_venta_bruta_g8[]=$venta_bruta;
			$t_precio_fact_g8[]=$precio_fact;
			$t_venta_estimada_g8[]=$venta_estimada;
			$t_venta_real_g8[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==9){
			$t_alumnos_g9[]=$gp["alumnos"];
			$t_compradores_g9[]=$comp_activos;
			$t_descuento_g9[]=$descuento;
			$t_venta_bruta_g9[]=$venta_bruta;
			$t_precio_fact_g9[]=$precio_fact;
			$t_venta_estimada_g9[]=$venta_estimada;
			$t_venta_real_g9[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==10){
			$t_alumnos_g10[]=$gp["alumnos"];
			$t_compradores_g10[]=$comp_activos;
			$t_descuento_g10[]=$descuento;
			$t_venta_bruta_g10[]=$venta_bruta;
			$t_precio_fact_g10[]=$precio_fact;
			$t_venta_estimada_g10[]=$venta_estimada;
			$t_venta_real_g10[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==11){
			$t_alumnos_g11[]=$gp["alumnos"];
			$t_compradores_g11[]=$comp_activos;
			$t_descuento_g11[]=$descuento;
			$t_venta_bruta_g11[]=$venta_bruta;
			$t_precio_fact_g11[]=$precio_fact;
			$t_venta_estimada_g11[]=$venta_estimada;
			$t_venta_real_g11[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==12){
			$t_alumnos_g12[]=$gp["alumnos"];
			$t_compradores_g12[]=$comp_activos;
			$t_descuento_g12[]=$descuento;
			$t_venta_bruta_g12[]=$venta_bruta;
			$t_precio_fact_g12[]=$precio_fact;
			$t_venta_estimada_g12[]=$venta_estimada;
			$t_venta_real_g12[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==13){
			$t_alumnos_g13[]=$gp["alumnos"];
			$t_compradores_g13[]=$comp_activos;
			$t_descuento_g13[]=$descuento;
			$t_venta_bruta_g13[]=$venta_bruta;
			$t_precio_fact_g13[]=$precio_fact;
			$t_venta_estimada_g13[]=$venta_estimada;
			$t_venta_real_g13[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==14){
			$t_alumnos_g14[]=$gp["alumnos"];
			$t_compradores_g14[]=$comp_activos;
			$t_descuento_g14[]=$descuento;
			$t_venta_bruta_g14[]=$venta_bruta;
			$t_precio_fact_g14[]=$precio_fact;
			$t_venta_estimada_g14[]=$venta_estimada;
			$t_venta_real_g14[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==1){
			$t_alumnos_g1[]=$gp["alumnos"];
			$t_compradores_g1[]=$comp_activos;
			$t_descuento_g1[]=$descuento;
			$t_venta_bruta_g1[]=$venta_bruta;
			$t_precio_fact_g1[]=$precio_fact;
			$t_venta_estimada_g1[]=$venta_estimada;
			$t_venta_real_g1[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==2){
			$t_alumnos_g2[]=$gp["alumnos"];
			$t_compradores_g2[]=$comp_activos;
			$t_descuento_g2[]=$descuento;
			$t_venta_bruta_g2[]=$venta_bruta;
			$t_precio_fact_g2[]=$precio_fact;
			$t_venta_estimada_g2[]=$venta_estimada;
			$t_venta_real_g2[]=$venta_real;
		}

		if ($go["id_grado_otro"] ==3){
			$t_alumnos_g3[]=$gp["alumnos"];
			$t_compradores_g3[]=$comp_activos;
			$t_descuento_g3[]=$descuento;
			$t_venta_bruta_g3[]=$venta_bruta;
			$t_precio_fact_g3[]=$precio_fact;
			$t_venta_estimada_g3[]=$venta_estimada;
			$t_venta_real_g3[]=$venta_real;
		}
	}


	
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$gp[alumnos]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta", "$tasa_compra");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$comp_activos");
	$objSpreadsheet->getActiveSheet()->SetCellValue("F$conta", "$adopcion[precio]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$descuento");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$venta_bruta");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$precio_fact");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$venta_estimada");
	$objSpreadsheet->getActiveSheet()->SetCellValue("K$conta", "$adopcion[precio_venta_final]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$venta_real");
	//$objSpreadsheet->getActiveSheet()->SetCellValue("N$conta", "$$diferencia1");*/

	$objSpreadsheet->getActiveSheet()->getStyle('F'.$conta)->applyFromArray($estilo_derecha);
	$objSpreadsheet->getActiveSheet()->getStyle('H'.$conta)->applyFromArray($estilo_derecha);
	$objSpreadsheet->getActiveSheet()->getStyle('I'.$conta)->applyFromArray($estilo_derecha);
	$objSpreadsheet->getActiveSheet()->getStyle('J'.$conta)->applyFromArray($estilo_derecha);
	$objSpreadsheet->getActiveSheet()->getStyle('L'.$conta)->applyFromArray($estilo_derecha);


	$conta++;
	$t_alumnos[]=$gp["alumnos"];
	$t_compradores[]=$comp_activos;
	$t_venta_bruta[]=$venta_bruta;
	$t_venta_estimada[]=$venta_estimada;
	$t_venta_real[]=$venta_real;
	
}
if (isset($p_pre)) {
	$p_pre=array_sum($p_pre)/count($p_pre);
}else {
	$p_pre=0;
}
if (isset($p_pri)) {
	$p_pri=array_sum($p_pri)/count($p_pri);
}else{
	$p_pri=0;
}
if (isset($p_sec)) {
	$p_sec=array_sum($p_sec)/count($p_sec);
}else{
	$p_sec=0;
}

  
$objSpreadsheet->getActiveSheet()->SetCellValue("F11", "PVP");
$objSpreadsheet->getActiveSheet()->SetCellValue("G11", "DESCUENTO %");
$objSpreadsheet->getActiveSheet()->SetCellValue("H11", "VENTA BRUTA");
$objSpreadsheet->getActiveSheet()->SetCellValue("I11", "PRECIO FACTURACIÓN");
$objSpreadsheet->getActiveSheet()->SetCellValue("J11", "VENTA ESTIMADA");

$sql_conse =  "SELECT conse, year FROM presupuestos p WHERE p.id_colegio='".$_GET["cole"]."' AND p.id_periodo='".$_GET["periodo"]."' AND p.definido='1' ";

$req_conse = $bdd->prepare($sql_conse);
$req_conse->execute();
$conse = $req_conse->fetch();

$conse_f =$conse["year"]."-".$conse["conse"];
$objSpreadsheet->getActiveSheet()->SetCellValue("G5", "Potencial compra preescolar %");
$objSpreadsheet->getActiveSheet()->getStyle('I5')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->SetCellValue("I5", "$p_pre");
$objSpreadsheet->getActiveSheet()->SetCellValue("G6", "Potencial compra primaria %");
$objSpreadsheet->getActiveSheet()->getStyle('I6')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->SetCellValue("I6", "$p_pri");
$objSpreadsheet->getActiveSheet()->SetCellValue("G7", "Potencial venta bachillerato %");
$objSpreadsheet->getActiveSheet()->getStyle('I7')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->SetCellValue("I7", "$p_sec");
$objSpreadsheet->getActiveSheet()->SetCellValue("G8", "Promedio descuento %");
$objSpreadsheet->getActiveSheet()->getStyle('I8')->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->SetCellValue("I8", "$descuento_pactado");
if ($mostrar_ia) {
	$objSpreadsheet->getActiveSheet()->SetCellValue("G9", "Costo semanal IA (COP)");
	$objSpreadsheet->getActiveSheet()->getStyle('I9')->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->SetCellValue("I9", "$".number_format($costo_semanal, 2, ",", "."));
	$objSpreadsheet->getActiveSheet()->SetCellValue("J9", "Costo anual IA (COP)");
	$objSpreadsheet->getActiveSheet()->getStyle('L9')->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->SetCellValue("L9", "$".number_format($costo_anual, 2, ",", "."));
}

$t_alumnos=array_sum($t_alumnos);
$t_compradores=array_sum($t_compradores);
$t_venta_bruta=array_sum($t_venta_bruta);
$t_venta_estimada=array_sum($t_venta_estimada);
$t_venta_real=array_sum($t_venta_real);


$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('C'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('D'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('E'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('F'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('G'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('H'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('I'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('J'.$conta)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('K'.$conta)->applyFromArray($estilo_borde);
//$objSpreadsheet->getActiveSheet()->getStyle('L'.$conta)->applyFromArray($estilo_borde);






// Sin alumnos cargados en el periodo la venta estimada es 0: no dividir (antes daba error 500).
$cumplimiento = $t_venta_estimada > 0 ? round($t_venta_real / $t_venta_estimada, 2) : 0;


//totales por grado
if (isset($t_alumnos_g4)) {
	$conta++;
	$t_alumnos_g4=array_sum($t_alumnos_g4);
	$t_compradores_g4=array_sum($t_compradores_g4);
	$t_descuento_g4 = array_sum($t_descuento_g4) / count($t_descuento_g4);
	$t_precio_fact_g4=array_sum($t_precio_fact_g4);
	$t_venta_bruta_g4=array_sum($t_venta_bruta_g4);
	$t_venta_estimada_g4=array_sum($t_venta_estimada_g4);
	$t_venta_real_g4=array_sum($t_venta_real_g4);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "1 (Primero)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g4");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g4");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g4");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g4");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g4");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g4");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g4");

	
}
if (isset($t_alumnos_g5)) {
	$conta++;
	$t_alumnos_g5=array_sum($t_alumnos_g5);
	$t_compradores_g5=array_sum($t_compradores_g5);
	$t_descuento_g5 = array_sum($t_descuento_g5) / count($t_descuento_g5);
	$t_precio_fact_g5=array_sum($t_precio_fact_g5);
	$t_venta_bruta_g5=array_sum($t_venta_bruta_g5);
	$t_venta_estimada_g5=array_sum($t_venta_estimada_g5);
	$t_venta_real_g5=array_sum($t_venta_real_g5);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "2 (Segundo)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g5");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g5");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g5");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g5");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g5");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g5");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g5");

	
}

if (isset($t_alumnos_g6)) {
	$conta++;
	$t_alumnos_g6=array_sum($t_alumnos_g6);
	$t_compradores_g6=array_sum($t_compradores_g6);
	$t_descuento_g6 = array_sum($t_descuento_g6) / count($t_descuento_g6);
	$t_precio_fact_g6=array_sum($t_precio_fact_g6);
	$t_venta_bruta_g6=array_sum($t_venta_bruta_g6);
	$t_venta_estimada_g6=array_sum($t_venta_estimada_g6);
	$t_venta_real_g6=array_sum($t_venta_real_g6);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "3 (Tercero)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g6");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g6");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g6");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g6");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g6");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g6");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g6");

	
}

if (isset($t_alumnos_g7)) {
	$conta++;
	$t_alumnos_g7=array_sum($t_alumnos_g7);
	$t_compradores_g7=array_sum($t_compradores_g7);
	$t_descuento_g7 = array_sum($t_descuento_g7) / count($t_descuento_g7);
	$t_precio_fact_g7=array_sum($t_precio_fact_g7);
	$t_venta_bruta_g7=array_sum($t_venta_bruta_g7);
	$t_venta_estimada_g7=array_sum($t_venta_estimada_g7);
	$t_venta_real_g7=array_sum($t_venta_real_g7);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "4 (Cuarto)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g7");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g7");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g7");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g7");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g7");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g7");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g7");

	
}

if (isset($t_alumnos_g8)) {
	$conta++;
	$t_alumnos_g8=array_sum($t_alumnos_g8);
	$t_compradores_g8=array_sum($t_compradores_g8);
	$t_descuento_g8 = array_sum($t_descuento_g8) / count($t_descuento_g8);
	$t_precio_fact_g8=array_sum($t_precio_fact_g8);
	$t_venta_bruta_g8=array_sum($t_venta_bruta_g8);
	$t_venta_estimada_g8=array_sum($t_venta_estimada_g8);
	$t_venta_real_g8=array_sum($t_venta_real_g8);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "5 (Quinto)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g8");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g8");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g8");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g8");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g8");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g8");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g8");

	
}

if (isset($t_alumnos_g9)) {
	$conta++;
	$t_alumnos_g9=array_sum($t_alumnos_g9);
	$t_compradores_g9=array_sum($t_compradores_g9);
	$t_descuento_g9 = array_sum($t_descuento_g9) / count($t_descuento_g9);
	$t_precio_fact_g9=array_sum($t_precio_fact_g9);
	$t_venta_bruta_g9=array_sum($t_venta_bruta_g9);
	$t_venta_estimada_g9=array_sum($t_venta_estimada_g9);
	$t_venta_real_g9=array_sum($t_venta_real_g9);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "6 (Sexto)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g9");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g9");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g9");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g9");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g9");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g9");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g9");

	
}

if (isset($t_alumnos_g10)) {
	$conta++;
	$t_alumnos_g10=array_sum($t_alumnos_g10);
	$t_compradores_g10=array_sum($t_compradores_g10);
	$t_descuento_g10 = array_sum($t_descuento_g10) / count($t_descuento_g10);
	$t_precio_fact_g10=array_sum($t_precio_fact_g10);
	$t_venta_bruta_g10=array_sum($t_venta_bruta_g10);
	$t_venta_estimada_g10=array_sum($t_venta_estimada_g10);
	$t_venta_real_g10=array_sum($t_venta_real_g10);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "7 (Séptimo)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g10");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g10");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g10");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g10");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g10");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g10");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g10");

	
}

if (isset($t_alumnos_g11)) {
	$conta++;
	$t_alumnos_g11=array_sum($t_alumnos_g11);
	$t_compradores_g11=array_sum($t_compradores_g11);
	$t_descuento_g11 = array_sum($t_descuento_g11) / count($t_descuento_g11);
	$t_precio_fact_g11=array_sum($t_precio_fact_g11);
	$t_venta_bruta_g11=array_sum($t_venta_bruta_g11);
	$t_venta_estimada_g11=array_sum($t_venta_estimada_g11);
	$t_venta_real_g11=array_sum($t_venta_real_g11);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "8 (Octavo)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g11");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g11");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g11");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g11");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g11");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g11");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g11");

	
}

if (isset($t_alumnos_g12)) {
	$conta++;
	$t_alumnos_g12=array_sum($t_alumnos_g12);
	$t_compradores_g12=array_sum($t_compradores_g12);
	$t_descuento_g12 = array_sum($t_descuento_g12) / count($t_descuento_g12);
	$t_precio_fact_g12=array_sum($t_precio_fact_g12);
	$t_venta_bruta_g12=array_sum($t_venta_bruta_g12);
	$t_venta_estimada_g12=array_sum($t_venta_estimada_g12);
	$t_venta_real_g12=array_sum($t_venta_real_g12);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "9 (Noveno)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g12");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g12");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g12");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g12");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g12");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g12");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g12");

	
}

if (isset($t_alumnos_g13)) {
	$conta++;
	$t_alumnos_g13=array_sum($t_alumnos_g13);
	$t_compradores_g13=array_sum($t_compradores_g13);
	$t_descuento_g13 = array_sum($t_descuento_g13) / count($t_descuento_g13);
	$t_precio_fact_g13=array_sum($t_precio_fact_g13);
	$t_venta_bruta_g13=array_sum($t_venta_bruta_g13);
	$t_venta_estimada_g13=array_sum($t_venta_estimada_g13);
	$t_venta_real_g13=array_sum($t_venta_real_g13);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "10 (Décimo)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g13");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g13");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g13");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g13");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g13");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g13");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g13");

	
}

if (isset($t_alumnos_g14)) {
	$conta++;
	$t_alumnos_g14=array_sum($t_alumnos_g14);
	$t_compradores_g14=array_sum($t_compradores_g14);
	$t_descuento_g14 = array_sum($t_descuento_g14) / count($t_descuento_g14);
	$t_precio_fact_g14=array_sum($t_precio_fact_g14);
	$t_venta_bruta_g14=array_sum($t_venta_bruta_g14);
	$t_venta_estimada_g14=array_sum($t_venta_estimada_g14);
	$t_venta_real_g14=array_sum($t_venta_real_g14);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "11 (Once)");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g14");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g14");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g14");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g14");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g14");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g14");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g14");

	
}

if (isset($t_alumnos_g1)) {
	$conta++;
	$t_alumnos_g1=array_sum($t_alumnos_g1);
	$t_compradores_g1=array_sum($t_compradores_g1);
	$t_descuento_g1 = array_sum($t_descuento_g1) / count($t_descuento_g1);
	$t_precio_fact_g1=array_sum($t_precio_fact_g1);
	$t_venta_bruta_g1=array_sum($t_venta_bruta_g1);
	$t_venta_estimada_g1=array_sum($t_venta_estimada_g1);
	$t_venta_real_g1=array_sum($t_venta_real_g1);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "Pre jardín");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g1");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g1");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g1");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g1");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g1");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g1");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g1");

	
}

if (isset($t_alumnos_g2)) {
	$conta++;
	$t_alumnos_g2=array_sum($t_alumnos_g2);
	$t_compradores_g2=array_sum($t_compradores_g2);
	$t_descuento_g2 = array_sum($t_descuento_g2) / count($t_descuento_g2);
	$t_precio_fact_g2=array_sum($t_precio_fact_g2);
	$t_venta_bruta_g2=array_sum($t_venta_bruta_g2);
	$t_venta_estimada_g2=array_sum($t_venta_estimada_g2);
	$t_venta_real_g2=array_sum($t_venta_real_g2);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "Jardín");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g2");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g2");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g2");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g2");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g2");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g2");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g2");
	
}

if (isset($t_alumnos_g3)) {
	$conta++;
	$t_alumnos_g3=array_sum($t_alumnos_g3);
	$t_compradores_g3=array_sum($t_compradores_g3);
	$t_descuento_g3 = array_sum($t_descuento_g3) / count($t_descuento_g3);
	$t_precio_fact_g3=array_sum($t_precio_fact_g3);
	$t_venta_bruta_g3=array_sum($t_venta_bruta_g3);
	$t_venta_estimada_g3=array_sum($t_venta_estimada_g3);
	$t_venta_real_g3=array_sum($t_venta_real_g3);

	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL GRADO");
	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", "Transición");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos_g3");
	$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores_g3");
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta", "$t_descuento_g3");
	$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta_g3");
	$objSpreadsheet->getActiveSheet()->SetCellValue("I$conta", "$t_precio_fact_g3");
	$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada_g3");
	$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real_g3");

	
}


// Precio del paquete en "PRECIO VENTA PADRE" (columna K) de cada fila TOTAL GRADO cuyo curso tenga
// paquete configurado (pedido por la usuaria 2026-12-17). Un curso puede tener 2 paquetes: con uno
// va el precio como número; con dos, ambos precios como texto.
// Colegio mixto (Tipo de adopción "Ambos"): para no mezclar paquete y libros sueltos, TOTAL GRADO
// lleva la suma del precio venta padre de todos los libros del curso y debajo va una fila
// TOTAL PAQUETE por cada paquete del curso, con su precio.
require_once(__DIR__ . "/../includes/paquetes_colegio.php");
crear_tablas_paquetes($bdd);
$req_paq_grado = $bdd->prepare("SELECT id_grado, numero, precio_final FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=? ORDER BY id_grado ASC, numero ASC");
$req_paq_grado->execute([$_GET["cole"], $_GET["periodo"]]);
$precios_paq_grado = []; // id_grado => [precios]
foreach ($req_paq_grado->fetchAll(PDO::FETCH_ASSOC) as $pq) $precios_paq_grado[(int)$pq['id_grado']][] = (float)$pq['precio_final'];
// Mismas etiquetas de curso que escriben arriba las filas TOTAL GRADO ($t_..._gN => id_grado N).
$id_grado_total = ['Pre jardín' => 1, 'Jardín' => 2, 'Transición' => 3, '1 (Primero)' => 4, '2 (Segundo)' => 5, '3 (Tercero)' => 6,
	'4 (Cuarto)' => 7, '5 (Quinto)' => 8, '6 (Sexto)' => 9, '7 (Séptimo)' => 10, '8 (Octavo)' => 11, '9 (Noveno)' => 12,
	'10 (Décimo)' => 13, '11 (Once)' => 14];
$adop_mixta = tipo_adop_guardado($bdd, $_GET["cole"], $_GET["periodo"]) === 3;
// Suma de precio venta padre por curso (mismo curso que usan los totales: el del área objetiva si lo tiene).
$sueltos_grado = [];
if ($adop_mixta) {
	foreach ($adopciones as $ad) {
		$id_g = ($ao_map_adop[$ad["cod_area"]] ?? 0) ?: (int)$ad["id_grado"];
		$sueltos_grado[$id_g] = ($sueltos_grado[$id_g] ?? 0) + (float)$ad["precio_venta_final"];
	}
}
if ($precios_paq_grado) {
	$fin_tg = $conta;
	for ($fila_tg = 12; $fila_tg <= $fin_tg; $fila_tg++) {
		if ($objSpreadsheet->getActiveSheet()->getCell("A$fila_tg")->getValue() !== 'TOTAL GRADO') continue;
		$etiqueta_tg = (string)$objSpreadsheet->getActiveSheet()->getCell("B$fila_tg")->getValue();
		$id_grado_tg = $id_grado_total[$etiqueta_tg] ?? 0;
		$precios_tg = $precios_paq_grado[$id_grado_tg] ?? null;
		if (!$precios_tg) continue;
		if (!$adop_mixta) {
			$objSpreadsheet->getActiveSheet()->SetCellValue("K$fila_tg", count($precios_tg) === 1
				? $precios_tg[0]
				: implode(' / ', array_map(fn($p) => '$' . number_format($p, 0, ',', '.'), $precios_tg)));
			continue;
		}
		// Las filas se agregan al final; el ordenamiento de abajo las deja debajo del TOTAL GRADO de su curso.
		$objSpreadsheet->getActiveSheet()->SetCellValue("K$fila_tg", $sueltos_grado[$id_grado_tg] ?? 0);
		$varios_paq = count($precios_tg) > 1;
		foreach ($precios_tg as $i => $precio_paq) {
			$conta++;
			$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", $varios_paq ? 'TOTAL PAQUETE ' . ($i + 1) : 'TOTAL PAQUETE');
			$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta", $etiqueta_tg);
			$objSpreadsheet->getActiveSheet()->SetCellValue("K$conta", $precio_paq);
		}
	}
}

$objSpreadsheet->getActiveSheet()->getStyle("F13:F".$conta."")
    ->getNumberFormat()
    ->setFormatCode(
    	'_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

$objSpreadsheet->getActiveSheet()->getStyle("H13:H".$conta."")
    ->getNumberFormat()
    ->setFormatCode(
    	'_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

$objSpreadsheet->getActiveSheet()->getStyle("I13:I".$conta."")
    ->getNumberFormat()
    ->setFormatCode(
    	'_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

$objSpreadsheet->getActiveSheet()->getStyle("J13:J".$conta."")
    ->getNumberFormat()
    ->setFormatCode(
    	'_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

$objSpreadsheet->getActiveSheet()->getStyle("K13:K".$conta."")
    ->getNumberFormat()
    ->setFormatCode(
    	'_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);


$objSpreadsheet->getActiveSheet()->getStyle("L13:L".$conta."")
    ->getNumberFormat()
    ->setFormatCode(
    	'_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);




// Obtener la hoja activa
$sheet = $objSpreadsheet->getActiveSheet();

// Definir el rango de datos (por ejemplo, A1 hasta la última columna y fila con datos)
$highestColumn = $sheet->getHighestColumn();
$highestRow = $conta;

// Aplicar filtros a todas las columnas (A1 hasta la última columna y fila)
//$sheet->setAutoFilter('A10:' . $highestColumn . $highestRow);

// Extraer los datos para ordenarlos
$dataArray = [];

// Recorrer todas las filas desde la segunda fila (asumiendo que la primera fila son los encabezados)
for ($row = 12; $row <= $highestRow; $row++) {
    $rowData = [];
    // Por índice de columna: "$col++" sobre letras está obsoleto en PHP 8.5 (el aviso quedaba dentro del .xlsx).
    for ($ci = 1, $ciFin = Coordinate::columnIndexFromString($highestColumn); $ci <= $ciFin; $ci++) {
        $col = Coordinate::stringFromColumnIndex($ci);
        $rowData[$col] = $sheet->getCell($col . $row)->getValue();
    }
    $dataArray[] = $rowData;
}

// Ordenar por grado (columna B) y, dentro del grado, alfabético por título (columna A) (2026-11-20).
// La fila "TOTAL GRADO" queda al final de su grado y, en colegios mixtos, debajo de ella TOTAL PAQUETE.
require_once(__DIR__ . "/../includes/orden_texto.php");
usort($dataArray, function ($a, $b) {
    $g = strnatcmp((string) ($a['B'] ?? ''), (string) ($b['B'] ?? ''));
    if ($g !== 0) return $g;
    $ta = (string) ($a['A'] ?? ''); $tb = (string) ($b['A'] ?? '');
    $rango = function ($t) {
        if ($t === 'TOTAL GRADO') return 1;
        if (strpos($t, 'TOTAL PAQUETE') === 0) return 2;
        return 0;
    };
    $ra = $rango($ta); $rb = $rango($tb);
    if ($ra !== $rb) return $ra <=> $rb;
    if ($ra > 0) return strcmp($ta, $tb); // TOTAL PAQUETE 1 antes que TOTAL PAQUETE 2
    return orden_texto_cmp($ta, $tb); // sin distinguir tildes
});

// Escribir los datos ordenados de vuelta en la hoja, desde la fila 2
$rowIndex = 12;
foreach ($dataArray as $rowData) {
    $colIndex = 'A';
    foreach ($rowData as $value) {
        $sheet->setCellValue($colIndex . $rowIndex, $value);
        $colIndex = excel_col_siguiente($colIndex);
    }
    $rowIndex++;
}
$conta++;
$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta", "TOTAL VENTA");
$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta", "$t_alumnos");
$objSpreadsheet->getActiveSheet()->SetCellValue("E$conta", "$t_compradores");
$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta", "$t_venta_bruta");
$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta", "$t_venta_estimada");
$objSpreadsheet->getActiveSheet()->SetCellValue("L$conta", "$t_venta_real");

$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta.':'.'L'.$conta)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('H'.$conta)->applyFromArray($estilo_derecha);
$objSpreadsheet->getActiveSheet()->getStyle('J'.$conta)->applyFromArray($estilo_derecha);
$objSpreadsheet->getActiveSheet()->getStyle('L'.$conta)->applyFromArray($estilo_derecha);
//$objSpreadsheet->getActiveSheet()->SetCellValue("M$conta", "$cumplimiento % de cumplimiento");
$objSpreadsheet->getActiveSheet()->getStyle("H$conta")
    ->getNumberFormat()
    ->setFormatCode(
    '_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

$objSpreadsheet->getActiveSheet()->getStyle("J$conta")
    ->getNumberFormat()
    ->setFormatCode(
    '_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);


$objSpreadsheet->getActiveSheet()->getStyle("L$conta")
    ->getNumberFormat()
    ->setFormatCode(
    '_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

$conta2=$conta+3;

$objSpreadsheet->getActiveSheet()->SetCellValue("A".$conta2, "Atenciones entregadas");
$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta2)->applyFromArray($estilo_negrita);

$conta3=$conta2+2;

$objSpreadsheet->getActiveSheet()->SetCellValue("B".$conta3, "#");
$objSpreadsheet->getActiveSheet()->SetCellValue("C".$conta3, "Fecha");
$objSpreadsheet->getActiveSheet()->SetCellValue("D".$conta3, "Valor");

$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta3)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('C'.$conta3)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('D'.$conta3)->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta3)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('C'.$conta3)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle('D'.$conta3)->applyFromArray($estilo_borde);


$sql = "SELECT s.id,s.fecha, s.conse, SUM(r.valor_e) as valore, r.fecha_e, r.legaliza FROM solicitudes_recursos s JOIN recursos_solicitados r ON r.id_solicitud=s.id JOIN tipos_recursos t ON t.id=r.tipo WHERE s.id_periodo='".$_GET["periodo"]."' AND s.id_colegio='".$_GET["cole"]."' AND s.estado='4' GROUP BY r.id_solicitud ORDER BY s.id DESC";


$req = $bdd->prepare($sql);
$req->execute();
$atenciones = $req->fetchAll();

$conta4=$conta3+1;

foreach ($atenciones as $atencion) {

	list($fecha,$hora)=explode(" ", $atencion["fecha"]);

	$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta4", "$atencion[conse]");
	$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta4", "$fecha");
	$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta4", "$atencion[valore]");

	$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta4)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('C'.$conta4)->applyFromArray($estilo_borde);
	$objSpreadsheet->getActiveSheet()->getStyle('D'.$conta4)->applyFromArray($estilo_borde);

	$t_valore[]=$atencion["valore"];

	$objSpreadsheet->getActiveSheet()->getStyle("D$conta4")
    ->getNumberFormat()
    ->setFormatCode(
    '_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);

	
	$conta4++;
}

$conta4++;

if (!empty($t_valore) ) {

	$t_valore=array_sum($t_valore);
}

$objSpreadsheet->getActiveSheet()->SetCellValue("C$conta4", "Total");
if (!empty($t_valore) ) {
	$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta4", "$t_valore");
}else{
	$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta4", "");
}

$objSpreadsheet->getActiveSheet()->getStyle('D'.$conta4)->applyFromArray($estilo_borde);
$objSpreadsheet->getActiveSheet()->getStyle("D$conta4")
    ->getNumberFormat()
    ->setFormatCode(
    '_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)'
);
$objSpreadsheet->getActiveSheet()->getStyle('C'.$conta4.':'.'D'.$conta4)->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta2.':'.'D'.$conta4)->applyFromArray($estilo_borde);

$conta4=$conta4+2;

if (!empty($recurso["id_canal"])) {
	// Una adopción puede tener dos canales de venta: salen juntos en la misma celda.
	$req_canal = $bdd->prepare("SELECT GROUP_CONCAT(canal_venta ORDER BY id SEPARATOR ' / ') AS canal_venta FROM canales_venta WHERE id IN (?, ?)");
	$req_canal->execute([(int)$recurso["id_canal"], (int)$recurso["id_canal2"]]);
	$canal = $req_canal->fetch();
}



if (!empty($recurso["fecha"]) ) {
	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta4", "Fecha: ".$recurso["fecha"]);
}else{
	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta4", "");
}

$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta4)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta4)->applyFromArray($estilo_centrar);

$objSpreadsheet->getActiveSheet()->SetCellValue("F$conta4", "Canal de venta:");

if (!empty($canal["canal_venta"]) ) {
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta4", "$canal[canal_venta]");
}else{
	$objSpreadsheet->getActiveSheet()->SetCellValue("G$conta4", "");
}


$objSpreadsheet->getActiveSheet()->getStyle('F'.$conta4)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('F'.$conta4)->applyFromArray($estilo_centrar);

$conta4=$conta4+2;
$conta41=$conta4+1;
$objSpreadsheet->getActiveSheet()->mergeCells('A'.$conta4.':L'.$conta41);
if (!empty($canal["observaciones"]) ) {
	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta4", "Observaciones: ".$recurso["observaciones"]);
}else{
	$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta4", "");
}


$conta4=$conta4+4;
$conta5=$conta4+1;

$objSpreadsheet->getActiveSheet()->mergeCells('B'.$conta4.':D'.$conta4);
$objSpreadsheet->getActiveSheet()->mergeCells('F'.$conta4.':H'.$conta4);
$objSpreadsheet->getActiveSheet()->mergeCells('J'.$conta4.':L'.$conta4);
$objSpreadsheet->getActiveSheet()->mergeCells('B'.$conta5.':D'.$conta5);
$objSpreadsheet->getActiveSheet()->mergeCells('F'.$conta5.':H'.$conta5);
$objSpreadsheet->getActiveSheet()->mergeCells('J'.$conta5.':L'.$conta5);

$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta4.':J'.$conta4)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta4.':J'.$conta4)->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta5.':J'.$conta5)->applyFromArray($estilo_centrar);
$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta5.':J'.$conta5)->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta4", "__________________________________________");
$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta5", "FIRMA ASESOR");
$objSpreadsheet->getActiveSheet()->SetCellValue("F$conta4", "__________________________________________");
$objSpreadsheet->getActiveSheet()->SetCellValue("F$conta5", "FIRMA GERENTE P Y V");
$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta4", "__________________________________________");
$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta5", "FIRMA GERENTE EUREKA");



/*$sql_rec = "SELECT  * FROM recursos WHERE id_periodo='".$_GET["periodo"]."' AND id_colegio='".$_GET["cole"]."'";
                           
$req_rec = $bdd->prepare($sql_rec);
$req_rec->execute();
$recurso = $req_rec->fetch();

$sql_canal = "SELECT  canal_venta FROM canales_venta WHERE id='".$recurso["id_canal"]."'";
                           
$req_canal = $bdd->prepare($sql_canal);
$req_canal->execute();
$canal = $req_canal->fetch();

$conta1=$conta + 2;
$conta2=$conta1 + 1;

$conta3=$conta2 + 2;
$conta4=$conta3 + 1;

$conta5=$conta4+ 2;

$conta6=$conta5 + 2;
$conta7=$conta6 + 1;

$conta8=$conta7 + 4;*/

/*$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta1.':H'.$conta1)->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta1", "RECURSO ENTREGADO");
$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta2", "$recurso[recurso]");
$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta1", "REINTEGRO");
$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta2", "$recurso[reintegro]");
$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta1", "CANAL DE VENTA");
$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta2", "$canal[canal_venta]");

$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta3.':H'.$conta3)->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta3", "VALOR RECURSO");
$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta4", "$$recurso[valor_recurso]");
$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta3", "VALOR REINTEGRO");
$objSpreadsheet->getActiveSheet()->SetCellValue("D$conta4", "$$recurso[valor_reintegro]");
$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta3", "DESCRIPCION");
$objSpreadsheet->getActiveSheet()->SetCellValue("H$conta4", "$recurso[descripcion_canal]");

$objSpreadsheet->getActiveSheet()->getStyle('A'.$conta5)->applyFromArray($estilo_negrita);

$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta5", "FECHA: $recurso[fecha]");*/

/*$objSpreadsheet->getActiveSheet()->mergeCells('A'.$conta6.':L'.$conta7);
$objSpreadsheet->getActiveSheet()->SetCellValue("A$conta6", "OBSERVACIONES: $recurso[observaciones]");*/

/*$objSpreadsheet->getActiveSheet()->mergeCells('B'.$conta8.':D'.$conta8);
$objSpreadsheet->getActiveSheet()->mergeCells('F'.$conta8.':H'.$conta8);
$objSpreadsheet->getActiveSheet()->mergeCells('J'.$conta8.':L'.$conta8);

$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta8.':J'.$conta8)->applyFromArray($estilo_negrita);
$objSpreadsheet->getActiveSheet()->getStyle('B'.$conta8.':J'.$conta8)->applyFromArray($estilo_centrar);*/
/*$conta8=$conta + 2;
$conta9=$cont8 + 1;
$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta8", "__________________________________________");
$objSpreadsheet->getActiveSheet()->SetCellValue("B$conta9", "FIRMA ASESOR");
$objSpreadsheet->getActiveSheet()->SetCellValue("F$conta8", "__________________________________________");
$objSpreadsheet->getActiveSheet()->SetCellValue("F$conta9", "FIRMA GERENTE P Y V");
$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta8", "__________________________________________");
$objSpreadsheet->getActiveSheet()->SetCellValue("J$conta9", "FIRMA GERENTE EUREKA");*/

$objSpreadsheet->getActiveSheet()->getStyle('A1:N'.$conta5)->applyFromArray($estilo_fuente);
$objSpreadsheet->getActiveSheet()->getColumnDimensionByColumn(1)->setWidth(30);




$objSpreadsheet->getActiveSheet()->getColumnDimension('A')->setWidth('10');
$objSpreadsheet->getActiveSheet()->getRowDimension(10)->setRowHeight(20);

// Fila en blanco para separar visualmente los costos de IA de la tabla
// (se suprime el deprecation notice interno de la librería PhpSpreadsheet en PHP 8.1+,
// que de otro modo se imprime antes del binario y corrompe el .xlsx)
@$objSpreadsheet->getActiveSheet()->insertNewRowBefore(10, 1);

foreach (range('A', 'Z') as $columnID) {
  $objSpreadsheet->getActiveSheet()->getColumnDimension($columnID)->setAutoSize(true);  
}

// ── Hoja adicional: Paquetes por grado (solo si el colegio tiene paquetes
// guardados, es decir Tipo de adopción = Paquetes o Ambos) ──────────────────
require_once(__DIR__ . "/../includes/paquetes_colegio.php");
crear_tablas_paquetes($bdd);

$sql_paq_excel = "SELECT id, paquete, codigo, cantidad_titulos, precio_neto_sumado, precio_redondeado, precio_final
                   FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=? ORDER BY id_grado ASC, numero ASC";
$req_paq_excel = $bdd->prepare($sql_paq_excel);
$req_paq_excel->execute([$_GET["cole"], $_GET["periodo"]]);
$paquetes_excel = $req_paq_excel->fetchAll(PDO::FETCH_ASSOC);

if ($paquetes_excel) {
	// Con Tipo de adopción "Paquetes" o "Ambos" (2026-11-10): una sola hoja "Paquetes por grado" con un renglón por
	// libro (título, ISBN, precio del libro) y los datos del paquete combinados por curso. Reemplaza a la hoja
	// "Detalle paquetes", que repetía casi la misma información. Con "Ambos" solo van los libros del paquete.
	$paq_con_isbn = tipo_adop_con_fichas(tipo_adop_guardado($bdd, $_GET["cole"], $_GET["periodo"]));
	$fichas_excel = $paq_con_isbn ? datos_fichas_paquetes($bdd, $_GET["cole"], $_GET["periodo"]) : null;
	$libros_por_paquete_excel = [];
	$nombres_paquete_excel = []; // "Paquete - [Colegio] - [Grado]", igual que en las fichas técnicas
	foreach (($fichas_excel['paquetes'] ?? []) as $fp) {
		$libros_por_paquete_excel[$fp['id_paquete']] = $fp['libros'];
		$nombres_paquete_excel[$fp['id_paquete']] = $fp['nombre'];
	}

	// $estilo_borde de arriba usa la clave 'style', que esta versión de PhpSpreadsheet
	// ignora (espera 'borderStyle'); estas dos sí dibujan el borde.
	$borde_celda_paq = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]]];
	$borde_fin_curso = ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '000000']]]];

	$req_lib_paq_excel = $bdd->prepare("SELECT l.libro FROM paquetes_colegio_libros pl JOIN libros l ON l.id=pl.id_libro WHERE pl.id_paquete=? ORDER BY l.libro ASC");

	$hojaPaq = $objSpreadsheet->createSheet(1);
	$hojaPaq->setTitle("Paquetes por grado");
	$hojaPaq->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
	$hojaPaq->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
	$hojaPaq->getPageSetup()->setFitToPage(true);
	$hojaPaq->getPageSetup()->setFitToWidth(1);
	$hojaPaq->getPageSetup()->setFitToHeight(0);

	$ult_col_paq = $paq_con_isbn ? 'H' : 'F';
	$hojaPaq->mergeCells('A1:' . $ult_col_paq . '1');
	$hojaPaq->getStyle('A1')->applyFromArray($estilo_negrita);
	$hojaPaq->getStyle('A1')->applyFromArray($estilo_centrar);
	$hojaPaq->SetCellValue('A1', 'PAQUETES POR GRADO - ' . $cole['colegio']);

	$encabezados_paq = $paq_con_isbn
		? ['Paquete', 'Código', 'Título', 'ISBN', 'Precio del libro', 'Precio neto (sumatoria)', 'Precio redondeado', 'Precio del paquete']
		: ['Paquete', 'Código', 'Títulos incluidos', 'Precio neto (sumatoria)', 'Precio redondeado', 'Precio del paquete'];
	$col_paq = 'A';
	foreach ($encabezados_paq as $enc) {
		$hojaPaq->SetCellValue($col_paq . '3', $enc);
		$hojaPaq->getStyle($col_paq . '3')->applyFromArray($estilo_negrita);
		$hojaPaq->getStyle($col_paq . '3')->applyFromArray($estilo_centrar);
		$hojaPaq->getStyle($col_paq . '3')->applyFromArray($estilo_borde);
		$col_paq = excel_col_siguiente($col_paq);
	}

	$fila_paq = 4;
	if ($paq_con_isbn) {
		$hojaPaq->getStyle('A3:H3')->applyFromArray($borde_celda_paq);
		// Una fila por libro (título, ISBN y precio del libro); paquete, código y precios del paquete
		// combinados por curso, y un borde inferior grueso al cerrar cada curso.
		foreach ($paquetes_excel as $paq) {
			$libros_paq = $libros_por_paquete_excel[(int)$paq['id']] ?? [];
			if (!$libros_paq) $libros_paq = [['libro' => '', 'isbn' => '', 'precio' => '']];
			$fila_ini = $fila_paq;
			foreach ($libros_paq as $lib) {
				$hojaPaq->SetCellValue('C' . $fila_paq, $lib['libro']);
				$hojaPaq->setCellValueExplicit('D' . $fila_paq, (string)$lib['isbn'], DataType::TYPE_STRING);
				$hojaPaq->getStyle('D' . $fila_paq)->getNumberFormat()->setFormatCode('@');
				$hojaPaq->SetCellValue('E' . $fila_paq, $lib['precio'] !== '' && $lib['precio'] !== null ? (float)$lib['precio'] : '');
				$fila_paq++;
			}
			$fila_fin = $fila_paq - 1;

			$hojaPaq->SetCellValue('A' . $fila_ini, $nombres_paquete_excel[(int)$paq['id']] ?? $paq['paquete']);
			// Código de 18 dígitos como texto: ver comentario de la rama sin ISBN, abajo.
			$hojaPaq->setCellValueExplicit('B' . $fila_ini, $paq['codigo'], DataType::TYPE_STRING);
			$hojaPaq->getStyle('B' . $fila_ini)->getNumberFormat()->setFormatCode('@');
			$hojaPaq->SetCellValue('F' . $fila_ini, (float)$paq['precio_neto_sumado']);
			$hojaPaq->SetCellValue('G' . $fila_ini, $paq['precio_redondeado'] !== null ? (float)$paq['precio_redondeado'] : '');
			$hojaPaq->SetCellValue('H' . $fila_ini, (float)$paq['precio_final']);
			if ($fila_fin > $fila_ini) {
				foreach (['A', 'B', 'F', 'G', 'H'] as $c) $hojaPaq->mergeCells($c . $fila_ini . ':' . $c . $fila_fin);
			}
			$hojaPaq->getStyle('A' . $fila_ini . ':H' . $fila_fin)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
			$hojaPaq->getStyle('A' . $fila_ini . ':H' . $fila_fin)->applyFromArray($borde_celda_paq);
			$hojaPaq->getStyle('A' . $fila_fin . ':H' . $fila_fin)->applyFromArray($borde_fin_curso);
		}
	} else
	foreach ($paquetes_excel as $paq) {
		$req_lib_paq_excel->execute([$paq['id']]);
		$titulos_paq = implode(', ', array_column($req_lib_paq_excel->fetchAll(PDO::FETCH_ASSOC), 'libro'));

		$hojaPaq->SetCellValue('A' . $fila_paq, $paq['paquete']);
		// El código es un entero de 18 dígitos (DANE+curso+año) — más largo que los
		// ~15-16 dígitos que un double puede representar exactamente. Si se guarda
		// como número, Excel redondea los últimos dígitos (el año) a ceros al
		// mostrarlo con formato numérico. Se fuerza como texto explícito para que
		// nunca se reinterprete como número, sin importar el formato que le den después.
		$hojaPaq->setCellValueExplicit('B' . $fila_paq, $paq['codigo'], DataType::TYPE_STRING);
		$hojaPaq->getStyle('B' . $fila_paq)->getNumberFormat()->setFormatCode('@');
		$hojaPaq->SetCellValue('C' . $fila_paq, $titulos_paq . ' (' . $paq['cantidad_titulos'] . ')');
		$hojaPaq->SetCellValue('D' . $fila_paq, (float)$paq['precio_neto_sumado']);
		$hojaPaq->SetCellValue('E' . $fila_paq, $paq['precio_redondeado'] !== null ? (float)$paq['precio_redondeado'] : '');
		$hojaPaq->SetCellValue('F' . $fila_paq, (float)$paq['precio_final']);

		foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $c) $hojaPaq->getStyle($c . $fila_paq)->applyFromArray($estilo_borde);

		$fila_paq++;
	}

	$hojaPaq->getStyle('A1:' . $ult_col_paq . ($fila_paq - 1))->applyFromArray($estilo_fuente);
	foreach (range('A', $ult_col_paq) as $columnID) {
		$hojaPaq->getColumnDimension($columnID)->setAutoSize(true);
	}
	// Mismo formato de moneda (separador de miles + símbolo $) que usa la hoja
	// "Presupuesto en excel" general.
	$hojaPaq->getStyle(($paq_con_isbn ? 'E4:H' : 'D4:F') . ($fila_paq - 1))
		->getNumberFormat()
		->setFormatCode('_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)');

	// ── Hoja adicional: Libros sueltos (títulos adoptados que no quedaron en
	// ningún paquete — solo tiene sentido junto con la hoja de paquetes de arriba) ──
	$sueltos_excel = titulos_sueltos($bdd, $_GET["cole"], $_GET["periodo"]);

	if ($sueltos_excel) {
		$hojaSueltos = $objSpreadsheet->createSheet(2);
		$hojaSueltos->setTitle("Libros sueltos");
		$hojaSueltos->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
		$hojaSueltos->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
		$hojaSueltos->getPageSetup()->setFitToPage(true);
		$hojaSueltos->getPageSetup()->setFitToWidth(1);
		$hojaSueltos->getPageSetup()->setFitToHeight(0);

		// Con "Ambos" un libro suelto puede estar también en el paquete: columna extra para verlo.
		$sueltos_ambos = tipo_adop_guardado($bdd, $_GET["cole"], $_GET["periodo"]) === 3;
		$ult_col_sueltos = $sueltos_ambos ? 'E' : 'D';
		$hojaSueltos->mergeCells('A1:' . $ult_col_sueltos . '1');
		$hojaSueltos->getStyle('A1')->applyFromArray($estilo_negrita);
		$hojaSueltos->getStyle('A1')->applyFromArray($estilo_centrar);
		$hojaSueltos->SetCellValue('A1', 'LIBROS SUELTOS - ' . $cole['colegio']);

		$encabezados_sueltos = ['Grado', 'Título', 'Precio neto', 'Precio venta padre'];
		if ($sueltos_ambos) $encabezados_sueltos[] = 'También en paquete';
		$col_sueltos = 'A';
		foreach ($encabezados_sueltos as $enc) {
			$hojaSueltos->SetCellValue($col_sueltos . '3', $enc);
			$hojaSueltos->getStyle($col_sueltos . '3')->applyFromArray($estilo_negrita);
			$hojaSueltos->getStyle($col_sueltos . '3')->applyFromArray($estilo_centrar);
			$hojaSueltos->getStyle($col_sueltos . '3')->applyFromArray($estilo_borde);
			$col_sueltos = excel_col_siguiente($col_sueltos);
		}

		$fila_sueltos = 4;
		foreach ($sueltos_excel as $suelto) {
			$hojaSueltos->SetCellValue('A' . $fila_sueltos, $suelto['grado']);
			$hojaSueltos->SetCellValue('B' . $fila_sueltos, $suelto['libro']);
			$hojaSueltos->SetCellValue('C' . $fila_sueltos, (float)$suelto['precio_neto']);
			$hojaSueltos->SetCellValue('D' . $fila_sueltos, (float)$suelto['precio_venta_padre']);
			if ($sueltos_ambos) $hojaSueltos->SetCellValue('E' . $fila_sueltos, $suelto['en_paquete'] ? 'Sí' : 'No');

			foreach (range('A', $ult_col_sueltos) as $c) $hojaSueltos->getStyle($c . $fila_sueltos)->applyFromArray($estilo_borde);

			$fila_sueltos++;
		}

		$hojaSueltos->getStyle('A1:' . $ult_col_sueltos . ($fila_sueltos - 1))->applyFromArray($estilo_fuente);
		foreach (range('A', $ult_col_sueltos) as $columnID) {
			$hojaSueltos->getColumnDimension($columnID)->setAutoSize(true);
		}
		// Mismo formato de moneda (separador de miles + símbolo $) que usa la hoja
		// "Presupuesto en excel" general.
		$hojaSueltos->getStyle('C4:D' . ($fila_sueltos - 1))
			->getNumberFormat()
			->setFormatCode('_("$"* #,##0_);_("$"* \(#,##0\);_("$"* "-"??_);_(@_)');
	}

	// 2026-11-10: ya no se genera la hoja "Detalle paquetes": su información (ISBN, título y precio de cada libro)
	// quedó dentro de "Paquetes por grado".
}

// ── Hoja "Fechas de venta" (2026-11-10): fechas y horario de venta y contacto del colegio que se capturan en
// Adopciones con el canal "Venta directa - Eureka" (includes/adopcion_vd_datos.php). Solo se crea si hay fechas. ──
require_once("../includes/adopcion_vd_datos.php");
$vd_excel = adopcion_vd_leer($bdd, (int)$_GET["cole"], (int)$_GET["periodo"]);
if (!empty($vd_excel['jornadas'])) {
	$dias_semana_vd = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
	$borde_vd = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'C7D2FE']]]];
	$hora_vd = function ($h) {
		list($hh, $mm) = array_map('intval', explode(':', $h));
		return ($hh % 12 === 0 ? 12 : $hh % 12) . ':' . str_pad((string)$mm, 2, '0', STR_PAD_LEFT) . ($hh < 12 ? ' a. m.' : ' p. m.');
	};

	// Al final del libro.
	$hojaVd = $objSpreadsheet->createSheet();
	$hojaVd->setTitle("Fechas de venta");
	$hojaVd->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
	$hojaVd->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER);
	$hojaVd->getPageSetup()->setFitToPage(true);
	$hojaVd->getPageSetup()->setFitToWidth(1);
	$hojaVd->getPageSetup()->setFitToHeight(0);

	$hojaVd->mergeCells('A1:F1');
	$hojaVd->SetCellValue('A1', 'FECHAS DE VENTA - ' . $cole['colegio']);
	$hojaVd->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 12], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
	$hojaVd->mergeCells('A2:F2');
	$hojaVd->SetCellValue('A2', 'Venta directa - Eureka · Periodo: ' . $periodo_label_excel);
	$hojaVd->getStyle('A2')->applyFromArray(['font' => ['color' => ['rgb' => '64748B']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);

	// Contacto del colegio
	$hojaVd->SetCellValue('A4', 'Contacto del colegio');
	$hojaVd->getStyle('A4')->applyFromArray($estilo_negrita);
	$contacto_vd = [
		'Nombre'  => $vd_excel['contacto']['nombre'],
		'Celular' => $vd_excel['contacto']['celular'],
		'Correo'  => $vd_excel['contacto']['correo'] !== '' ? $vd_excel['contacto']['correo'] : '—',
	];
	$fila_vd = 5;
	foreach ($contacto_vd as $etq => $valor) {
		$hojaVd->SetCellValue('A' . $fila_vd, $etq);
		$hojaVd->mergeCells('B' . $fila_vd . ':D' . $fila_vd);
		$hojaVd->setCellValueExplicit('B' . $fila_vd, (string)$valor, DataType::TYPE_STRING);
		$hojaVd->getStyle('A' . $fila_vd)->applyFromArray($estilo_negrita);
		$hojaVd->getStyle('A' . $fila_vd)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF2FF');
		$hojaVd->getStyle('A' . $fila_vd . ':D' . $fila_vd)->applyFromArray($borde_vd);
		$fila_vd++;
	}

	// Fechas y horario
	$fila_vd += 1;
	$hojaVd->SetCellValue('A' . $fila_vd, 'Fechas y horario de venta');
	$hojaVd->getStyle('A' . $fila_vd)->applyFromArray($estilo_negrita);
	$fila_vd++;
	$enc_vd = ['#', 'Fecha', 'Día', 'Desde', 'Hasta', 'Duración'];
	foreach ($enc_vd as $i => $enc) {
		$hojaVd->SetCellValue(Coordinate::stringFromColumnIndex($i + 1) . $fila_vd, $enc);
	}
	$hojaVd->getStyle('A' . $fila_vd . ':F' . $fila_vd)->applyFromArray([
		'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
		'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
		'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
	]);
	$hojaVd->getStyle('A' . $fila_vd . ':F' . $fila_vd)->applyFromArray($borde_vd);
	$fila_vd++;
	$total_min_vd = 0;
	foreach ($vd_excel['jornadas'] as $n => $j) {
		$ts = strtotime($j['fecha']);
		list($h1, $m1) = array_map('intval', explode(':', $j['hora_inicio']));
		list($h2, $m2) = array_map('intval', explode(':', $j['hora_fin']));
		$min = max(0, ($h2 * 60 + $m2) - ($h1 * 60 + $m1));
		$total_min_vd += $min;
		$hojaVd->SetCellValue('A' . $fila_vd, $n + 1);
		$hojaVd->SetCellValue('B' . $fila_vd, date('d/m/Y', $ts));
		$hojaVd->SetCellValue('C' . $fila_vd, ucfirst($dias_semana_vd[(int)date('w', $ts)]));
		$hojaVd->SetCellValue('D' . $fila_vd, $hora_vd($j['hora_inicio']));
		$hojaVd->SetCellValue('E' . $fila_vd, $hora_vd($j['hora_fin']));
		$hojaVd->SetCellValue('F' . $fila_vd, (intdiv($min, 60) ? intdiv($min, 60) . ' h' : '') . ($min % 60 ? ' ' . ($min % 60) . ' min' : ''));
		$hojaVd->getStyle('A' . $fila_vd . ':F' . $fila_vd)->applyFromArray($borde_vd);
		$hojaVd->getStyle('A' . $fila_vd . ':F' . $fila_vd)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
		$fila_vd++;
	}
	$hojaVd->SetCellValue('A' . $fila_vd, 'Total');
	$hojaVd->mergeCells('A' . $fila_vd . ':E' . $fila_vd);
	$hojaVd->SetCellValue('F' . $fila_vd, trim((intdiv($total_min_vd, 60) ? intdiv($total_min_vd, 60) . ' h' : '') . ($total_min_vd % 60 ? ' ' . ($total_min_vd % 60) . ' min' : '')));
	$hojaVd->getStyle('A' . $fila_vd . ':F' . $fila_vd)->applyFromArray($estilo_negrita);
	$hojaVd->getStyle('A' . $fila_vd . ':F' . $fila_vd)->applyFromArray($borde_vd);
	$hojaVd->getStyle('F' . $fila_vd)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

	$hojaVd->getColumnDimension('A')->setWidth(14);
	foreach (['B' => 16, 'C' => 14, 'D' => 14, 'E' => 14, 'F' => 14] as $c => $w) $hojaVd->getColumnDimension($c)->setWidth($w);
}

// Encabezado estándar (includes/excel_formato.php) en la hoja principal: se corre todo el
// formato 2 filas hacia abajo para dejar libres las filas de título/fecha/usuario; la tabla
// queda en las filas 13-14 (la fila 12 es el separador en blanco que se inserta arriba de la tabla).
$hojaAdopcion = $objSpreadsheet->getSheet(0);
excel_insertar_filas($hojaAdopcion, 1, 2);
excel_encabezado($hojaAdopcion, $bdd, "REPORTE DE ADOPCION # $conse_f", "Periodo: $periodo_label_excel");
if (!empty($recurso["fecha"])) {
	$hojaAdopcion->SetCellValue("D4", "Fecha adopción: $recurso[fecha]");
}
excel_estilo_encabezados($hojaAdopcion, 'A13:' . $hojaAdopcion->getHighestDataColumn(13) . '14');

$objSpreadsheet->setActiveSheetIndex(0);

$objWriter = new Xlsx($objSpreadsheet); //Escribir archivo
// Descarta lo que se haya impreso antes (espacios, avisos) para que el archivo salga limpio.
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

header('Content-Disposition: attachment; filename="Adopción_'.$cole["colegio"].'.xlsx"');


header('Cache-Control: max-age=0');
header('Expires: 0');
header('Pragma: public');
$objWriter->save('php://output');
}
?>