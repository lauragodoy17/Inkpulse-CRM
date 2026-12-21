<?php
/**
 * /php/informe_cobrar_tabla.php
 * JSON por cliente con el que el botón "Consultar" de reporte_ventas_cobrar.php muestra los totales.
 */
require_once("aut.php");

header('Content-Type: application/json');
$tipo_sesion = intval($_SESSION["tipo"] ?? 0);
if (!in_array($tipo_sesion, [1, 2], true)) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

set_time_limit(180);
ini_set('memory_limit', '512M');
session_write_close();

require_once("../includes/informe_cobrar_datos.php");

$corte = informe_cobrar_fecha_valida($_GET['corte'] ?? '', date('Y-m-d'));
$desde = informe_cobrar_fecha_valida($_GET['desde'] ?? '', substr($corte, 0, 4) . '-01-01');
$hasta = informe_cobrar_fecha_valida($_GET['hasta'] ?? '', $corte);

$datos = obtener_informe_cobrar($corte, $desde, $hasta);
if (isset($datos['error'])) {
    echo json_encode(['success' => false, 'message' => $datos['error']]);
    exit;
}

$filas = array_map(fn($c) => [
    'id' => $c['id'],
    'cliente' => $c['nombre'],
    'documentos' => count($c['despachos']) + count($c['abonos']),
    'despachos' => round($c['subtotal_despachos'], 2),
    'abonos' => round($c['subtotal_abonos'], 2),
    'neto' => round($c['neto'], 2),
], $datos['clientes']);

echo json_encode(['success' => true, 'filas' => $filas]);
