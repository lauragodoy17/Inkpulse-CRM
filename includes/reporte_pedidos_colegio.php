<?php
/**
 * Pedidos (con adopción) de un colegio en un rango de fechas, con su estado (2026-12-21). Sección "Pedidos por colegio"
 * de reporte_pedidos.php: la usan ajax/reporte_pedidos_colegio.php (tabla) y php/pedidos_colegio_excel.php (Excel).
 * Los pedidos sin adopción (pedidos2) no entran: ahí el colegio es un texto libre, no un colegio del CRM.
 */

/** Solo administradores (1) y operadores (2), igual que "Pedidos" en el menú de reportes. */
function rpc_tiene_acceso() {
	return in_array((int)($_SESSION['tipo'] ?? 0), [1, 2], true);
}

/** Valida colegio y fechas: ['error' => null|texto, 'colegio' => fila, 'desde', 'hasta']. */
function rpc_filtros(PDO $bdd, array $f) {
	$desde = trim((string)($f['desde'] ?? ''));
	$hasta = trim((string)($f['hasta'] ?? ''));
	$fecha = function ($v) { $d = DateTime::createFromFormat('!Y-m-d', $v); return $d && $d->format('Y-m-d') === $v; };
	$st = $bdd->prepare("SELECT id, colegio, ciudad FROM colegios WHERE id = ?");
	$st->execute([(int)($f['colegio'] ?? 0)]);
	$colegio = $st->fetch(PDO::FETCH_ASSOC) ?: null;
	$error = null;
	if (!$colegio) $error = 'Selecciona un colegio.';
	elseif (!$fecha($desde) || !$fecha($hasta)) $error = 'Selecciona las fechas desde y hasta.';
	elseif ($desde > $hasta) $error = 'La fecha "desde" no puede ser posterior a la fecha "hasta".';
	return ['error' => $error, 'colegio' => $colegio, 'desde' => $desde, 'hasta' => $hasta];
}

/** Pedidos del colegio solicitados entre $desde y $hasta (Y-m-d, incluidos), del más reciente al más antiguo. */
function rpc_pedidos(PDO $bdd, $idColegio, $desde, $hasta) {
	$st = $bdd->prepare("SELECT pe.id, pe.fecha, pe.estado AS id_estado, COALESCE(e.estado, '') AS estado, COALESCE(p.periodo, '') AS periodo,
	                            TRIM(CONCAT(COALESCE(u.nombres, ''), ' ', COALESCE(u.apellidos, ''))) AS usuario, COALESCE(cl.cliente, '') AS cliente,
	                            (SELECT COALESCE(SUM(lp.cantidad), 0) FROM libros_pedidos lp WHERE lp.cod_pedido = pe.codigo) AS unidades
	                     FROM pedidos pe
	                     LEFT JOIN estados_pedidos e ON e.id = pe.estado
	                     LEFT JOIN periodos p ON p.id = pe.id_periodo
	                     LEFT JOIN usuarios u ON u.id = pe.id_usuario
	                     LEFT JOIN clientes cl ON cl.id = pe.cliente
	                     WHERE pe.id_colegio = ? AND pe.fecha BETWEEN ? AND ?
	                     ORDER BY pe.fecha DESC, pe.id DESC");
	$st->execute([(int)$idColegio, $desde . ' 00:00:00', $hasta . ' 23:59:59']);
	$pedidos = $st->fetchAll(PDO::FETCH_ASSOC);
	if (!$pedidos) return [];

	// OP activa (no anulada) de cada pedido, directa o agrupada, con su documento.
	$ids = array_column($pedidos, 'id');
	$ph = implode(',', array_fill(0, count($ids), '?'));
	$st = $bdd->prepare("SELECT o.id_pedido, o.id, o.año, o.n_doc FROM ordenes_pedidos o WHERE o.estado <> 4 AND o.id_pedido IN ($ph)
	                     UNION
	                     SELECT a.id_pedido, o.id, o.año, o.n_doc FROM op_pedidos_agrupados a JOIN ordenes_pedidos o ON o.id = a.op
	                     WHERE o.estado <> 4 AND a.id_pedido IN ($ph) ORDER BY id");
	$st->execute(array_merge($ids, $ids));
	$ops = [];
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) $ops[$o['id_pedido']][] = $o;

	// "tp" con que pedido_colegio.php abre cada estado (inverso de lista_pedidos_estado_val()).
	$tp = [1 => 2, 2 => 3, 3 => 5, 4 => 4, 5 => 6, 6 => 7, 7 => 8];
	foreach ($pedidos as &$p) {
		$o = $ops[$p['id']] ?? [];
		$p['id'] = (int)$p['id'];
		$p['id_estado'] = (int)$p['id_estado'];
		$p['unidades'] = (int)$p['unidades'];
		$p['tp'] = $tp[$p['id_estado']] ?? 2;
		$p['op'] = implode(', ', array_map(fn($x) => $x['año'] . '-' . $x['id'], $o));
		$p['documento'] = implode(', ', array_unique(array_filter(array_map(fn($x) => trim($x['n_doc']), $o))));
	}
	unset($p);
	return $pedidos;
}
