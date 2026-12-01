<?php
/**
 * /php/informe_remisiones_producto_tabla.php
 * JSON por cliente con el que el botón "Consultar" de reporte_remisiones_producto.php muestra los totales.
 */
require_once("aut.php");

header('Content-Type: application/json');
$tipo_sesion = intval($_SESSION["tipo"] ?? 0);
if (!in_array($tipo_sesion, [1, 2], true)) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

set_time_limit(180);
session_write_close();

require_once("../includes/informe_remisiones_producto_datos.php");

$hasta = informe_cobrar_fecha_valida($_GET['hasta'] ?? '', date('Y-m-d'));
$desde = informe_cobrar_fecha_valida($_GET['desde'] ?? '', substr($hasta, 0, 4) . '-01-01');

$datos = obtener_informe_remisiones_producto($desde, $hasta, $_GET['cliente'] ?? '');
if (isset($datos['error'])) {
    echo json_encode(['success' => false, 'message' => $datos['error']]);
    exit;
}

$filas = array_map(function ($c) {
    $remisiones = $devoluciones = [];
    foreach ($c['productos'] as $p) {
        foreach ($p['documentos'] as $d) {
            if ($d['tipo'] === 'REM') $remisiones[$d['documento']] = true;
            else $devoluciones[$d['documento']] = true;
        }
    }
    return [
        'id' => $c['id'],
        'cliente' => $c['nombre'],
        'libros' => count($c['productos']),
        'remisiones' => count($remisiones),
        'devoluciones' => count($devoluciones),
        'cantidad' => $c['cantidad'],
        'total' => round($c['total'], 2),
    ];
}, $datos['clientes']);

echo json_encode(['success' => true, 'filas' => $filas]);
