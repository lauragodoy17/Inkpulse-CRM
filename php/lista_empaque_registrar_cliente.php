<?php
/**
 * /php/lista_empaque_registrar_cliente.php  (POST id_wo)
 * Cliente elegido en el buscador de lista_empaque.php que solo existía en World Office: lo registra
 * en la tabla `clientes` y devuelve su id del CRM (ver le_registrar_cliente_wo()).
 */
require_once("aut.php");
header('Content-Type: application/json');

if (!in_array(intval($_SESSION["tipo"] ?? 0), [1, 2], true)) {
    echo json_encode(['ok' => false, 'error' => 'Sin permiso.']);
    exit;
}

require_once("../conexion/bdd.php");
require_once("../includes/listas_empaque_datos.php");

$idWo = (int)($_POST['id_wo'] ?? 0);
if ($idWo <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Tercero no válido.']);
    exit;
}
echo json_encode(le_registrar_cliente_wo($bdd, $idWo), JSON_UNESCAPED_UNICODE);
