<?php
/**
 * /includes/consolidado_vd_datos.php
 * Consolidado de venta directa por colegio (2026-11-30, la usuaria): por cada colegio, los TÍTULOS ADOPTADOS (agrupados por
 * curso de la adopción) y una columna por cada VENTA realizada (formato de venta directa no anulado) con las unidades y el
 * valor vendidos de cada título. Cada venta trae su número consecutivo, la fecha, los documentos asociados (pedidos de
 * Inkpulse, remisiones / facturas de World Office y devoluciones) y cómo se pagó (efectivo, datáfono, Bre-B).
 *
 * De dónde sale lo vendido de cada título:
 *  - Formatos con la tabla por grado del cierre (formatos_vd_libros, desde el 2026-11-26): fvdl_calcular. Por libro:
 *    sueltos + sin inventario (a su precio suelto) y, por cada kit vendido de un paquete, 1 unidad de cada libro del paquete;
 *    el valor del kit se reparte entre sus libros con la parte de cada libro en el precio del paquete (fvdl_paquetes), así
 *    la suma por título da el total de la venta.
 *  - Formatos cerrados antes (solo formatos_vd_items) y ventas aún sin cerrar (preliminar: lo del cierre del inventario):
 *    vendidas y total de cada fila; un paquete se reparte entre sus libros (formatos_vd_items.libros) con su parte del precio.
 * Los libros se cruzan por clave de catálogo (dvv_claves_catalogo: libros repetidos). Lo vendido que no está en la adopción
 * va en el grupo "Fuera de la adopción". Solo lectura: no consulta World Office (usa las remisiones guardadas en el formato).
 */
require_once __DIR__ . '/formatos_vd_datos.php';
require_once __DIR__ . '/devoluciones_ventas_datos.php'; // dvv_claves_catalogo

/** Períodos con ventas directas dentro del alcance: [['id','periodo']], el más reciente primero. */
function cvd_periodos(PDO $bdd) {
    [$alcance, $params] = dm_filtro_alcance_sql();
    $st = $bdd->prepare("SELECT DISTINCT pe.id, pe.periodo FROM formatos_vd f JOIN colegios c ON c.id = f.id_colegio JOIN periodos pe ON pe.id = f.id_periodo
                         WHERE f.estado <> " . FVD_ESTADO_ANULADO . " AND TRIM(f.ids_pedidos) <> ''" . $alcance . " ORDER BY pe.id DESC");
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Formatos (ventas) del período dentro del alcance, opcionalmente de un colegio, por colegio y fecha. */
function cvd_formatos(PDO $bdd, $idPeriodo, $idColegio = 0) {
    [$alcance, $params] = dm_filtro_alcance_sql();
    $sql = "SELECT f.*, c.colegio, c.dane, c.ciudad, c.codigo AS codigo_colegio, pe.periodo
            FROM formatos_vd f JOIN colegios c ON c.id = f.id_colegio LEFT JOIN periodos pe ON pe.id = f.id_periodo
            WHERE f.estado <> " . FVD_ESTADO_ANULADO . " AND TRIM(f.ids_pedidos) <> '' AND f.id_periodo = ?" . $alcance;
    $p = array_merge([(int)$idPeriodo], $params);
    if ($idColegio > 0) { $sql .= " AND f.id_colegio = ?"; $p[] = (int)$idColegio; }
    $st = $bdd->prepare($sql . " ORDER BY c.colegio, f.consecutivo");
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Reparte $total en partes proporcionales a $pesos (id => peso) que suman exactamente $total. */
function cvd_repartir($total, array $pesos) {
    if (!$pesos) return [];
    $suma = array_sum($pesos);
    $n = count($pesos);
    $res = [];
    $acum = 0;
    $i = 0;
    foreach ($pesos as $k => $w) {
        $i++;
        $parte = $i === $n ? round($total - $acum, 2) : round($suma > 0 ? $total * $w / $suma : $total / $n, 2);
        $res[$k] = $parte;
        $acum += $parte;
    }
    return $res;
}

/**
 * Lo vendido de un formato por libro: [id_libro => ['u' => unidades, 'v' => valor]] y los kits vendidos.
 * Devuelve ['libros' => [...], 'kits' => int, 'fuente' => 'cierre'|'items'].
 */
function cvd_vendido_formato(PDO $bdd, array $f) {
    $res = [];
    $sumar = function ($idLibro, $u, $v) use (&$res) {
        $idLibro = (int)$idLibro;
        if ($idLibro <= 0) return;
        $res[$idLibro] = $res[$idLibro] ?? ['u' => 0, 'v' => 0.0];
        $res[$idLibro]['u'] += (int)$u;
        $res[$idLibro]['v'] += (float)$v;
    };
    $f['etapa'] = (int)$f['etapa'];
    // La tabla del cierre manda solo con la venta cerrada: mientras el cierre de dinero está pendiente los kits y sueltos aún
    // no se han escrito, y lo vendido es lo del cierre del inventario (formatos_vd_items, preliminar).
    $filas = $f['etapa'] >= FVD_ETAPA_CERRADO ? fvdl_filas($bdd, $f['id']) : [];
    if ($filas) {
        $cl = fvdl_calcular($bdd, $f, $filas);
        foreach ($cl['filas'] as $r) $sumar($r['id_libro'], (int)$r['suelto_ef'] + ((int)$r['sin_inventario'] * ($cl['manual'] ? 1 : 0)), (float)$r['total_suelto'] + (float)$r['total_sinv']);
        // Libros de cada paquete con su parte del precio (mismos ids que la tabla, como en fvdl_calcular).
        $paqs = fvdl_paquetes_canonicos($bdd, fvdl_paquetes($bdd, $f['id_colegio'], $f['id_periodo']), array_values(array_unique(array_map(fn($r) => (int)$r['id_libro'], $filas))));
        $kits = 0;
        foreach ($cl['paquetes'] as $kp) {
            if ((int)$kp['kits'] <= 0 || empty($paqs[$kp['id']]['libros'])) continue;
            $kits += (int)$kp['kits'];
            foreach (cvd_repartir((float)$kp['total'], $paqs[$kp['id']]['libros']) as $l => $v) $sumar($l, (int)$kp['kits'], $v);
        }
        return ['libros' => $res, 'kits' => $kits, 'fuente' => 'cierre'];
    }
    $st = $bdd->prepare("SELECT tipo, id_paquete, id_libro, libros, vendidas, total FROM formatos_vd_items WHERE id_formato = ? ORDER BY orden, id");
    $st->execute([(int)$f['id']]);
    $items = $st->fetchAll(PDO::FETCH_ASSOC);
    $paqs = null;
    $kits = 0;
    foreach ($items as $it) {
        if ($it['tipo'] !== 'paquete') { $sumar($it['id_libro'], (int)$it['vendidas'], (float)$it['total']); continue; }
        if ((int)$it['vendidas'] <= 0 && (float)$it['total'] == 0) continue;
        $kits += (int)$it['vendidas'];
        $libros = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$it['libros'])))));
        if (!$libros) continue;
        // Parte de cada libro en el precio del paquete si la adopción la tiene; si no, partes iguales.
        $paqs = $paqs ?? fvdl_paquetes_canonicos($bdd, fvdl_paquetes($bdd, $f['id_colegio'], $f['id_periodo']), $libros);
        $partes = $paqs[(int)$it['id_paquete']]['libros'] ?? [];
        $pesos = [];
        foreach ($libros as $l) $pesos[$l] = isset($partes[$l]) && $partes[$l] > 0 ? (float)$partes[$l] : 1.0;
        foreach (cvd_repartir((float)$it['total'], $pesos) as $l => $v) $sumar($l, (int)$it['vendidas'], $v);
    }
    return ['libros' => $res, 'kits' => $kits, 'fuente' => 'items'];
}

/** Documentos del formato: ['pedidos' => '#2114, #2119', 'remisiones' => 'CEUR 7764', 'devoluciones' => [['id','texto']]]. */
function cvd_documentos(PDO $bdd, array $f) {
    $st = $bdd->prepare("SELECT remisiones FROM formatos_vd_items WHERE id_formato = ? AND remisiones IS NOT NULL AND remisiones <> ''");
    $st->execute([(int)$f['id']]);
    $docs = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $r) foreach (array_filter(array_map('trim', explode(',', (string)$r))) as $d) $docs[$d] = $d;
    $devs = fvd_devoluciones_formato($bdd, $f['id']);
    // La remisión también queda en la devolución (devoluciones_v.documentos_wo).
    if ($devs) {
        $st = $bdd->prepare("SELECT documentos_wo FROM devoluciones_v WHERE id IN (" . implode(',', array_map(fn($d) => (int)$d['id'], $devs)) . ")");
        $st->execute();
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $r) foreach (array_filter(array_map('trim', explode(',', (string)$r))) as $d) $docs[$d] = $d;
    }
    natcasesort($docs);
    return [
        'pedidos' => fvd_encabezado_solicitud($f),
        'remisiones' => implode(', ', $docs),
        'devoluciones' => array_map(fn($d) => ['id' => (int)$d['id'], 'texto' => '#' . (int)$d['id']], $devs),
    ];
}

/**
 * Consolidado del período (y colegio): [['id_colegio','colegio','dane','ciudad','codigo','periodo','id_periodo',
 *  'ventas' => [venta], 'grupos' => [['grupo','filas' => [fila]]], 'totales' => [id_formato => ['u','v']], 'total_u','total_v',
 *  'adoptados' => n]]. venta = ['id','consecutivo','fecha','etapa','estado_texto','cerrada','documentos','kits','total_venta',
 *  'efectivo','datafono','breb','recaudo','diferencia','base_entregada','gastos','suma_titulos']. fila = ['libro','grado',
 *  'adoptado','plan_lector','ventas' => [id_formato => ['u','v']],'total_u','total_v'].
 */
function cvd_consolidado(PDO $bdd, $idPeriodo, $idColegio = 0) {
    $porColegio = [];
    foreach (cvd_formatos($bdd, $idPeriodo, $idColegio) as $f) $porColegio[(int)$f['id_colegio']][] = $f;
    $grados = $bdd->query("SELECT id, grado FROM grados")->fetchAll(PDO::FETCH_KEY_PAIR);
    $res = [];
    foreach ($porColegio as $idCol => $formatos) {
        $f0 = $formatos[0];
        // Títulos adoptados (presupuestos.definido = 1) con su curso de la adopción.
        $st = $bdd->prepare("SELECT DISTINCT p.id_libro, l.libro FROM presupuestos p JOIN libros l ON l.id = p.id_libro WHERE p.id_colegio = ? AND p.id_periodo = ? AND p.definido = 1");
        $st->execute([$idCol, (int)$idPeriodo]);
        $adoptados = $st->fetchAll(PDO::FETCH_KEY_PAIR);

        $ventas = [];
        $vendido = []; // id_formato => [id_libro => ['u','v']]
        $idsLib = array_map('intval', array_keys($adoptados));
        foreach ($formatos as $f) {
            $vf = cvd_vendido_formato($bdd, $f);
            $vendido[(int)$f['id']] = $vf['libros'];
            $idsLib = array_merge($idsLib, array_keys($vf['libros']));
            $etapa = (int)$f['etapa'];
            $ventas[] = [
                'id' => (int)$f['id'], 'consecutivo' => (int)$f['consecutivo'], 'fecha' => $f['fecha_venta'],
                'hora_inicio' => $f['hora_inicio'], 'hora_fin' => $f['hora_fin'], 'responsable' => (string)$f['responsable'],
                'etapa' => $etapa, 'estado_texto' => fvd_etapa_texto($etapa), 'cerrada' => $etapa >= FVD_ETAPA_CERRADO,
                'documentos' => cvd_documentos($bdd, $f), 'kits' => $vf['kits'],
                'total_venta' => (float)$f['total_venta'], 'efectivo' => (float)$f['efectivo'], 'datafono' => (float)$f['datafono'],
                'breb' => (float)$f['breb'], 'recaudo' => (float)$f['suma_total'], 'diferencia' => (float)$f['diferencia'],
                'base_entregada' => (float)$f['base_entregada'], 'gastos' => (float)$f['gastos'],
                'suma_titulos' => round(array_sum(array_column($vf['libros'], 'v')), 2),
            ];
        }

        // Una fila por título (clave de catálogo); el nombre y el curso, los de la adopción.
        $cat = dvv_claves_catalogo($bdd, $idsLib);
        $cursos = fvd_cursos_adopcion($bdd, $idCol, (int)$idPeriodo, $idsLib);
        $filas = [];
        $nueva = fn($idLibro, $nombre, $adop) => ['id_libro' => (int)$idLibro, 'libro' => (string)$nombre, 'adoptado' => $adop,
            'id_grado' => (int)($cursos[(int)$idLibro]['id_grado'] ?? 0), 'grado' => (string)($cursos[(int)$idLibro]['grado'] ?? ''),
            'plan_lector' => !empty($cursos[(int)$idLibro]['plan_lector']), 'ventas' => [], 'total_u' => 0, 'total_v' => 0.0];
        foreach ($adoptados as $l => $nombre) {
            $k = $cat[(int)$l] ?? 'l' . (int)$l;
            if (!isset($filas[$k])) $filas[$k] = $nueva($l, $nombre, true);
        }
        $faltan = [];
        foreach ($vendido as $libros) foreach (array_keys($libros) as $l) if (!isset($filas[$cat[(int)$l] ?? 'l' . (int)$l])) $faltan[(int)$l] = true;
        $nombres = $faltan ? $bdd->query("SELECT id, libro FROM libros WHERE id IN (" . implode(',', array_keys($faltan)) . ")")->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        $totales = [];
        foreach ($vendido as $idF => $libros) {
            $totales[$idF] = ['u' => 0, 'v' => 0.0];
            foreach ($libros as $l => $x) {
                $k = $cat[(int)$l] ?? 'l' . (int)$l;
                if (!isset($filas[$k])) $filas[$k] = $nueva($l, $nombres[(int)$l] ?? ('Libro #' . (int)$l), false);
                $filas[$k]['ventas'][$idF] = ['u' => ($filas[$k]['ventas'][$idF]['u'] ?? 0) + $x['u'], 'v' => ($filas[$k]['ventas'][$idF]['v'] ?? 0) + $x['v']];
                $filas[$k]['total_u'] += $x['u'];
                $filas[$k]['total_v'] += $x['v'];
                $totales[$idF]['u'] += $x['u'];
                $totales[$idF]['v'] += $x['v'];
            }
        }

        // Grupos: por curso (y plan lector aparte), en orden de grado; al final lo que no está en la adopción.
        $grupos = [];
        foreach ($filas as $r) {
            if (!$r['adoptado']) { $k = '999999999-9'; $nom = 'Fuera de la adopción'; }
            else {
                $conCurso = $r['grado'] !== '';
                $k = sprintf('%09d-%d', $conCurso ? $r['id_grado'] : 999999998, $r['plan_lector'] ? 1 : 0);
                $nom = ($r['plan_lector'] ? 'Plan lector · ' : '') . ($conCurso ? $r['grado'] : 'Sin curso');
            }
            $grupos[$k] = $grupos[$k] ?? ['grupo' => $nom, 'filas' => []];
            $grupos[$k]['filas'][] = $r;
        }
        ksort($grupos);
        foreach ($grupos as &$g) usort($g['filas'], fn($a, $b) => orden_texto_cmp($a['libro'], $b['libro']));
        unset($g);

        $res[] = [
            'id_colegio' => $idCol, 'colegio' => $f0['colegio'], 'dane' => $f0['dane'], 'ciudad' => $f0['ciudad'], 'codigo' => $f0['codigo_colegio'],
            'id_periodo' => (int)$idPeriodo, 'periodo' => $f0['periodo'], 'numero_adopcion' => fvd_numero_adopcion($bdd, $idCol, $idPeriodo),
            'ventas' => $ventas, 'grupos' => array_values($grupos), 'totales' => $totales, 'adoptados' => count(array_filter($filas, fn($r) => $r['adoptado'])),
            'total_u' => array_sum(array_column($totales, 'u')), 'total_v' => round(array_sum(array_column($totales, 'v')), 2),
            'pago' => [
                'total_venta' => array_sum(array_column($ventas, 'total_venta')), 'efectivo' => array_sum(array_column($ventas, 'efectivo')),
                'datafono' => array_sum(array_column($ventas, 'datafono')), 'breb' => array_sum(array_column($ventas, 'breb')),
                'recaudo' => array_sum(array_column($ventas, 'recaudo')), 'diferencia' => array_sum(array_column($ventas, 'diferencia')),
            ],
        ];
    }
    return $res;
}

/** Colegios con ventas en el período (para el filtro): [id => colegio]. */
function cvd_colegios(PDO $bdd, $idPeriodo) {
    $res = [];
    foreach (cvd_formatos($bdd, $idPeriodo) as $f) $res[(int)$f['id_colegio']] = $f['colegio'];
    return $res;
}

/**
 * Ventas por consecutivo (reporte_vd_ventas.php, 2026-11-30, la usuaria): una fila por venta directa (formato no anulado
 * y con pedidos) dentro del alcance, en orden de consecutivo, con el colegio, la fecha, lo vendido (unidades y valor) y
 * cómo se pagó (efectivo, datáfono, QR = Bre-B). Filtros: fechas de venta (desde/hasta, 'Y-m-d' o '') y período (0 = todos).
 * Unidades = suma por título de cvd_vendido_formato. Venta sin cierre de dinero: 'cerrada' = false (pago aún sin registrar).
 */
function cvd_ventas_lista(PDO $bdd, $desde = '', $hasta = '', $idPeriodo = 0) {
    [$alcance, $params] = dm_filtro_alcance_sql();
    $sql = "SELECT f.*, c.colegio, c.dane, c.ciudad, pe.periodo
            FROM formatos_vd f JOIN colegios c ON c.id = f.id_colegio LEFT JOIN periodos pe ON pe.id = f.id_periodo
            WHERE f.estado <> " . FVD_ESTADO_ANULADO . " AND TRIM(f.ids_pedidos) <> ''" . $alcance;
    if ($desde !== '') { $sql .= " AND f.fecha_venta >= ?"; $params[] = $desde; }
    if ($hasta !== '') { $sql .= " AND f.fecha_venta <= ?"; $params[] = $hasta; }
    if ($idPeriodo > 0) { $sql .= " AND f.id_periodo = ?"; $params[] = (int)$idPeriodo; }
    $st = $bdd->prepare($sql . " ORDER BY f.consecutivo");
    $st->execute($params);
    $res = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $etapa = (int)$f['etapa'];
        $vf = cvd_vendido_formato($bdd, $f);
        $res[] = [
            'id' => (int)$f['id'], 'consecutivo' => (int)$f['consecutivo'], 'fecha' => $f['fecha_venta'],
            'id_colegio' => (int)$f['id_colegio'], 'colegio' => $f['colegio'], 'dane' => $f['dane'], 'ciudad' => $f['ciudad'], 'periodo' => $f['periodo'],
            'responsable' => (string)$f['responsable'], 'etapa' => $etapa, 'estado_texto' => fvd_etapa_texto($etapa), 'cerrada' => $etapa >= FVD_ETAPA_CERRADO,
            'unidades' => (int)array_sum(array_column($vf['libros'], 'u')), 'kits' => $vf['kits'],
            'total_venta' => (float)$f['total_venta'], 'efectivo' => (float)$f['efectivo'], 'datafono' => (float)$f['datafono'],
            'qr' => (float)$f['breb'], 'recaudo' => (float)$f['suma_total'], 'diferencia' => (float)$f['diferencia'],
        ];
    }
    return $res;
}

/** 'Y-m-d' válida o ''. */
function cvd_fecha_valida($v) {
    $v = trim((string)$v);
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v ? $v : '';
}
