<?php
/**
 * Faltantes página web (2026-11-19, la usuaria): reemplaza el Google Apps Script "Gestión de Pedidos - Paquetes de
 * Libros", que guardaba en una hoja de cálculo. Ahora se guarda en la base del CRM:
 *   fp_registros  un registro = número de pedido + paquete + colegio + observaciones (lo que se escribe en el formulario)
 *   fp_libros     los libros del registro: libro del catálogo (libros.id), cantidad y cuántas unidades ya llegaron
 *   fp_llegadas   cada llegada registrada (para el informe)
 * Diferencias con el script: los libros se eligen del catálogo (no se escriben) y todo libro se registra como
 * FALTANTE; pasa a "Llegó" cuando se confirma su llegada (en el pedido o desde la pestaña Faltantes).
 * Las vistas agrupan por número de pedido (varios registros con el mismo número son un solo pedido), como el script.
 */

const FP_MAX_LIBROS = 200;

function fp_tiene_acceso() {
    return ($_SESSION['autentificado'] ?? '') === 'SI' && in_array((int)($_SESSION['tipo'] ?? 0), [1, 2], true);
}

// DDL: llamar ANTES de abrir cualquier transacción (en MySQL todo DDL hace commit implícito).
function fp_asegurar_tablas(PDO $bdd) {
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $bdd->exec("CREATE TABLE IF NOT EXISTS fp_registros (
        id INT AUTO_INCREMENT PRIMARY KEY,
        numero_pedido VARCHAR(50) NOT NULL,
        paquete VARCHAR(200) NOT NULL,
        colegio VARCHAR(200) NOT NULL,
        observaciones TEXT NULL,
        id_usuario INT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_numero (numero_pedido)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
    $bdd->exec("CREATE TABLE IF NOT EXISTS fp_libros (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_registro INT NOT NULL,
        id_libro INT NOT NULL,
        cantidad INT NOT NULL,
        llegada INT NOT NULL DEFAULT 0,
        fecha_llegada DATETIME NULL,
        id_usuario_llegada INT NULL,
        KEY idx_registro (id_registro),
        KEY idx_libro (id_libro)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
    $bdd->exec("CREATE TABLE IF NOT EXISTS fp_llegadas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_linea INT NOT NULL,
        cantidad INT NOT NULL,
        id_usuario INT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_linea (id_linea)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
}

function fp_estado_linea($cantidad, $llegada) {
    return (int)$llegada >= (int)$cantidad ? 'Llegó' : 'Faltante';
}

/**
 * Guarda un registro con sus libros (todos como Faltante). $lineas = [id_libro => cantidad].
 * Devuelve ['ok' => true, 'mensaje'] o ['ok' => false, 'error'].
 */
function fp_guardar(PDO $bdd, $numero, $paquete, $colegio, $observaciones, array $lineas) {
    $numero = trim((string)$numero);
    $paquete = trim((string)$paquete);
    $colegio = trim((string)$colegio);
    $observaciones = trim((string)$observaciones);
    if ($numero === '' || $paquete === '' || $colegio === '') return ['ok' => false, 'error' => 'Número de pedido, paquete y colegio son obligatorios.'];
    if (mb_strlen($numero) > 50) return ['ok' => false, 'error' => 'El número de pedido no puede superar 50 caracteres.'];
    if (mb_strlen($paquete) > 200 || mb_strlen($colegio) > 200) return ['ok' => false, 'error' => 'El paquete y el colegio no pueden superar 200 caracteres.'];
    if (mb_strlen($observaciones) > 1000) return ['ok' => false, 'error' => 'Las observaciones no pueden superar 1000 caracteres.'];
    if (!$lineas) return ['ok' => false, 'error' => 'Agrega al menos un libro.'];
    if (count($lineas) > FP_MAX_LIBROS) return ['ok' => false, 'error' => 'Máximo ' . FP_MAX_LIBROS . ' libros por registro.'];

    $ph = implode(',', array_fill(0, count($lineas), '?'));
    $st = $bdd->prepare("SELECT id FROM libros WHERE id IN ($ph)");
    $st->execute(array_keys($lineas));
    if (count($st->fetchAll(PDO::FETCH_COLUMN)) !== count($lineas)) return ['ok' => false, 'error' => 'Uno de los libros seleccionados no existe en el catálogo.'];

    fp_asegurar_tablas($bdd);
    $bdd->beginTransaction();
    try {
        $bdd->prepare("INSERT INTO fp_registros (numero_pedido, paquete, colegio, observaciones, id_usuario, created_at) VALUES (?, ?, ?, ?, ?, NOW())")
            ->execute([$numero, $paquete, $colegio, $observaciones !== '' ? $observaciones : null, (int)($_SESSION['id'] ?? 0) ?: null]);
        $idReg = (int)$bdd->lastInsertId();
        $stL = $bdd->prepare("INSERT INTO fp_libros (id_registro, id_libro, cantidad) VALUES (?, ?, ?)");
        foreach ($lineas as $idLibro => $cant) $stL->execute([$idReg, (int)$idLibro, (int)$cant]);
        $bdd->commit();
    } catch (Exception $e) {
        $bdd->rollBack();
        return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()];
    }
    $n = count($lineas);
    return ['ok' => true, 'mensaje' => $n . ' libro(s) registrado(s) como faltante(s) en el pedido ' . $numero . '.'];
}

/**
 * Líneas (libros) con su registro, filtradas: ['numero' => texto exacto del pedido (sin distinguir mayúsculas),
 * 'q' => búsqueda en pedido / colegio / paquete / libro, 'estado' => '' | 'faltante' | 'llego'].
 */
function fp_lineas(PDO $bdd, array $f = []) {
    fp_asegurar_tablas($bdd);
    $where = [];
    $params = [];
    if (($f['numero'] ?? '') !== '') { $where[] = 'r.numero_pedido = ?'; $params[] = trim($f['numero']); }
    if (($f['q'] ?? '') !== '') {
        $where[] = '(r.numero_pedido LIKE ? OR r.colegio LIKE ? OR r.paquete LIKE ? OR l.libro LIKE ? OR l.isbn LIKE ?)';
        for ($i = 0; $i < 5; $i++) $params[] = '%' . trim($f['q']) . '%';
    }
    if (($f['estado'] ?? '') === 'faltante') $where[] = 'fl.llegada < fl.cantidad';
    if (($f['estado'] ?? '') === 'llego') $where[] = 'fl.llegada >= fl.cantidad';
    $st = $bdd->prepare("SELECT fl.id, fl.id_registro, fl.id_libro, fl.cantidad, fl.llegada, fl.fecha_llegada,
                                r.numero_pedido, r.paquete, r.colegio, r.observaciones, r.created_at,
                                l.libro, TRIM(l.isbn) AS isbn,
                                CONCAT(TRIM(u.nombres), ' ', TRIM(u.apellidos)) AS usuario,
                                CONCAT(TRIM(ul.nombres), ' ', TRIM(ul.apellidos)) AS usuario_llegada
                         FROM fp_libros fl
                         JOIN fp_registros r ON r.id = fl.id_registro
                         JOIN libros l ON l.id = fl.id_libro
                         LEFT JOIN usuarios u ON u.id = r.id_usuario
                         LEFT JOIN usuarios ul ON ul.id = fl.id_usuario_llegada"
                         . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . "
                         ORDER BY r.created_at DESC, r.id DESC, l.libro");
    $st->execute($params);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
        $x['cantidad'] = (int)$x['cantidad'];
        $x['llegada'] = (int)$x['llegada'];
        $x['pendiente'] = max(0, $x['cantidad'] - $x['llegada']);
        $x['estado'] = fp_estado_linea($x['cantidad'], $x['llegada']);
        $out[] = $x;
    }
    return $out;
}

/** Estadísticas de un conjunto de líneas (por unidades, como el script contaba filas). */
function fp_estadisticas(array $lineas) {
    $total = 0; $llegaron = 0;
    foreach ($lineas as $x) { $total += $x['cantidad']; $llegaron += min($x['llegada'], $x['cantidad']); }
    return ['total' => $total, 'llegaron' => $llegaron, 'faltantes' => $total - $llegaron,
            'porcentaje' => $total ? (int)round($llegaron * 100 / $total) : 0];
}

/**
 * Pedidos agrupados por número: [['numero','paquetes' => [..],'colegios' => [..],'fecha' (primer registro),
 * 'observaciones' => [..],'libros' => líneas,'estadisticas']]. $filtro: 'Todos' | 'Completo' | 'Incompleto'.
 */
function fp_pedidos(PDO $bdd, array $f = [], $filtro = 'Todos') {
    $grupos = [];
    foreach (fp_lineas($bdd, $f) as $x) {
        $k = mb_strtolower(trim($x['numero_pedido']));
        if (!isset($grupos[$k])) $grupos[$k] = ['numero' => $x['numero_pedido'], 'paquetes' => [], 'colegios' => [], 'observaciones' => [],
                                               'fecha' => $x['created_at'], 'ultima' => $x['created_at'], 'libros' => []];
        $g = &$grupos[$k];
        $g['paquetes'][$x['paquete']] = $x['paquete'];
        $g['colegios'][$x['colegio']] = $x['colegio'];
        if ($x['observaciones'] !== null && $x['observaciones'] !== '') $g['observaciones'][$x['observaciones']] = $x['observaciones'];
        if ($x['created_at'] < $g['fecha']) $g['fecha'] = $x['created_at'];
        if ($x['created_at'] > $g['ultima']) $g['ultima'] = $x['created_at'];
        $g['libros'][] = $x;
        unset($g);
    }
    $out = [];
    foreach ($grupos as $g) {
        $g['paquetes'] = array_values($g['paquetes']);
        $g['colegios'] = array_values($g['colegios']);
        $g['observaciones'] = array_values($g['observaciones']);
        usort($g['libros'], fn($a, $b) => [$a['paquete'], mb_strtolower($a['libro'])] <=> [$b['paquete'], mb_strtolower($b['libro'])]);
        $g['estadisticas'] = fp_estadisticas($g['libros']);
        if ($filtro === 'Completo' && $g['estadisticas']['faltantes'] > 0) continue;
        if ($filtro === 'Incompleto' && $g['estadisticas']['faltantes'] === 0) continue;
        $out[] = $g;
    }
    // Los registrados más recientemente primero.
    usort($out, fn($a, $b) => strcmp($b['ultima'], $a['ultima']));
    return $out;
}

/** Resumen general: pedidos, completos, incompletos, unidades, llegadas y faltantes. */
function fp_resumen(PDO $bdd) {
    $pedidos = fp_pedidos($bdd);
    $r = ['pedidos' => count($pedidos), 'completos' => 0, 'incompletos' => 0, 'libros' => 0, 'llegaron' => 0, 'faltantes' => 0];
    foreach ($pedidos as $p) {
        $p['estadisticas']['faltantes'] ? $r['incompletos']++ : $r['completos']++;
        $r['libros'] += $p['estadisticas']['total'];
        $r['llegaron'] += $p['estadisticas']['llegaron'];
        $r['faltantes'] += $p['estadisticas']['faltantes'];
    }
    return $r;
}

/** Faltantes agrupados por libro (los que más faltan primero), con los pedidos que los esperan. */
function fp_faltantes_por_libro(PDO $bdd) {
    $libros = [];
    $pedidos = [];
    foreach (fp_lineas($bdd, ['estado' => 'faltante']) as $x) {
        $l = (int)$x['id_libro'];
        if (!isset($libros[$l])) $libros[$l] = ['id_libro' => $l, 'libro' => $x['libro'], 'isbn' => $x['isbn'], 'faltan' => 0, 'pedidos' => []];
        $libros[$l]['faltan'] += $x['pendiente'];
        $libros[$l]['pedidos'][$x['numero_pedido']] = ($libros[$l]['pedidos'][$x['numero_pedido']] ?? 0) + $x['pendiente'];
        $pedidos[mb_strtolower(trim($x['numero_pedido']))] = true;
    }
    $out = array_values($libros);
    foreach ($out as &$l) {
        $p = [];
        foreach ($l['pedidos'] as $num => $n) $p[] = ['numero' => (string)$num, 'faltan' => $n];
        $l['pedidos'] = $p;
    }
    unset($l);
    usort($out, fn($a, $b) => [$b['faltan'], mb_strtolower($a['libro'])] <=> [$a['faltan'], mb_strtolower($b['libro'])]);
    $total = array_sum(array_column($out, 'faltan'));
    return ['libros' => $out, 'estadisticas' => ['total' => $total, 'tipos' => count($out), 'pedidos' => count($pedidos)]];
}

/** Aplica una llegada a líneas bloqueadas (FOR UPDATE): reparte $cantidad entre ellas en orden. Devuelve lo aplicado. */
function fp_aplicar_llegada(PDO $bdd, array $lineas, $cantidad) {
    $resta = (int)$cantidad;
    $usuario = (int)($_SESSION['id'] ?? 0) ?: null;
    $stU = $bdd->prepare("UPDATE fp_libros SET llegada = llegada + ?, fecha_llegada = NOW(), id_usuario_llegada = ? WHERE id = ?");
    $stH = $bdd->prepare("INSERT INTO fp_llegadas (id_linea, cantidad, id_usuario, created_at) VALUES (?, ?, ?, NOW())");
    foreach ($lineas as $x) {
        if ($resta <= 0) break;
        $toma = min($resta, max(0, (int)$x['cantidad'] - (int)$x['llegada']));
        if ($toma <= 0) continue;
        $stU->execute([$toma, $usuario, (int)$x['id']]);
        $stH->execute([(int)$x['id'], $toma, $usuario]);
        $resta -= $toma;
    }
    return (int)$cantidad - $resta;
}

/** Confirma la llegada de lo que falta de UNA línea (botón "Confirmar llegada" del pedido). */
function fp_llegada_linea(PDO $bdd, $idLinea) {
    fp_asegurar_tablas($bdd);
    $bdd->beginTransaction();
    try {
        $st = $bdd->prepare("SELECT fl.id, fl.cantidad, fl.llegada, l.libro FROM fp_libros fl JOIN libros l ON l.id = fl.id_libro WHERE fl.id = ? FOR UPDATE");
        $st->execute([(int)$idLinea]);
        $x = $st->fetch(PDO::FETCH_ASSOC);
        if (!$x) { $bdd->rollBack(); return ['ok' => false, 'error' => 'El libro ya no existe en el pedido.']; }
        $falta = (int)$x['cantidad'] - (int)$x['llegada'];
        if ($falta <= 0) { $bdd->rollBack(); return ['ok' => false, 'error' => '"' . $x['libro'] . '" ya estaba marcado como llegado.']; }
        fp_aplicar_llegada($bdd, [$x], $falta);
        $bdd->commit();
    } catch (Exception $e) {
        $bdd->rollBack();
        return ['ok' => false, 'error' => 'No se pudo actualizar: ' . $e->getMessage()];
    }
    return ['ok' => true, 'mensaje' => 'Llegada confirmada: ' . $falta . ' unidad(es) de "' . $x['libro'] . '".'];
}

/**
 * Llegada de N unidades de un libro (pestaña Faltantes): se reparten entre los pedidos que lo esperan, el registro
 * más antiguo primero (como el script marcaba las primeras filas "No está"). No pasa de lo que falta.
 */
function fp_llegada_libro(PDO $bdd, $idLibro, $cantidad) {
    $cantidad = (int)$cantidad;
    if ($cantidad <= 0) return ['ok' => false, 'error' => 'Ingresa una cantidad válida (mínimo 1).'];
    fp_asegurar_tablas($bdd);
    $bdd->beginTransaction();
    try {
        $st = $bdd->prepare("SELECT fl.id, fl.cantidad, fl.llegada FROM fp_libros fl JOIN fp_registros r ON r.id = fl.id_registro
                             WHERE fl.id_libro = ? AND fl.llegada < fl.cantidad ORDER BY r.created_at, r.id, fl.id FOR UPDATE");
        $st->execute([(int)$idLibro]);
        $lineas = $st->fetchAll(PDO::FETCH_ASSOC);
        $falta = 0;
        foreach ($lineas as $x) $falta += (int)$x['cantidad'] - (int)$x['llegada'];
        if (!$falta) { $bdd->rollBack(); return ['ok' => false, 'error' => 'Ese libro ya no tiene unidades faltantes.']; }
        if ($cantidad > $falta) { $bdd->rollBack(); return ['ok' => false, 'error' => 'Solo faltan ' . $falta . ' unidad(es) de este libro.']; }
        $aplicado = fp_aplicar_llegada($bdd, $lineas, $cantidad);
        $bdd->commit();
    } catch (Exception $e) {
        $bdd->rollBack();
        return ['ok' => false, 'error' => 'No se pudo actualizar: ' . $e->getMessage()];
    }
    $nombre = (string)$bdd->query("SELECT libro FROM libros WHERE id = " . (int)$idLibro)->fetchColumn();
    return ['ok' => true, 'mensaje' => 'Se marcaron ' . $aplicado . ' unidad(es) de "' . $nombre . '" como llegadas.'];
}

/** Historial de llegadas (informe): [['fecha','cantidad','usuario','numero_pedido','paquete','colegio','libro','isbn']]. */
function fp_llegadas(PDO $bdd) {
    fp_asegurar_tablas($bdd);
    return $bdd->query("SELECT h.created_at AS fecha, h.cantidad, CONCAT(TRIM(u.nombres), ' ', TRIM(u.apellidos)) AS usuario,
                               r.numero_pedido, r.paquete, r.colegio, l.libro, TRIM(l.isbn) AS isbn
                        FROM fp_llegadas h JOIN fp_libros fl ON fl.id = h.id_linea JOIN fp_registros r ON r.id = fl.id_registro
                        JOIN libros l ON l.id = fl.id_libro LEFT JOIN usuarios u ON u.id = h.id_usuario
                        ORDER BY h.created_at DESC, h.id DESC")->fetchAll(PDO::FETCH_ASSOC);
}
