<?php
/**
 * Sección "Pedidos por colegio" de reporte_pedidos.php (ver includes/reporte_pedidos_colegio.php):
 *   ?q=texto                    buscador (select2) de colegios por nombre, ciudad o código DANE.
 *   ?colegio=&desde=&hasta=     pedidos del colegio en ese rango.
 */
require_once("../php/aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/reporte_pedidos_colegio.php");

header('Content-Type: application/json; charset=utf-8');
if (!rpc_tiene_acceso()) { http_response_code(403); echo json_encode(['error' => 'No autorizado.', 'results' => []]); exit; }

if (isset($_GET['q'])) {
	$palabras = preg_split('/\s+/', trim($_GET['q']), -1, PREG_SPLIT_NO_EMPTY);
	$results = [];
	if ($palabras) {
		$params = [];
		foreach ($palabras as $p) $params[] = '%' . $p . '%';
		$st = $bdd->prepare("SELECT id, colegio, ciudad, dane FROM colegios
		                     WHERE " . implode(' AND ', array_fill(0, count($palabras), "CONCAT_WS(' ', colegio, ciudad, dane) LIKE ?")) . "
		                     ORDER BY colegio LIMIT 50");
		$st->execute($params);
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
			// Hay colegios con el mismo nombre: la ciudad y el DANE los distinguen.
			$extra = implode(' · ', array_filter([trim($c['ciudad']), trim($c['dane']) !== '' ? 'DANE ' . trim($c['dane']) : '']));
			$results[] = ['id' => (int)$c['id'], 'text' => trim($c['colegio']) . ($extra !== '' ? ' — ' . $extra : '')];
		}
	}
	echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
	exit;
}

$f = rpc_filtros($bdd, $_GET);
if ($f['error']) { echo json_encode(['error' => $f['error']], JSON_UNESCAPED_UNICODE); exit; }
echo json_encode(['error' => null, 'pedidos' => rpc_pedidos($bdd, $f['colegio']['id'], $f['desde'], $f['hasta'])], JSON_UNESCAPED_UNICODE);
