<?php
/**
 * Consultas de Faltantes página web (faltantes_paquetes.php), en JSON:
 *   ?accion=resumen                       totales generales (barra de arriba)
 *   ?accion=pedidos&filtro=Todos|Completo|Incompleto&q=   pedidos agrupados por número (pestaña Ver todos)
 *   ?accion=pedido&numero=                un pedido por número exacto (pestaña Buscar pedido)
 *   ?accion=faltantes                     faltantes agrupados por libro (pestaña Faltantes)
 */
require_once("../php/aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/faltantes_paquetes_datos.php");

header('Content-Type: application/json; charset=utf-8');
if (!fp_tiene_acceso()) { echo json_encode(['ok' => false, 'error' => 'Sin acceso.']); exit; }
session_write_close();

$accion = (string)($_GET['accion'] ?? '');
try {
    switch ($accion) {
        case 'resumen':
            $res = ['ok' => true, 'resumen' => fp_resumen($bdd)];
            break;
        case 'pedidos':
            $filtro = in_array($_GET['filtro'] ?? '', ['Completo', 'Incompleto'], true) ? $_GET['filtro'] : 'Todos';
            $res = ['ok' => true, 'pedidos' => fp_pedidos($bdd, ['q' => trim((string)($_GET['q'] ?? ''))], $filtro)];
            break;
        case 'pedido':
            $numero = trim((string)($_GET['numero'] ?? ''));
            if ($numero === '') { $res = ['ok' => false, 'error' => 'Ingresa el número de pedido.']; break; }
            $p = fp_pedidos($bdd, ['numero' => $numero]);
            $res = $p ? ['ok' => true, 'pedido' => $p[0]] : ['ok' => false, 'error' => 'No hay faltantes registrados con el pedido ' . $numero . '.'];
            break;
        case 'faltantes':
            $res = ['ok' => true] + fp_faltantes_por_libro($bdd);
            break;
        default:
            $res = ['ok' => false, 'error' => 'Acción no válida.'];
    }
} catch (Exception $e) {
    $res = ['ok' => false, 'error' => 'Error al consultar: ' . $e->getMessage()];
}
echo json_encode($res, JSON_UNESCAPED_UNICODE);
