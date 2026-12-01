<?php
/**
 * Buscador (select2) de clientes para reporte_remisiones_producto.php: consulta EN VIVO los terceros
 * de World Office por nombre o identificación (misma búsqueda que "Backorders sin adopción", ver
 * bsa_buscar_terceros_wo()). El id que devuelve es la identificación, que es lo que trae el reporte
 * de ventas por producto de WO en cada fila (idCliente).
 */
require_once("../php/aut.php");
require_once("../includes/backorders_sa_datos.php");

header('Content-Type: application/json; charset=utf-8');
if (!in_array(intval($_SESSION['tipo'] ?? 0), [1, 2], true)) { echo json_encode(['results' => []]); exit; }
session_write_close(); // la consulta a World Office puede tardar: no bloquear la sesión

$terceros = bsa_buscar_terceros_wo($_GET['q'] ?? '');
if ($terceros === null) {
    echo json_encode(['results' => [], 'error' => 'No se pudo consultar World Office. Intenta de nuevo.']);
    exit;
}
$out = [];
foreach ($terceros as $t) {
    if ($t['identificacion'] === '') continue;
    $out[] = ['id' => $t['identificacion'], 'text' => $t['nombre'] . ' — ' . $t['identificacion']];
}
echo json_encode(['results' => $out]);
