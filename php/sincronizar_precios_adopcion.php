<?php
/**
 * /php/sincronizar_precios_adopcion.php
 * Botón "Actualizar precios de la adopción" de "Actualizar precios CRM" (libros.php):
 * copia el precio del catálogo (libros.precio) a presupuestos.precio en TODAS las
 * filas del período más reciente (MAX(id) de periodos, el mismo criterio de
 * php/aplicar_excel_precios_crm.php) cuyo precio sea distinto. Sirve para corregir
 * adopciones que quedaron con un precio anterior porque el libro se editó por otro
 * lado. Los períodos anteriores son historial y no se tocan. Libros con precio 0 en
 * el catálogo se saltan, para no borrar el precio de la adopción.
 *
 * POST accion=contar  → cuántas filas/libros/colegios cambiarían (no escribe nada).
 * POST accion=aplicar → aplica el cambio.
 */
require_once("aut.php");

header('Content-Type: application/json');

if (($_SESSION["tipo"] ?? null) != 1) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

require_once("../conexion/bdd.php");

$periodo = $bdd->query("SELECT id, periodo FROM periodos ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$periodo) {
    echo json_encode(['success' => false, 'message' => 'No hay ningún período registrado.']);
    exit;
}

$accion = $_POST['accion'] ?? 'contar';

if ($accion === 'aplicar') {
    $req = $bdd->prepare("UPDATE presupuestos p JOIN libros l ON l.id = p.id_libro
                          SET p.precio = l.precio
                          WHERE p.id_periodo = ? AND l.precio > 0 AND p.precio <> l.precio");
    $req->execute([$periodo['id']]);
    echo json_encode([
        'success' => true,
        'periodo' => $periodo['periodo'],
        'filasActualizadas' => $req->rowCount(),
    ]);
    exit;
}

$req = $bdd->prepare("SELECT COUNT(*) AS filas, COUNT(DISTINCT p.id_libro) AS libros, COUNT(DISTINCT p.id_colegio) AS colegios
                      FROM presupuestos p JOIN libros l ON l.id = p.id_libro
                      WHERE p.id_periodo = ? AND l.precio > 0 AND p.precio <> l.precio");
$req->execute([$periodo['id']]);
$c = $req->fetch(PDO::FETCH_ASSOC);

echo json_encode([
    'success' => true,
    'periodo' => $periodo['periodo'],
    'filas' => (int)$c['filas'],
    'libros' => (int)$c['libros'],
    'colegios' => (int)$c['colegios'],
]);
