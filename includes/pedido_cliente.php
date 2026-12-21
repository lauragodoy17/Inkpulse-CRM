<?php
/**
 * Cliente de un pedido de venta (2026-12-21): no se elige en solicitar_pedido.php. Es el definido en la pestaña
 * Adopciones del colegio (recursos.cliente) y, si no hay, la cuenta de ventas del asesor del colegio para la temporada
 * del período ("AA27- JAIRO RICO - VENTAS" para 2027). Lo usan solicitar_pedido.php y php/pedido.php.
 */

/** Palabras de un nombre en minúscula y sin tildes, para comparar. */
function pedido_cliente_palabras($texto) {
	$t = strtr(mb_strtolower((string)$texto, 'UTF-8'),
		['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
	return preg_split('/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY);
}

/** Cuenta de ventas AA{año} del asesor de la zona del colegio: ['id','cliente'] o null. Nunca la de muestras. */
function pedido_cliente_asesor(PDO $bdd, $idColegio, $idPeriodo) {
	$st = $bdd->prepare("SELECT periodo FROM periodos WHERE id = ?");
	$st->execute([(int)$idPeriodo]);
	if (!preg_match('/\d{4}/', (string)$st->fetchColumn(), $m)) return null;
	$prefijo = 'AA' . substr($m[0], 2, 2);

	$st = $bdd->prepare("SELECT u.nombres, u.apellidos FROM colegios c JOIN usuarios u ON u.cod_zona = c.cod_zona
	                     WHERE c.id = ? AND c.cod_zona <> '' AND u.tipo IN (3, 10) ORDER BY u.act DESC, u.id DESC LIMIT 1");
	$st->execute([(int)$idColegio]);
	$asesor = $st->fetch();
	if (!$asesor) return null;
	$nombre   = pedido_cliente_palabras($asesor['nombres'])[0] ?? '';
	$apellido = pedido_cliente_palabras($asesor['apellidos'])[0] ?? '';
	if ($nombre === '' || $apellido === '') return null;

	$st = $bdd->prepare("SELECT id, cliente FROM clientes WHERE cliente LIKE ? AND cliente NOT LIKE '%MUESTRA%' ORDER BY id DESC");
	$st->execute([$prefijo . '%']);
	$parecido = null;
	foreach ($st->fetchAll() as $c) {
		$palabras = pedido_cliente_palabras($c['cliente']);
		if (!in_array($nombre, $palabras, true)) continue;
		if (in_array($apellido, $palabras, true)) return ['id' => (int)$c['id'], 'cliente' => $c['cliente']];
		// Apellido con una letra de diferencia: el usuario está como "Godillo" y la cuenta como "GORDILLO".
		if ($parecido === null && strlen($apellido) >= 6) {
			foreach ($palabras as $p) {
				if (levenshtein($apellido, $p) === 1) { $parecido = ['id' => (int)$c['id'], 'cliente' => $c['cliente']]; break; }
			}
		}
	}
	return $parecido;
}

/** Cliente del pedido: ['id','cliente','origen' => 'adopcion'|'asesor'], o null si no hay ninguno. */
function pedido_cliente(PDO $bdd, $idColegio, $idPeriodo) {
	$st = $bdd->prepare("SELECT cl.id, cl.cliente FROM recursos r JOIN clientes cl ON cl.id = r.cliente
	                     WHERE r.id_colegio = ? AND r.id_periodo = ? ORDER BY r.id DESC LIMIT 1");
	$st->execute([(int)$idColegio, (int)$idPeriodo]);
	if ($c = $st->fetch()) return ['id' => (int)$c['id'], 'cliente' => $c['cliente'], 'origen' => 'adopcion'];
	$c = pedido_cliente_asesor($bdd, $idColegio, $idPeriodo);
	return $c ? $c + ['origen' => 'asesor'] : null;
}

/**
 * Cliente de la OP de un pedido de venta (solicitar_op.php y php/crear_op.php): el de la adopción o la cuenta del asesor,
 * como al solicitar; si no hay ninguno, el que quedó guardado en el pedido ('origen' => 'pedido'). null si tampoco hay.
 */
function pedido_cliente_op(PDO $bdd, $idPedido) {
	$st = $bdd->prepare("SELECT pe.id_colegio, pe.id_periodo, cl.id, cl.cliente
	                     FROM pedidos pe LEFT JOIN clientes cl ON cl.id = pe.cliente WHERE pe.id = ?");
	$st->execute([(int)$idPedido]);
	$p = $st->fetch();
	if (!$p) return null;
	$c = pedido_cliente($bdd, $p['id_colegio'], $p['id_periodo']);
	if ($c) return $c;
	return $p['id'] ? ['id' => (int)$p['id'], 'cliente' => $p['cliente'], 'origen' => 'pedido'] : null;
}

/** Cliente guardado de una OP si no se puede cambiar (OP de pedidos de venta, directa o agrupada); null si es editable. */
function op_cliente_fijo(PDO $bdd, $idOp) {
	$st = $bdd->prepare("SELECT o.cliente FROM ordenes_pedidos o WHERE o.id = ? AND o.cliente > 0
	                     AND (o.id_pedido > 0 OR EXISTS (SELECT 1 FROM op_pedidos_agrupados a WHERE a.op = o.id))");
	$st->execute([(int)$idOp]);
	$id = $st->fetchColumn();
	return $id ? (int)$id : null;
}

/** Palabras que distinguen a un colegio o cliente: sin "ventas pos", "colegio", "liceo", "sas", etc. */
function cliente_palabras_clave($texto) {
	static $genericas = ['ventas', 'venta', 'pos', 'cuantias', 'menores', 'col', 'colegio', 'inst', 'instituto', 'institucion',
		'educativa', 'eduacativa', 'liceo', 'gimnasio', 'sas', 'ltda', 'eu', 's', 'a', 'de', 'del', 'la', 'el', 'los', 'las', 'y', 'en'];
	$p = array_map(fn($x) => ['ntra' => 'nuestra', 'sra' => 'senora'][$x] ?? $x, pedido_cliente_palabras($texto));
	return array_values(array_unique(array_diff($p, $genericas)));
}

/** true si todas las palabras de $buscadas están en $en (se acepta una letra de diferencia en palabras de 5 o más). */
function cliente_palabras_contenidas(array $buscadas, array $en) {
	if (!$buscadas) return false;
	foreach ($buscadas as $b) {
		if (in_array($b, $en, true)) continue;
		$hay = false;
		if (strlen($b) >= 5) foreach ($en as $e) { if (strlen($e) >= 5 && levenshtein($b, $e) === 1) { $hay = true; break; } }
		if (!$hay) return false;
	}
	return true;
}

/**
 * Clientes que se ofrecen en la pestaña Adopciones de un colegio (2026-12-21), en este orden:
 *  1. los que llevan el nombre del colegio ("VENTAS POS COL ...") o que el colegio ya tuvo en otra adopción;
 *  2. la cuenta de ventas AA{año} del asesor de la zona, o el cliente del distribuidor de la zona;
 *  3. las cuentas compartidas de la zona: las que ya usan 2 o más colegios de esa zona (ej. Arquidiocesana en Cali).
 * Nunca cuentas de muestras ni de otra temporada. Devuelve [['id','cliente'], ...].
 */
function clientes_para_adopcion(PDO $bdd, $idColegio, $idPeriodo) {
	$st = $bdd->prepare("SELECT colegio, cod_zona FROM colegios WHERE id = ?");
	$st->execute([(int)$idColegio]);
	$cole = $st->fetch();
	if (!$cole) return [];
	$st = $bdd->prepare("SELECT periodo FROM periodos WHERE id = ?");
	$st->execute([(int)$idPeriodo]);
	$anio = preg_match('/\d{4}/', (string)$st->fetchColumn(), $m) ? substr($m[0], 2, 2) : '';

	$st = $bdd->prepare("SELECT DISTINCT cliente FROM recursos WHERE id_colegio = ? AND cliente > 0");
	$st->execute([(int)$idColegio]);
	$delColegio = array_flip($st->fetchAll(PDO::FETCH_COLUMN));

	$deZona = [];
	$distribuidores = [];
	if ((string)$cole['cod_zona'] !== '') {
		$st = $bdd->prepare("SELECT r.cliente FROM recursos r JOIN colegios c ON c.id = r.id_colegio
		                     WHERE c.cod_zona = ? AND r.cliente > 0 GROUP BY r.cliente HAVING COUNT(DISTINCT r.id_colegio) >= 2");
		$st->execute([$cole['cod_zona']]);
		$deZona = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
		$st = $bdd->prepare("SELECT CONCAT(nombres, ' ', apellidos) FROM usuarios WHERE cod_zona = ? AND tipo = 6");
		$st->execute([$cole['cod_zona']]);
		$distribuidores = array_map('cliente_palabras_clave', $st->fetchAll(PDO::FETCH_COLUMN));
	}
	$asesor = pedido_cliente_asesor($bdd, $idColegio, $idPeriodo);
	$palabrasCole = cliente_palabras_clave($cole['colegio']);

	$grupos = [1 => [], 2 => [], 3 => []];
	foreach ($bdd->query("SELECT id, cliente FROM clientes WHERE cliente NOT LIKE '%MUESTRA%' ORDER BY cliente")->fetchAll() as $c) {
		$nombre = trim($c['cliente']);
		// Temporada en el nombre: "AA27-..." al inicio, o "... CAL A26", "... SAS 2026" al final.
		if (preg_match('/^AA(\d{2})/i', $nombre, $m) && $m[1] !== $anio) continue;
		if (preg_match('/\b(?:[AB]|20|[AB]20)(\d{2})$/i', $nombre, $m) && $m[1] !== $anio) continue;
		$palabras = cliente_palabras_clave($nombre);
		$grupo = 0;
		if (isset($delColegio[$c['id']]) || cliente_palabras_contenidas($palabras, $palabrasCole)) $grupo = 1;
		elseif ($asesor && $asesor['id'] === (int)$c['id']) $grupo = 2;
		else {
			foreach ($distribuidores as $d) {
				if (cliente_palabras_contenidas($d, $palabras) || (count($palabras) >= 2 && cliente_palabras_contenidas($palabras, $d))) $grupo = 2;
			}
			if (!$grupo && isset($deZona[$c['id']])) $grupo = 3;
		}
		if ($grupo) $grupos[$grupo][] = ['id' => (int)$c['id'], 'cliente' => $nombre];
	}
	return array_merge(...$grupos);
}
