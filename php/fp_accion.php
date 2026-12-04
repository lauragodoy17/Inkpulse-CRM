<?php
/**
 * Acciones de Faltantes página web (faltantes_paquetes.php), POST con respuesta JSON:
 *   accion=guardar        numero_pedido, paquete, colegio, observaciones, id_libro[] + cantidad[] (todos quedan Faltante)
 *   accion=llegada_linea  id_linea: confirma la llegada de lo que falta de ese libro del pedido
 *   accion=llegada_libro  id_libro, cantidad: llegaron N unidades; se reparten entre los pedidos, el más antiguo primero
 */
require_once("aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/faltantes_paquetes_datos.php");

header('Content-Type: application/json; charset=utf-8');
if (!fp_tiene_acceso() || $_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok' => false, 'error' => 'Sin acceso.']); exit; }
$bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$accion = (string)($_POST['accion'] ?? '');
if ($accion === 'guardar') {
    // Líneas: se ignoran las vacías (una fila agregada y no usada); un libro repetido suma sus cantidades.
    $ids = (array)($_POST['id_libro'] ?? []);
    $cants = (array)($_POST['cantidad'] ?? []);
    $lineas = [];
    foreach (array_keys($ids + $cants) as $i) {
        $idLibro = (int)($ids[$i] ?? 0);
        $txt = trim((string)($cants[$i] ?? ''));
        if ($idLibro <= 0) continue;
        if (!ctype_digit($txt) || (int)$txt <= 0) { echo json_encode(['ok' => false, 'error' => 'Cada libro debe tener una cantidad entera mayor que cero.']); exit; }
        $lineas[$idLibro] = ($lineas[$idLibro] ?? 0) + (int)$txt;
    }
    $res = fp_guardar($bdd, $_POST['numero_pedido'] ?? '', $_POST['paquete'] ?? '', $_POST['colegio'] ?? '', $_POST['observaciones'] ?? '', $lineas);
} elseif ($accion === 'llegada_linea') {
    $res = fp_llegada_linea($bdd, (int)($_POST['id_linea'] ?? 0));
} elseif ($accion === 'llegada_libro') {
    $txt = trim((string)($_POST['cantidad'] ?? ''));
    $res = ctype_digit($txt) ? fp_llegada_libro($bdd, (int)($_POST['id_libro'] ?? 0), (int)$txt) : ['ok' => false, 'error' => 'La cantidad debe ser un número entero.'];
} else {
    $res = ['ok' => false, 'error' => 'Acción no válida.'];
}
echo json_encode($res, JSON_UNESCAPED_UNICODE);
