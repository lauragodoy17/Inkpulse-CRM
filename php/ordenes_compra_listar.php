<?php
/**
 * /php/ordenes_compra_listar.php
 * Todas las órdenes de compra (documentoTipo "OC") de World Office para ordenes_compra.php (oc_listar_ordenes): la tabla
 * pagina, ordena y busca en el navegador (DataTables), sin cambiar los datos que manda World Office. Solo lectura.
 */
require_once("aut.php");
header('Content-Type: application/json');

if (!in_array(intval($_SESSION["tipo"] ?? 0), [1, 2], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Sin permiso.', 'data' => []]);
    exit;
}

require_once("../conexion/bdd.php");
require_once("../includes/ordenes_compra_datos.php");
set_time_limit(120);

$res = oc_listar_ordenes($bdd);
if (!$res['ok']) {
    echo json_encode(['ok' => false, 'error' => $res['error'], 'data' => []], JSON_UNESCAPED_UNICODE);
    exit;
}
echo json_encode($res, JSON_UNESCAPED_UNICODE);
