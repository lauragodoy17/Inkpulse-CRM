<?php
/**
 * Armado de paquetes por grado para colegios con Tipo de adopción = Paquetes/Ambos.
 * Ver tabla `paquetes_colegio` (un registro por colegio+periodo+grado) y
 * `paquetes_colegio_libros` (detalle de títulos adoptados que componen cada paquete).
 */

/**
 * Resuelve empresa/zona/responsable de un colegio a partir de su cod_zona, con la
 * MISMA convención que ya usa `php/colegios_tabla.php` (la fuente de verdad del
 * listado principal de colegios): se busca el usuario cuyo cod_zona coincide con
 * el del colegio; si su tipo es Promotor/Administrador/Jefe Comercial (1, 3, 10),
 * la "empresa" es lo que hay antes de la "/" en `zonas.zona` (ej. "EUREKA") y el
 * responsable es ese usuario. Si no hay usuario asignado a esa zona, devuelve null
 * (colegio sin empresa/responsable asignado).
 */
function resolver_empresa_colegio(PDO $bdd, $cod_zona) {
	$cod_zona = trim((string)$cod_zona);
	if ($cod_zona === '' || $cod_zona === '0') return null;

	$req = $bdd->prepare("SELECT z.zona, CONCAT(u.nombres,' ',u.apellidos) AS promotor, u.tipo
	                       FROM zonas z JOIN usuarios u ON z.codigo = u.cod_zona
	                       WHERE z.codigo = ?");
	$req->execute([$cod_zona]);
	$row = $req->fetch(PDO::FETCH_ASSOC);
	if (!$row) return null;

	if (in_array((int)$row['tipo'], [1, 3, 10], true)) {
		$partes = explode('/', $row['zona'], 2);
		return [
			'empresa'     => trim($partes[0]),
			'zona'        => trim($partes[1] ?? ''),
			'responsable' => $row['promotor'],
		];
	}

	// Otros tipos (ej. 6 = Distribuidor): la zona no tiene el formato "EMPRESA/subzona",
	// es directamente el nombre de la empresa/distribuidor.
	return [
		'empresa'     => trim($row['zona']),
		'zona'        => '',
		'responsable' => $row['promotor'],
	];
}

/**
 * true si el colegio (según su cod_zona) es de un promotor Eureka (usuarios.tipo=3)
 * o de Héctor Morales (usuarios.id=69) — el criterio "eureka" pedido explícitamente
 * por el usuario para el selector del reporte y el filtro de datos. Usado por
 * obtener_datos_reporte_paquetes() para decidir qué colegios entran al reporte.
 */
function es_colegio_eureka(PDO $bdd, $cod_zona) {
	$cod_zona = trim((string)$cod_zona);
	if ($cod_zona === '' || $cod_zona === '0') return false;

	$req = $bdd->prepare("SELECT id, tipo FROM usuarios WHERE cod_zona = ? LIMIT 1");
	$req->execute([$cod_zona]);
	$row = $req->fetch(PDO::FETCH_ASSOC);
	if (!$row) return false;

	return (int)$row['tipo'] === 3 || (int)$row['id'] === 69;
}

/**
 * true si la sesión activa puede ver/usar el "Tipo de adopción" y el armado de paquetes:
 * Administrador (tipo=1), asesores (tipo=3) y Héctor Morales (id=69). Los asesores se
 * habilitaron el 2026-10-20 (antes estaba oculto para ellos); las fichas técnicas siguen
 * aparte, ver puede_ver_fichas_paquete().
 */
function puede_usar_tipo_adopcion() {
	return in_array((int)($_SESSION['tipo'] ?? 0), [1,2,3], true) || ((int)($_SESSION['id'] ?? 0) === 69);
}

/**
 * true si la sesión puede ver las fichas técnicas de los paquetes (ficha_paquete.php, su PDF y
 * el "Reporte Paquetes"): usuarios tipo 1 y tipo 2. Héctor Morales (id=69) solo arma los
 * paquetes, no ve las fichas — pedido por la usuaria 2026-10-20.
 */
function puede_ver_fichas_paquete() {
	return in_array((int)($_SESSION['tipo'] ?? 0), [1, 2], true) && (int)($_SESSION['id'] ?? 0) !== 69;
}

/**
 * true si el Tipo de adopción es "Paquetes" (tipos_adopciones.id=2). Las
 * funcionalidades exclusivas de "Paquetes" (piso del precio redondeado, ISBN en
 * el detalle de los paquetes, fichas técnicas) solo corren con este tipo; con
 * "Ambos" o "Libros Sueltos" todo sigue como antes.
 */
function es_tipo_adop_paquetes($tipo_adop) {
	return (int)$tipo_adop === 2;
}

/**
 * true si el precio redondeado del paquete tiene piso (ver precio_minimo_paquete()): "Paquetes" (2)
 * y, desde 2026-11-18 (pedido de la usuaria), también "Ambos" (3).
 */
function tipo_adop_con_precio_minimo($tipo_adop) {
	return in_array((int)$tipo_adop, [2, 3], true);
}

/**
 * true si el precio redondeado de cada paquete es OBLIGATORIO: "Paquetes" (2) y "Ambos" (3) (2026-11-24, la usuaria).
 */
function tipo_adop_precio_obligatorio($tipo_adop) {
	return in_array((int)$tipo_adop, [2, 3], true);
}

/** Nombres de los paquetes del colegio+periodo sin sobrecosto por paquete (0 cuenta como digitado). */
function paquetes_sin_sobrecosto(PDO $bdd, $id_colegio, $id_periodo) {
	$st = $bdd->prepare("SELECT paquete FROM paquetes_colegio WHERE id_colegio = ? AND id_periodo = ? AND sobrecosto IS NULL ORDER BY id_grado, numero");
	$st->execute([(int)$id_colegio, (int)$id_periodo]);
	return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * ¿Qué títulos llevan "Sobrecosto por libro" según el Tipo de adopción? (2026-12-01)
 * 'todos' = Libros sueltos o sin tipo (como siempre); 'ninguno' = Paquetes (el sobrecosto va por paquete);
 * 'sueltos' = Ambos (solo los marcados como "Libro suelto"; los que solo van en paquete no lo piden).
 */
function tipo_adop_sobrecosto_libro($tipo_adop) {
	$tipo_adop = (int)$tipo_adop;
	if ($tipo_adop === 2) return 'ninguno';
	if ($tipo_adop === 3) return 'sueltos';
	return 'todos';
}

/** Nombres de los paquetes del colegio+periodo sin precio redondeado. */
function paquetes_sin_precio_redondeado(PDO $bdd, $id_colegio, $id_periodo) {
	$st = $bdd->prepare("SELECT paquete FROM paquetes_colegio WHERE id_colegio = ? AND id_periodo = ? AND precio_redondeado IS NULL ORDER BY id_grado, numero");
	$st->execute([(int)$id_colegio, (int)$id_periodo]);
	return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * true si el Tipo de adopción genera fichas técnicas: "Paquetes" (2) y "Ambos" (3).
 * Con "Ambos" la ficha incluye solo los libros que quedaron en el paquete.
 */
function tipo_adop_con_fichas($tipo_adop) {
	return in_array((int)$tipo_adop, [2, 3], true);
}

/** Tipo de adopción guardado en `recursos` para un colegio+periodo (0 si no hay). */
function tipo_adop_guardado(PDO $bdd, $id_colegio, $id_periodo) {
	$req = $bdd->prepare("SELECT tipo_adop FROM recursos WHERE id_colegio=? AND id_periodo=?");
	$req->execute([(int)$id_colegio, (int)$id_periodo]);
	return (int)($req->fetchColumn() ?: 0);
}

/** Nombre de un Tipo de adopción para el historial. */
function tipo_adop_nombre(PDO $bdd, $tipo_adop) {
	$req = $bdd->prepare("SELECT tipo FROM tipos_adopciones WHERE id=?");
	$req->execute([(int)$tipo_adop]);
	return (string)($req->fetchColumn() ?: 'Sin definir');
}

/** Precio de paquete como se muestra en el historial. */
function paquete_precio_historial($precio) {
	$precio = (float)$precio;
	return '$' . number_format($precio, abs($precio - round($precio)) >= 0.005 ? 2 : 0, ',', '.');
}

/** Paquetes guardados de un colegio+periodo: ['grado-número' => ['paquete', 'precio_final']]. Base para comparar en el historial. */
function paquetes_precios_actuales(PDO $bdd, $id_colegio, $id_periodo) {
	$req = $bdd->prepare("SELECT id_grado, numero, paquete, precio_final FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=?");
	$req->execute([(int)$id_colegio, (int)$id_periodo]);
	$res = [];
	foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $p) {
		$res[$p['id_grado'] . '-' . $p['numero']] = ['paquete' => $p['paquete'], 'precio_final' => (float)$p['precio_final']];
	}
	return $res;
}

/**
 * Registra en el historial del colegio (pestaña Historial) cada paquete cuyo precio final cambió entre dos fotos de
 * paquetes_precios_actuales(), también los creados y los eliminados. Pedido de la usuaria 2026-11-04.
 * Requiere php/registrar_historial.php cargado.
 */
function historial_precios_paquetes(PDO $bdd, $id_colegio, $id_usuario, array $antes, array $despues) {
	foreach ($antes + $despues as $clave => $p) {
		$a = $antes[$clave] ?? null;
		$d = $despues[$clave] ?? null;
		if ($a && $d && abs($a['precio_final'] - $d['precio_final']) < 0.005) continue;
		registrar_historial($bdd, $id_colegio, $id_usuario, 'Adopciones', 'Precio del paquete - ' . $p['paquete'],
			$a ? paquete_precio_historial($a['precio_final']) : 'Sin paquete',
			$d ? paquete_precio_historial($d['precio_final']) : 'Paquete eliminado');
	}
}

/**
 * Menor precio redondeado permitido para un paquete: como máximo $1.000 por debajo
 * del precio original (sumatoria de precios netos), y redondeado al múltiplo de
 * $1.000 inmediatamente superior. Ej.: 765.890 → 765.000; 675.000 → 674.000.
 * La misma fórmula está replicada en JS en ajax/tab_adopciones.php (validación
 * de frontend); ajax/guardar_precio_paquete.php es la validación que manda.
 */
function precio_minimo_paquete($precio_original) {
	// En centavos enteros para no arrastrar errores de punto flotante.
	$centavos = (int)round((float)$precio_original * 100) - 100000;
	if ($centavos <= 0) return 0.0;
	return (float)(intdiv($centavos + 99999, 100000) * 1000);
}

function crear_tablas_paquetes(PDO $bdd) {
	static $listo = false; // una vez por petición (cada ALTER/CREATE hace commit implícito)
	if ($listo) return;
	$listo = true;
	$bdd->exec("CREATE TABLE IF NOT EXISTS paquetes_colegio (
		id INT AUTO_INCREMENT PRIMARY KEY,
		id_periodo INT NOT NULL,
		id_colegio INT NOT NULL,
		id_grado INT NOT NULL,
		paquete VARCHAR(150) NOT NULL,
		codigo VARCHAR(30) NOT NULL,
		cantidad_titulos INT NOT NULL DEFAULT 0,
		precio_neto_sumado DECIMAL(12,2) NOT NULL DEFAULT 0,
		precio_redondeado DECIMAL(12,2) NULL,
		precio_final DECIMAL(12,2) NOT NULL DEFAULT 0,
		numero TINYINT NOT NULL DEFAULT 1,
		created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		UNIQUE KEY uniq_colegio_periodo_grado_num (id_colegio, id_periodo, id_grado, numero)
	) ENGINE=InnoDB");

	// Con Tipo de adopción "Ambos" cada curso puede tener un SEGUNDO paquete (pedido por la
	// usuaria 2026-10-20): `numero` = 1 o 2, y la clave única pasa a incluirlo. Los paquetes
	// que ya existían quedan como paquete 1.
	try { $bdd->exec("ALTER TABLE paquetes_colegio ADD COLUMN numero TINYINT NOT NULL DEFAULT 1 AFTER precio_final"); } catch (Exception $e) {}
	// Sobrecosto por paquete (2026-12-01, la usuaria): con Tipo de adopción "Paquetes" o "Ambos" el sobrecosto de los libros
	// que van en paquete se digita una sola vez por paquete (no por libro). Con "Ambos", los libros marcados como
	// "Libro suelto" siguen llevando su sobrecosto por libro (presupuestos.sobrecosto). recalcular_paquetes_colegio()
	// no toca esta columna, así que se conserva entre guardados mientras el paquete (grado + número) exista.
	if (!$bdd->query("SHOW COLUMNS FROM paquetes_colegio LIKE 'sobrecosto'")->fetch()) {
		try { $bdd->exec("ALTER TABLE paquetes_colegio ADD COLUMN sobrecosto DECIMAL(12,2) NULL DEFAULT NULL"); } catch (Exception $e) {}
	}
	if ($bdd->query("SHOW INDEX FROM paquetes_colegio WHERE Key_name = 'uniq_colegio_periodo_grado'")->fetch()) {
		$bdd->exec("ALTER TABLE paquetes_colegio DROP INDEX uniq_colegio_periodo_grado,
		            ADD UNIQUE KEY uniq_colegio_periodo_grado_num (id_colegio, id_periodo, id_grado, numero)");
	}

	$bdd->exec("CREATE TABLE IF NOT EXISTS paquetes_colegio_libros (
		id INT AUTO_INCREMENT PRIMARY KEY,
		id_paquete INT NOT NULL,
		id_presupuesto INT NOT NULL,
		id_libro INT NOT NULL,
		precio_neto DECIMAL(12,2) NOT NULL DEFAULT 0,
		KEY idx_paquete (id_paquete),
		FOREIGN KEY (id_paquete) REFERENCES paquetes_colegio(id) ON DELETE CASCADE
	) ENGINE=InnoDB");

	// Marca si un título adoptado debe entrar al paquete de su grado cuando el
	// Tipo de adopción es "Ambos" (con "Paquetes" solo, todo lo adoptado entra,
	// esta bandera no se consulta). Por defecto en 1 para no cambiar el
	// comportamiento de nada existente.
	try { $bdd->exec("ALTER TABLE presupuestos ADD COLUMN en_paquete TINYINT(1) NOT NULL DEFAULT 1"); } catch (Exception $e) {}
	// Igual que en_paquete, pero para el segundo paquete del curso (solo "Ambos"). Arranca en
	// 0: el segundo paquete solo existe si el usuario le marca libros.
	try { $bdd->exec("ALTER TABLE presupuestos ADD COLUMN en_paquete2 TINYINT(1) NOT NULL DEFAULT 0"); } catch (Exception $e) {}
	// Con Tipo de adopción "Ambos": si el título también se vende suelto (independiente
	// de en_paquete — un título puede estar en el paquete y además venderse suelto).
	// Con los otros tipos no se consulta. Por defecto en 0: el usuario marca
	// explícitamente qué libros se venden sueltos.
	try { $bdd->exec("ALTER TABLE presupuestos ADD COLUMN venta_suelta TINYINT(1) NOT NULL DEFAULT 0"); } catch (Exception $e) {}
	// La primera versión de la columna se creó con DEFAULT 1 (todo marcado como suelto)
	// antes de que se pidiera que arrancara vacía; se corrige una sola vez (después el
	// default ya es 0 y esto no vuelve a correr).
	$default_vs = $bdd->query("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
	                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'presupuestos' AND COLUMN_NAME = 'venta_suelta'")->fetchColumn();
	if ($default_vs !== false && trim((string)$default_vs, "'") === '1') {
		$bdd->exec("ALTER TABLE presupuestos MODIFY COLUMN venta_suelta TINYINT(1) NOT NULL DEFAULT 0");
		$bdd->exec("UPDATE presupuestos SET venta_suelta = 0");
	}
}

/**
 * Código de "curso" que se inserta en el código del paquete, entre el DANE y el año:
 * número de grado a 2 dígitos (01=Primero ... 11=Once); preescolar con siglas.
 */
function codigo_curso_para_grado($id_grado) {
	static $map = [
		1 => 'PJ', 2 => 'JA', 3 => 'TR',
		4 => '01', 5 => '02', 6 => '03', 7 => '04', 8 => '05', 9 => '06',
		10 => '07', 11 => '08', 12 => '09', 13 => '10', 14 => '11',
	];
	return $map[(int)$id_grado] ?? ('G' . (int)$id_grado);
}

/**
 * Agrupa filas de presupuestos (ya traídas de BD, con las columnas que arman
 * las dos consultas de abajo) por grado real, resolviendo el grado de las áreas
 * objetivas (cod_area lleno) vía id_grado_otro en vez de libros.id_grado (que
 * para esas filas siempre queda en 17="Otro", no es el grado real).
 *
 * Devuelve [id_grado => ['titulos' => [{id_presupuesto, id_libro, libro, precio_neto, en_paquete}], 'suma' => float]]
 */
function _agrupar_filas_presupuesto_por_grado(array $filas) {
	$grupos = [];
	foreach ($filas as $f) {
		$id_grado_real = ($f['cod_area'] !== '' && (int)$f['id_grado_otro'] > 0)
			? (int)$f['id_grado_otro']
			: (int)$f['libro_grado'];
		if ($id_grado_real <= 0) continue;

		$descuento_usado = ((float)$f['tasa_compra_d'] != 0.0) ? (float)$f['descuento_d'] : (float)$f['descuento'];
		$precio_neto = round((float)$f['precio'] - ((float)$f['precio'] * $descuento_usado), 2);

		if (!isset($grupos[$id_grado_real])) $grupos[$id_grado_real] = ['titulos' => [], 'suma' => 0.0];
		$grupos[$id_grado_real]['titulos'][] = [
			'id_presupuesto'      => (int)$f['id_presupuesto'],
			'id_libro'            => (int)$f['id_libro'],
			'libro'               => $f['libro'],
			'isbn'                => (string)$f['isbn'],
			'precio'              => (float)$f['precio'],
			'precio_neto'         => $precio_neto,
			'precio_venta_padre'  => (float)$f['precio_venta_final'],
			'en_paquete'          => (int)$f['en_paquete'] === 1,
			'en_paquete2'         => (int)$f['en_paquete2'] === 1,
			'venta_suelta'        => (int)$f['venta_suelta'] === 1,
		];
		$grupos[$id_grado_real]['suma'] += $precio_neto;
	}
	return $grupos;
}

const _SQL_COLUMNAS_TITULO_PAQUETE = "p.id AS id_presupuesto, p.id_libro, p.cod_area, p.precio, p.descuento, p.descuento_d, p.tasa_compra_d, p.en_paquete, p.en_paquete2, p.venta_suelta, p.precio_venta_final,
	               l.libro, l.isbn, l.id_grado AS libro_grado,
	               (SELECT ao.id_grado_otro FROM areas_objetivas ao
	                WHERE ao.codigo = p.cod_area AND ao.id_colegio = p.id_colegio AND ao.id_periodo = p.id_periodo
	                LIMIT 1) AS id_grado_otro
	        FROM presupuestos p
	        JOIN libros l ON l.id = p.id_libro";

/**
 * Títulos actualmente adoptados (presupuestos.definido=1) de un colegio+periodo,
 * agrupados por grado real. El lookup de id_grado_otro va como subconsulta escalar
 * (no JOIN) porque varios títulos de una misma área objetiva comparten el mismo
 * `codigo` — un JOIN normal multiplicaría cada presupuesto una vez por cada
 * título hermano con ese código.
 */
function titulos_adoptados_por_grado(PDO $bdd, $id_colegio, $id_periodo) {
	$sql = "SELECT " . _SQL_COLUMNAS_TITULO_PAQUETE . " WHERE p.id_colegio = ? AND p.id_periodo = ? AND p.definido = 1";
	$req = $bdd->prepare($sql);
	$req->execute([(int)$id_colegio, (int)$id_periodo]);
	return _agrupar_filas_presupuesto_por_grado($req->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Igual que titulos_adoptados_por_grado(), pero filtrando por un set explícito de
 * ids de presupuesto en vez de `definido=1` en BD — para previsualizar paquetes con
 * la selección de checkboxes que el usuario tiene en pantalla antes de guardar.
 */
function titulos_por_ids_agrupados(PDO $bdd, $id_colegio, $id_periodo, array $ids) {
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($v) { return $v > 0; })));
	if (!$ids) return [];

	$in = implode(',', $ids);
	$sql = "SELECT " . _SQL_COLUMNAS_TITULO_PAQUETE . " WHERE p.id_colegio = ? AND p.id_periodo = ? AND p.id IN ($in)";
	$req = $bdd->prepare($sql);
	$req->execute([(int)$id_colegio, (int)$id_periodo]);
	return _agrupar_filas_presupuesto_por_grado($req->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Con Tipo de adopción "Ambos": títulos marcados como "Libro suelto"
 * (presupuestos.venta_suelta=1), estén o no también en el paquete.
 *
 * Con los otros tipos: títulos adoptados que NO quedaron incluidos en ningún paquete ya guardado
 * (es decir, no aparecen en `paquetes_colegio_libros` para ningún paquete de
 * ese colegio+periodo) — los "libros sueltos". Se compara contra lo REALMENTE
 * guardado, no contra el flag `en_paquete` solo, porque con Tipo de adopción
 * "Paquetes" (2) ese flag se ignora al armar los paquetes (entra todo lo
 * adoptado) y podría quedar en 0 de un cambio de tipo anterior sin que eso
 * signifique que el título esté realmente suelto.
 *
 * Devuelve una lista plana (no agrupada) de {grado, libro, precio_neto, precio_venta_padre, en_paquete},
 * ordenada por grado.
 */
function titulos_sueltos(PDO $bdd, $id_colegio, $id_periodo) {
	$id_colegio = (int)$id_colegio;
	$id_periodo = (int)$id_periodo;

	$grupos = titulos_adoptados_por_grado($bdd, $id_colegio, $id_periodo);
	if (!$grupos) return [];

	// Con "Ambos", "suelto" es lo que el usuario marcó en la columna "Libro suelto"
	// (presupuestos.venta_suelta), que puede coincidir con estar en el paquete.
	$es_ambos = tipo_adop_guardado($bdd, $id_colegio, $id_periodo) === 3;

	$req_en_paq = $bdd->prepare("SELECT pl.id_presupuesto FROM paquetes_colegio_libros pl
	                              JOIN paquetes_colegio pc ON pc.id = pl.id_paquete
	                              WHERE pc.id_colegio = ? AND pc.id_periodo = ?");
	$req_en_paq->execute([$id_colegio, $id_periodo]);
	$en_algun_paquete = array_flip(array_map('intval', $req_en_paq->fetchAll(PDO::FETCH_COLUMN)));

	$grados_map = [];
	foreach ($bdd->query("SELECT id, grado FROM grados") as $g) $grados_map[(int)$g['id']] = $g['grado'];

	ksort($grupos);

	$out = [];
	foreach ($grupos as $id_grado => $g) {
		$nombre_grado = $grados_map[$id_grado] ?? ('Grado ' . $id_grado);
		foreach ($g['titulos'] as $t) {
			$en_paquete = isset($en_algun_paquete[$t['id_presupuesto']]);
			if ($es_ambos ? !$t['venta_suelta'] : $en_paquete) continue;
			$out[] = [
				'grado'              => $nombre_grado,
				'libro'              => $t['libro'],
				'precio_neto'        => $t['precio_neto'],
				'precio_venta_padre' => $t['precio_venta_padre'],
				'en_paquete'         => $en_paquete,
			];
		}
	}
	return $out;
}

/**
 * Arma la lista de paquetes (paquete, código, cantidad, precio neto sumado,
 * precio redondeado ya guardado si existe, precio final) a partir de un conjunto
 * ya agrupado por grado (salida de cualquiera de las dos funciones de arriba),
 * aplicando el filtro de selección de "Ambos" y el precio_redondeado persistido.
 * No escribe nada en BD — la usan tanto la previsualización como el recálculo real.
 */
function _armar_lista_paquetes(PDO $bdd, $id_colegio, $id_periodo, array $grupos_todos, $tipo_adop) {
	$tipo_adop = (int)$tipo_adop;

	// Un paquete por curso; con "Ambos" (3) cada curso puede tener además un paquete 2 (los
	// libros marcados en la columna "Paquete 2"; un libro puede estar en los dos).
	// Clave "GGG-N" (grado a 3 dígitos + número de paquete) para que el orden sea curso y luego paquete.
	$grupos = [];
	foreach ($grupos_todos as $id_grado => $g) {
		foreach ([1, 2] as $numero) {
			if ($tipo_adop === 3) {
				$campo = $numero === 1 ? 'en_paquete' : 'en_paquete2';
				$titulos = array_values(array_filter($g['titulos'], function ($t) use ($campo) { return !empty($t[$campo]); }));
			} else {
				if ($numero === 2) continue;
				$titulos = $g['titulos'];
			}
			if (!$titulos) continue;
			$grupos[sprintf('%03d-%d', $id_grado, $numero)] = [
				'id_grado' => (int)$id_grado,
				'numero'   => $numero,
				'titulos'  => $titulos,
				'suma'     => array_sum(array_column($titulos, 'precio_neto')),
			];
		}
	}
	if (!$grupos) return [];

	$req_col = $bdd->prepare("SELECT dane FROM colegios WHERE id=?");
	$req_col->execute([$id_colegio]);
	$dane = trim((string)$req_col->fetchColumn());

	$req_per = $bdd->prepare("SELECT periodo FROM periodos WHERE id=?");
	$req_per->execute([$id_periodo]);
	$anio = substr((string)$req_per->fetchColumn(), 0, 4);

	$grados_map = [];
	foreach ($bdd->query("SELECT id, grado FROM grados") as $g) $grados_map[(int)$g['id']] = $g['grado'];

	// Paquete ya guardado para ese grado y número (si existe), para no perder su id ni su
	// precio_redondeado ni en el recálculo real ni en la previsualización.
	$req_ex = $bdd->prepare("SELECT id, id_grado, numero, precio_neto_sumado, precio_redondeado, sobrecosto FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=?");
	$req_ex->execute([$id_colegio, $id_periodo]);
	$existentes = [];
	foreach ($req_ex->fetchAll(PDO::FETCH_ASSOC) as $e) $existentes[sprintf('%03d-%d', $e['id_grado'], $e['numero'])] = $e;

	ksort($grupos);

	$out = [];
	foreach ($grupos as $clave => $g) {
		$id_grado = $g['id_grado'];
		$numero = $g['numero'];
		$nombre_grado = $grados_map[$id_grado] ?? ('Grado ' . $id_grado);
		$suma = round($g['suma'], 2);
		$existente = $existentes[$clave] ?? null;
		$precio_redondeado = $existente ? $existente['precio_redondeado'] : null;
		$precio_final = ($precio_redondeado !== null) ? (float)$precio_redondeado : $suma;

		$out[$clave] = [
			'id_paquete'         => $existente ? (int)$existente['id'] : null,
			'id_grado'           => $id_grado,
			'numero'             => $numero,
			'paquete'            => 'Paquete ' . $nombre_grado . ($numero === 2 ? ' - 2' : ''),
			// El segundo paquete lleva "-2" al final del código.
			'codigo'             => $dane . codigo_curso_para_grado($id_grado) . $anio . ($numero === 2 ? '-2' : ''),
			'titulos'            => $g['titulos'],
			'cantidad_titulos'   => count($g['titulos']),
			'precio_neto_sumado' => $suma,
			// Sumatoria guardada del paquete (null si aún no existe): si difiere de la mostrada hay cambios sin guardar
			// (descuentos o libros) y el precio se deja pendiente para "Guardar cambios" (2026-11-24).
			'suma_guardada'      => $existente ? round((float)$existente['precio_neto_sumado'], 2) : null,
			'precio_redondeado'  => $precio_redondeado !== null ? (float)$precio_redondeado : null,
			'precio_final'       => $precio_final,
			// Sobrecosto por paquete ya guardado (null = sin digitar o paquete nuevo).
			'sobrecosto'         => ($existente && $existente['sobrecosto'] !== null) ? (float)$existente['sobrecosto'] : null,
			// Piso del precio redondeado (aplica con Tipo de adopción "Paquetes" y "Ambos",
			// ver precio_minimo_paquete()); se calcula sobre la sumatoria YA GUARDADA,
			// que es contra la que valida ajax/guardar_precio_paquete.php.
			// Sin guardar todavía: sobre la sumatoria de la previsualización (la misma que quedará
			// guardada al dar "Guardar cambios").
			// 2026-11-18: con un paquete ya guardado se toma la MAYOR entre la sumatoria guardada y la
			// que se está mostrando, para que el "Mínimo" nunca quede por debajo de lo que se ve en
			// "Precio neto (sumatoria)" cuando se agregan libros sin guardar todavía.
			// 2026-11-24: siempre sobre la sumatoria mostrada. Si es igual a la guardada da lo mismo que antes; si difiere
			// (cambios sin guardar) el precio queda pendiente y php/guardar_definicion.php lo valida contra la sumatoria
			// recalculada al guardar, que es esta misma.
			'precio_minimo'      => precio_minimo_paquete($suma),
		];
	}
	return $out;
}

/**
 * Previsualiza los paquetes que resultarían de una selección de checkboxes AÚN NO
 * guardada (definidos = ids de presupuesto actualmente marcados como "Adopción" en
 * pantalla, en_paquete = ids actualmente marcados en el panel de selección). No
 * escribe nada en BD. Devuelve una lista indexada (para JSON), no asociativa por
 * grado.
 */
function construir_preview_paquetes(PDO $bdd, $id_colegio, $id_periodo, array $ids_definidos, array $ids_en_paquete, $tipo_adop, array $ids_en_paquete2 = [], array $descuentos = []) {
	// $descuentos (2026-11-24): [id_presupuesto => descuento en fracción] escrito en pantalla y aún sin guardar; el precio
	// neto de esos títulos (y la sumatoria del paquete) se calcula con él, para ver el neto en tiempo real.
	$id_colegio = (int)$id_colegio;
	$id_periodo = (int)$id_periodo;
	$tipo_adop  = (int)$tipo_adop;
	if ($id_colegio <= 0 || $id_periodo <= 0 || !in_array($tipo_adop, [2, 3], true)) return [];

	$grupos_todos = titulos_por_ids_agrupados($bdd, $id_colegio, $id_periodo, $ids_definidos);

	// Sobrescribe en_paquete con la selección EN PANTALLA (aún no guardada en BD).
	$set_en_paquete = array_flip(array_filter(array_map('intval', $ids_en_paquete), function ($v) { return $v > 0; }));
	$set_en_paquete2 = array_flip(array_filter(array_map('intval', $ids_en_paquete2), function ($v) { return $v > 0; }));
	foreach ($grupos_todos as $id_grado => $g) {
		foreach ($grupos_todos[$id_grado]['titulos'] as $i => $t) {
			$grupos_todos[$id_grado]['titulos'][$i]['en_paquete'] = isset($set_en_paquete[$t['id_presupuesto']]);
			$grupos_todos[$id_grado]['titulos'][$i]['en_paquete2'] = isset($set_en_paquete2[$t['id_presupuesto']]);
			if (isset($descuentos[$t['id_presupuesto']])) {
				$grupos_todos[$id_grado]['titulos'][$i]['precio_neto'] = round($t['precio'] - $t['precio'] * (float)$descuentos[$t['id_presupuesto']], 2);
			}
		}
	}

	return array_values(_armar_lista_paquetes($bdd, $id_colegio, $id_periodo, $grupos_todos, $tipo_adop));
}

/**
 * Recalcula los paquetes por grado de un colegio+periodo a partir de los títulos
 * actualmente adoptados (presupuestos.definido=1) y GUARDA el resultado. Solo arma
 * paquetes si el Tipo de adopción guardado en `recursos` es Paquetes (2) o Ambos (3);
 * si es Libros Sueltos (1) o no está definido, borra cualquier paquete existente.
 *
 * Con "Paquetes" (2), todos los títulos adoptados de un grado entran al paquete.
 * Con "Ambos" (3), solo entran los títulos marcados con presupuestos.en_paquete=1
 * (selección manual del usuario) — un grado sin ningún título seleccionado no
 * genera paquete.
 *
 * El precio_redondeado que el usuario haya guardado manualmente para un grado
 * se conserva entre recálculos; si no hay uno, precio_final = precio_neto_sumado.
 *
 * El código de cada paquete es DANE del colegio + código de curso del grado +
 * año del periodo (ej. "311001033366" + "04" + "2027").
 */
function recalcular_paquetes_colegio(PDO $bdd, $id_colegio, $id_periodo) {
	crear_tablas_paquetes($bdd);

	$id_colegio = (int)$id_colegio;
	$id_periodo = (int)$id_periodo;
	if ($id_colegio <= 0 || $id_periodo <= 0) return;

	$req_tipo = $bdd->prepare("SELECT tipo_adop FROM recursos WHERE id_colegio=? AND id_periodo=?");
	$req_tipo->execute([$id_colegio, $id_periodo]);
	$tipo_adop = (int)($req_tipo->fetchColumn() ?: 0);

	// Solo Paquetes (2) o Ambos (3) generan paquetes por grado.
	if ($tipo_adop !== 2 && $tipo_adop !== 3) {
		$req_del = $bdd->prepare("DELETE FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=?");
		$req_del->execute([$id_colegio, $id_periodo]);
		return;
	}

	$grupos_todos = titulos_adoptados_por_grado($bdd, $id_colegio, $id_periodo);
	$paquetes = _armar_lista_paquetes($bdd, $id_colegio, $id_periodo, $grupos_todos, $tipo_adop);

	// Borra los paquetes (grado + número) que ya no tienen ningún título seleccionado/adoptado.
	$req_ex = $bdd->prepare("SELECT id, id_grado, numero FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=?");
	$req_ex->execute([$id_colegio, $id_periodo]);
	$a_borrar = [];
	foreach ($req_ex->fetchAll(PDO::FETCH_ASSOC) as $e) {
		if (!isset($paquetes[sprintf('%03d-%d', $e['id_grado'], $e['numero'])])) $a_borrar[] = (int)$e['id'];
	}
	if ($a_borrar) {
		$bdd->exec("DELETE FROM paquetes_colegio WHERE id IN (" . implode(',', $a_borrar) . ")");
	}

	$upsert = $bdd->prepare("INSERT INTO paquetes_colegio
			(id_periodo, id_colegio, id_grado, numero, paquete, codigo, cantidad_titulos, precio_neto_sumado, precio_redondeado, precio_final)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		ON DUPLICATE KEY UPDATE
			paquete = VALUES(paquete),
			codigo = VALUES(codigo),
			cantidad_titulos = VALUES(cantidad_titulos),
			precio_neto_sumado = VALUES(precio_neto_sumado),
			precio_redondeado = VALUES(precio_redondeado),
			precio_final = VALUES(precio_final),
			updated_at = NOW()");

	// 2026-11-18: el precio redondeado se conserva entre recálculos, pero si al cambiar los libros la
	// sumatoria sube y ese precio queda por debajo del mínimo (máximo $1.000 menos, ver
	// precio_minimo_paquete()), se descarta y el paquete vuelve a la sumatoria hasta que se defina otro.
	// Caso real: paquete con sumatoria $87.750 que conservaba el precio $58.000 de cuando tenía menos libros.
	foreach ($paquetes as $k => $p) {
		if ($p['precio_redondeado'] !== null && tipo_adop_con_precio_minimo($tipo_adop)
		    && $p['precio_redondeado'] < precio_minimo_paquete($p['precio_neto_sumado'])) {
			$paquetes[$k]['precio_redondeado'] = null;
			$paquetes[$k]['precio_final'] = $p['precio_neto_sumado'];
		}
	}

	$req_id_paq = $bdd->prepare("SELECT id FROM paquetes_colegio WHERE id_colegio=? AND id_periodo=? AND id_grado=? AND numero=?");
	$del_lib = $bdd->prepare("DELETE FROM paquetes_colegio_libros WHERE id_paquete=?");
	$ins_lib = $bdd->prepare("INSERT INTO paquetes_colegio_libros (id_paquete, id_presupuesto, id_libro, precio_neto) VALUES (?, ?, ?, ?)");

	foreach ($paquetes as $p) {
		$upsert->execute([$id_periodo, $id_colegio, $p['id_grado'], $p['numero'], $p['paquete'], $p['codigo'], $p['cantidad_titulos'], $p['precio_neto_sumado'], $p['precio_redondeado'], $p['precio_final']]);

		$req_id_paq->execute([$id_colegio, $id_periodo, $p['id_grado'], $p['numero']]);
		$id_paquete = (int)$req_id_paq->fetchColumn();
		if ($id_paquete <= 0) continue;

		$del_lib->execute([$id_paquete]);
		foreach ($p['titulos'] as $t) {
			$ins_lib->execute([$id_paquete, $t['id_presupuesto'], $t['id_libro'], $t['precio_neto']]);
		}
	}
}

/**
 * Datos para "Reporte Paquetes" (módulo de Informes): un renglón por libro dentro
 * de cada paquete guardado, de colegios cuyo promotor asignado es tipo=3 o es
 * Héctor Morales (id=69) — ver es_colegio_eureka() — para el periodo dado. Si
 * $id_usuario > 0, se restringe a los colegios de la zona de ese usuario.
 */
function obtener_datos_reporte_paquetes(PDO $bdd, $id_periodo, $id_usuario) {
	$id_periodo = (int)$id_periodo;
	$id_usuario = (int)$id_usuario;

	$cod_zona_usuario = null;
	if ($id_usuario > 0) {
		$req_u = $bdd->prepare("SELECT cod_zona FROM usuarios WHERE id=?");
		$req_u->execute([$id_usuario]);
		$cod_zona_usuario = $req_u->fetchColumn();
		if ($cod_zona_usuario === false) return [];
	}

	$sql = "SELECT co.cod_zona, co.dane, co.colegio,
	               g.id AS id_grado, g.grado, pc.codigo AS codigo_paquete,
	               pc.precio_neto_sumado, pc.precio_redondeado, pc.precio_final,
	               l.isbn, l.libro
	        FROM paquetes_colegio pc
	        JOIN colegios co ON co.id = pc.id_colegio
	        JOIN grados g ON g.id = pc.id_grado
	        JOIN paquetes_colegio_libros pl ON pl.id_paquete = pc.id
	        JOIN libros l ON l.id = pl.id_libro
	        WHERE pc.id_periodo = ?";
	$params = [$id_periodo];
	if ($cod_zona_usuario !== null) {
		$sql .= " AND co.cod_zona = ?";
		$params[] = $cod_zona_usuario;
	}
	$sql .= " ORDER BY co.colegio ASC, g.id ASC, pc.numero ASC, l.libro ASC";

	$req = $bdd->prepare($sql);
	$req->execute($params);
	$filas = $req->fetchAll(PDO::FETCH_ASSOC);

	$cache_empresa = [];
	$cache_eureka = [];
	$out = [];
	foreach ($filas as $f) {
		$cz = $f['cod_zona'];
		if (!array_key_exists($cz, $cache_eureka)) {
			$cache_eureka[$cz] = es_colegio_eureka($bdd, $cz);
		}
		if (!$cache_eureka[$cz]) continue;

		if (!array_key_exists($cz, $cache_empresa)) {
			$cache_empresa[$cz] = resolver_empresa_colegio($bdd, $cz);
		}
		$info = $cache_empresa[$cz];
		if (!$info) continue;

		$out[] = [
			'zona'               => $info['zona'],
			'responsable'        => $info['responsable'],
			'dane'               => $f['dane'],
			'colegio'            => $f['colegio'],
			'grado'              => $f['grado'],
			'codigo_paquete'     => $f['codigo_paquete'],
			'precio_neto_sumado' => (float)$f['precio_neto_sumado'],
			'precio_redondeado'  => $f['precio_redondeado'] !== null ? (float)$f['precio_redondeado'] : null,
			'precio_final'       => (float)$f['precio_final'],
			'isbn'               => $f['isbn'],
			'libro'              => $f['libro'],
		];
	}
	return $out;
}

/**
 * Nombre del grado tal como va en el nombre de la ficha técnica
 * ("1° Primaria", "7° Secundaria"); preescolar va con su nombre tal cual.
 */
function nombre_grado_ficha($id_grado, $nombre_bd) {
	$id_grado = (int)$id_grado;
	if ($id_grado >= 4 && $id_grado <= 8)  return ($id_grado - 3) . '° Primaria';
	if ($id_grado >= 9 && $id_grado <= 14) return ($id_grado - 3) . '° Secundaria';
	return (string)$nombre_bd;
}

/**
 * Curso tal como va en el NOMBRE del paquete: solo el número ("1°", "11°"), sin
 * Primaria/Secundaria; preescolar va con su nombre tal cual ("Jardín").
 */
function nombre_curso_paquete($id_grado, $nombre_bd) {
	$id_grado = (int)$id_grado;
	if ($id_grado >= 4 && $id_grado <= 14) return ($id_grado - 3) . '°';
	return (string)$nombre_bd;
}

/**
 * Datos de las fichas técnicas de los paquetes YA GUARDADOS de un colegio+periodo
 * (o de un solo paquete si $id_paquete > 0). Libro e ISBN salen de `libros` por el
 * id_libro guardado en `paquetes_colegio_libros` — es decir, del libro que
 * realmente compone el paquete — y el precio de cada libro es el precio neto con
 * el que entró a la sumatoria del paquete.
 *
 * Devuelve null si el Tipo de adopción guardado no es "Paquetes" ni "Ambos" (ver
 * tipo_adop_con_fichas()); si no, {colegio, dane, periodo, paquetes:[...]}. Con
 * "Ambos" los libros son solo los marcados como "Paquete" (los que quedaron en
 * paquetes_colegio_libros al recalcular).
 */
function datos_fichas_paquetes(PDO $bdd, $id_colegio, $id_periodo, $id_paquete = 0) {
	$id_colegio = (int)$id_colegio;
	$id_periodo = (int)$id_periodo;
	$id_paquete = (int)$id_paquete;
	if ($id_colegio <= 0 || $id_periodo <= 0) return null;
	if (!tipo_adop_con_fichas(tipo_adop_guardado($bdd, $id_colegio, $id_periodo))) return null;

	$req_col = $bdd->prepare("SELECT colegio, dane FROM colegios WHERE id=?");
	$req_col->execute([$id_colegio]);
	$col = $req_col->fetch(PDO::FETCH_ASSOC);
	if (!$col) return null;

	$req_per = $bdd->prepare("SELECT periodo FROM periodos WHERE id=?");
	$req_per->execute([$id_periodo]);
	$periodo = (string)$req_per->fetchColumn();

	$sql = "SELECT pc.id, pc.id_grado, pc.numero, g.grado, pc.codigo, pc.cantidad_titulos,
	               pc.precio_neto_sumado, pc.precio_redondeado, pc.precio_final
	        FROM paquetes_colegio pc
	        LEFT JOIN grados g ON g.id = pc.id_grado
	        WHERE pc.id_colegio = ? AND pc.id_periodo = ?";
	$params = [$id_colegio, $id_periodo];
	if ($id_paquete > 0) {
		$sql .= " AND pc.id = ?";
		$params[] = $id_paquete;
	}
	$sql .= " ORDER BY pc.id_grado ASC, pc.numero ASC";
	$req = $bdd->prepare($sql);
	$req->execute($params);
	$paquetes = $req->fetchAll(PDO::FETCH_ASSOC);

	$req_lib = $bdd->prepare("SELECT l.id AS id_libro, l.libro, l.isbn, pl.precio_neto
	                          FROM paquetes_colegio_libros pl
	                          JOIN libros l ON l.id = pl.id_libro
	                          WHERE pl.id_paquete = ?
	                          ORDER BY l.libro ASC");

	$out = [];
	foreach ($paquetes as $p) {
		$req_lib->execute([$p['id']]);
		$libros = [];
		foreach ($req_lib->fetchAll(PDO::FETCH_ASSOC) as $l) {
			$libros[] = [
				'id_libro' => (int)$l['id_libro'],
				'libro'    => $l['libro'],
				'isbn'     => (string)$l['isbn'],
				'precio'   => (float)$l['precio_neto'],
			];
		}
		$grado_bd = $p['grado'] ?? ('Grado ' . $p['id_grado']);
		$grado = nombre_grado_ficha($p['id_grado'], $grado_bd);
		$out[] = [
			'id_paquete'         => (int)$p['id'],
			'id_grado'           => (int)$p['id_grado'],
			'grado'              => $grado,
			'nombre'             => 'Paquete - ' . $col['colegio'] . ' - ' . nombre_curso_paquete($p['id_grado'], $grado_bd)
			                        . ((int)$p['numero'] === 2 ? ' - Paquete 2' : ''),
			'codigo'             => $p['codigo'],
			'libros'             => $libros,
			'precio_neto_sumado' => (float)$p['precio_neto_sumado'],
			'precio_redondeado'  => $p['precio_redondeado'] !== null ? (float)$p['precio_redondeado'] : null,
			'precio_final'       => (float)$p['precio_final'],
		];
	}

	return [
		'colegio'  => $col['colegio'],
		'dane'     => $col['dane'],
		'periodo'  => $periodo,
		'paquetes' => $out,
	];
}

/**
 * Datos de "Reporte Paquetes" en pantalla: colegios con paquetes guardados en el
 * periodo, agrupados por la persona responsable (el usuario cuyo cod_zona es el del
 * colegio — mismo criterio que es_colegio_eureka(): solo promotores tipo=3 y Héctor
 * Morales id=69), cada uno con sus fichas técnicas (datos_fichas_paquetes()). Si
 * $id_usuario > 0, solo los colegios de ese usuario.
 *
 * Devuelve [id_usuario => {id_usuario, usuario, colegios: [{id_colegio, colegio, dane,
 * zona, tipo_adop, fichas}]}], ordenado por nombre de la persona y del colegio.
 */
function obtener_reporte_fichas_paquetes(PDO $bdd, $id_periodo, $id_usuario) {
	$id_periodo = (int)$id_periodo;
	$id_usuario = (int)$id_usuario;
	if ($id_periodo <= 0) return [];

	$sql = "SELECT DISTINCT co.id, co.colegio, co.cod_zona
	        FROM paquetes_colegio pc
	        JOIN colegios co ON co.id = pc.id_colegio
	        WHERE pc.id_periodo = ?";
	$params = [$id_periodo];
	if ($id_usuario > 0) {
		$req_u = $bdd->prepare("SELECT cod_zona FROM usuarios WHERE id=?");
		$req_u->execute([$id_usuario]);
		$cod_zona_usuario = $req_u->fetchColumn();
		if ($cod_zona_usuario === false) return [];
		$sql .= " AND co.cod_zona = ?";
		$params[] = $cod_zona_usuario;
	}
	$sql .= " ORDER BY co.colegio ASC";
	$req = $bdd->prepare($sql);
	$req->execute($params);

	$req_resp = $bdd->prepare("SELECT id, tipo, CONCAT(nombres, ' ', apellidos) AS nombre FROM usuarios WHERE cod_zona = ? LIMIT 1");
	$cache_resp = [];
	$out = [];
	foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $c) {
		$cz = trim((string)$c['cod_zona']);
		if ($cz === '' || $cz === '0') continue;
		if (!array_key_exists($cz, $cache_resp)) {
			$req_resp->execute([$cz]);
			$cache_resp[$cz] = $req_resp->fetch(PDO::FETCH_ASSOC) ?: null;
		}
		$resp = $cache_resp[$cz];
		if (!$resp || !((int)$resp['tipo'] === 3 || (int)$resp['id'] === 69)) continue;

		$fichas = datos_fichas_paquetes($bdd, $c['id'], $id_periodo);
		if (!$fichas || !$fichas['paquetes']) continue;

		$info = resolver_empresa_colegio($bdd, $cz);
		$uid = (int)$resp['id'];
		if (!isset($out[$uid])) $out[$uid] = ['id_usuario' => $uid, 'usuario' => trim($resp['nombre']), 'colegios' => []];
		$out[$uid]['colegios'][] = [
			'id_colegio' => (int)$c['id'],
			'colegio'    => $fichas['colegio'],
			'dane'       => $fichas['dane'],
			'zona'       => $info['zona'] ?? '',
			'tipo_adop'  => tipo_adop_guardado($bdd, $c['id'], $id_periodo),
			'fichas'     => $fichas,
		];
	}
	uasort($out, function ($a, $b) { return strcasecmp($a['usuario'], $b['usuario']); });
	return $out;
}
