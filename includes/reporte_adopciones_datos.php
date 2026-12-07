<?php
/**
 * Reporte de adopciones (pedido de la usuaria 2026-12-07): una fila por colegio con adopción definida en el
 * periodo, con el # de reporte de adopción, asesor, colegio, valor neto, descuento promedio y si la adopción
 * está cerrada o abierta.
 *
 * Cada dato se calcula igual que en el Excel individual de la adopción (php/adopcion_excel.php), para que
 * los dos coincidan:
 *   - # de reporte: presupuestos.year + "-" + presupuestos.conse (de los libros definidos).
 *   - Asesor: el usuario de la zona del colegio; si ese usuario es tipo 6, el responsable del colegio.
 *   - Valor neto: "TOTAL VENTA" de la venta estimada = Σ precio con descuento × compradores activos, con
 *     compradores = piso(alumnos del curso × tasa de compra). El curso es el del área objetiva (solo las que
 *     tienen código) o, si no hay, el del libro.
 *   - Descuento promedio: promedio de descuento_d de los libros definidos (o de descuento si da 0), en %.
 *   - Estado: recursos.cerrado (includes/adopcion_cerrada.php).
 *
 * Solo cuentan los colegios del calendario del periodo: una adopción montada en un periodo de otro calendario
 * (p. ej. la 27-4 de un colegio B en 2027) no sale. Ver includes/periodo_calendario.php.
 */
require_once __DIR__ . '/adopcion_cerrada.php';

const RA_ESTADOS = ['todas' => 'Todas', 'abiertas' => 'Abiertas', 'cerradas' => 'Cerradas'];

/**
 * Empresas para el filtro del reporte (2026-12-07), como en agregar_colegio.php: 'eureka' = todas las zonas
 * EUREKA/...; las demás son las zonas de los distribuidores (sin las de prueba de ALEJANDRO). Clave => nombre.
 */
function ra_empresas(PDO $bdd) {
    $empresas = ['eureka' => 'EUREKA'];
    $stmt = $bdd->query("SELECT codigo, zona FROM zonas WHERE zona NOT LIKE 'EUREKA%' AND zona NOT LIKE 'ALEJANDRO%' ORDER BY zona");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $z) $empresas[(string)$z['codigo']] = (string)$z['zona'];
    return $empresas;
}

/** Empresa del colegio según su zona: EUREKA para las zonas EUREKA/..., si no el nombre de la zona (distribuidor). */
function ra_nombre_empresa($zona) {
    $zona = trim((string)$zona);
    return stripos($zona, 'EUREKA') === 0 ? 'EUREKA' : $zona;
}

/** Condición SQL sobre c.cod_zona para la empresa elegida ('' = todas). Agrega el parámetro a $params. */
function ra_condicion_empresa($empresa, array &$params) {
    if ($empresa === '' || $empresa === null) return '';
    if ($empresa === 'eureka') return " AND c.cod_zona IN (SELECT codigo FROM zonas WHERE zona LIKE 'EUREKA%')";
    $params[] = (string)$empresa;
    return " AND c.cod_zona = ?";
}

/**
 * Filas del reporte. $codZona limita a los colegios de esa zona (usuarios que no son administradores);
 * null = todos. $estado: 'todas' | 'abiertas' | 'cerradas'. $empresa: clave de ra_empresas() o '' = todas.
 */
function ra_filas(PDO $bdd, $idPeriodo, $estado = 'todas', $codZona = null, $empresa = '') {
    asegurar_columna_cerrado($bdd);
    $idPeriodo = (int)$idPeriodo;

    $sql = "SELECT p.id_colegio, p.cod_area, p.precio, p.tasa_compra, p.tasa_compra_d, p.descuento, p.descuento_d,
                   p.conse, p.year, l.id_grado, c.colegio, c.cod_zona, c.responsable, z.zona
              FROM presupuestos p
              JOIN libros l ON l.id = p.id_libro
              JOIN colegios c ON c.id = p.id_colegio
              LEFT JOIN zonas z ON z.codigo = c.cod_zona
             WHERE p.id_periodo = ? AND p.definido = '1'
               AND c.id_calendario = (SELECT pe.id_calendario FROM periodos pe WHERE pe.id = p.id_periodo)";
    $params = [$idPeriodo];
    if ($codZona !== null) {
        $sql .= " AND c.cod_zona = ?";
        $params[] = $codZona;
    }
    $sql .= ra_condicion_empresa($empresa, $params);
    $stmt = $bdd->prepare($sql);
    $stmt->execute($params);
    $porColegio = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $porColegio[(int)$r['id_colegio']][] = $r;
    if (!$porColegio) return [];

    $ids = array_keys($porColegio);
    $ph = implode(',', array_fill(0, count($ids), '?'));

    // Alumnos por colegio y curso.
    $alumnos = [];
    $stmt = $bdd->prepare("SELECT id_colegio, id_grado, SUM(alumnos) AS alumnos FROM grados_paralelos
                            WHERE id_colegio IN ($ph) AND id_periodo = ? AND alumnos > 0 GROUP BY id_colegio, id_grado");
    $stmt->execute(array_merge($ids, [$idPeriodo]));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $alumnos[(int)$r['id_colegio']][(int)$r['id_grado']] = (int)$r['alumnos'];

    // Curso de las áreas objetivas con código (las de código vacío no aplican: ver php/adopcion_excel.php).
    $gradoArea = [];
    $stmt = $bdd->prepare("SELECT id_colegio, codigo, id_grado_otro FROM areas_objetivas
                            WHERE id_colegio IN ($ph) AND id_periodo = ? AND codigo <> ''");
    $stmt->execute(array_merge($ids, [$idPeriodo]));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $gradoArea[(int)$r['id_colegio']][$r['codigo']] = (int)$r['id_grado_otro'];

    // Estado de la adopción.
    $cerrada = [];
    $stmt = $bdd->prepare("SELECT id_colegio, MAX(cerrado) FROM recursos WHERE id_colegio IN ($ph) AND id_periodo = ? GROUP BY id_colegio");
    $stmt->execute(array_merge($ids, [$idPeriodo]));
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $r) $cerrada[(int)$r[0]] = (int)$r[1] === 1;

    // Asesor por zona (misma consulta del Excel de la adopción).
    $asesorZona = [];
    $stmtAsesor = $bdd->prepare("SELECT nombres, apellidos, tipo FROM usuarios WHERE cod_zona = ?");

    $filas = [];
    foreach ($porColegio as $idColegio => $libros) {
        $esCerrada = $cerrada[$idColegio] ?? false;
        if ($estado === 'abiertas' && $esCerrada) continue;
        if ($estado === 'cerradas' && !$esCerrada) continue;

        $primero = $libros[0];
        $zona = (string)$primero['cod_zona'];
        if (!array_key_exists($zona, $asesorZona)) {
            $stmtAsesor->execute([$zona]);
            $asesorZona[$zona] = $stmtAsesor->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $u = $asesorZona[$zona];
        $nombreUsuario = trim(($u['nombres'] ?? '') . ' ' . ($u['apellidos'] ?? ''));
        $asesor = ($u && (int)$u['tipo'] === 6) ? trim((string)$primero['responsable']) : $nombreUsuario;
        // Distribuidor sin responsable en el colegio: al menos el nombre del distribuidor, no la celda vacía.
        if ($asesor === '') $asesor = $nombreUsuario;

        $valorNeto = 0.0;
        $sumaDescD = 0.0;
        $sumaDesc = 0.0;
        $conse = null;
        foreach ($libros as $l) {
            $grado = ($l['cod_area'] !== '' && $l['cod_area'] !== null) ? ($gradoArea[$idColegio][$l['cod_area']] ?? 0) : 0;
            if ($grado === 0) $grado = (int)$l['id_grado'];
            $alumnosCurso = $alumnos[$idColegio][$grado] ?? 0;

            $tasa = (float)$l['tasa_compra_d'] != 0.0 ? (float)$l['tasa_compra_d'] : (float)$l['tasa_compra'];
            $desc = (float)$l['descuento_d'] != 0.0 ? (float)$l['descuento_d'] : (float)$l['descuento'];
            $compradores = floor($alumnosCurso * $tasa);
            $valorNeto += ((float)$l['precio'] - (float)$l['precio'] * $desc) * $compradores;

            $sumaDescD += (float)$l['descuento_d'];
            $sumaDesc += (float)$l['descuento'];
            if ($conse === null && $l['conse'] !== null && $l['conse'] !== '') $conse = $l;
        }
        $n = count($libros);
        $descProm = $sumaDescD / $n;
        if ($descProm == 0) $descProm = $sumaDesc / $n;

        $filas[] = [
            'id_colegio' => $idColegio,
            'reporte'    => $conse ? $conse['year'] . '-' . $conse['conse'] : '',
            'conse'      => $conse ? (int)$conse['conse'] : PHP_INT_MAX,
            'empresa'    => ra_nombre_empresa($primero['zona']),
            'asesor'     => $asesor,
            'colegio'    => (string)$primero['colegio'],
            'valor_neto' => round($valorNeto),
            'descuento'  => round($descProm * 100),
            'cerrada'    => $esCerrada,
        ];
    }

    usort($filas, fn($a, $b) => [$a['conse'], $a['colegio']] <=> [$b['conse'], $b['colegio']]);
    return $filas;
}

/**
 * Libros consolidados (2026-12-07): cada libro de las adopciones definidas del periodo una sola vez, aunque
 * esté en las adopciones de varios asesores o colegios. El precio es el del catálogo (libros.precio): en unas
 * pocas adopciones quedó un precio distinto y agrupar por él repetiría el libro. Mismos filtros de estado y
 * zona que ra_filas(). 'reportes' = los # de reporte de adopción (year-conse) donde está el libro.
 */
function ra_libros_consolidados(PDO $bdd, $idPeriodo, $estado = 'todas', $codZona = null) {
    asegurar_columna_cerrado($bdd);
    $bdd->exec("SET SESSION group_concat_max_len = 100000"); // un libro puede estar en cientos de adopciones
    $sql = "SELECT l.id, l.isbn, l.libro, e.editorial, l.precio, COUNT(DISTINCT p.id_colegio) AS colegios,
                   GROUP_CONCAT(DISTINCT CONCAT(p.year, '-', p.conse) ORDER BY p.year + 0, p.conse + 0 SEPARATOR ', ') AS reportes
              FROM presupuestos p
              JOIN libros l ON l.id = p.id_libro
              JOIN colegios c ON c.id = p.id_colegio
              LEFT JOIN editoriales e ON e.id = l.editorial
             WHERE p.id_periodo = ? AND p.definido = '1'
               AND c.id_calendario = (SELECT pe.id_calendario FROM periodos pe WHERE pe.id = p.id_periodo)";
    $params = [(int)$idPeriodo];
    if ($codZona !== null) {
        $sql .= " AND c.cod_zona = ?";
        $params[] = $codZona;
    }
    $cerrada = "EXISTS (SELECT 1 FROM recursos r WHERE r.id_colegio = p.id_colegio AND r.id_periodo = p.id_periodo AND r.cerrado = 1)";
    if ($estado === 'cerradas') $sql .= " AND $cerrada";
    if ($estado === 'abiertas') $sql .= " AND NOT $cerrada";
    $sql .= " GROUP BY l.id, l.isbn, l.libro, e.editorial, l.precio ORDER BY l.libro, l.isbn";
    $stmt = $bdd->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
