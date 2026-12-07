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
 */
require_once __DIR__ . '/adopcion_cerrada.php';

const RA_ESTADOS = ['todas' => 'Todas', 'abiertas' => 'Abiertas', 'cerradas' => 'Cerradas'];

/**
 * Filas del reporte. $codZona limita a los colegios de esa zona (usuarios que no son administradores);
 * null = todos. $estado: 'todas' | 'abiertas' | 'cerradas'.
 */
function ra_filas(PDO $bdd, $idPeriodo, $estado = 'todas', $codZona = null) {
    asegurar_columna_cerrado($bdd);
    $idPeriodo = (int)$idPeriodo;

    $sql = "SELECT p.id_colegio, p.cod_area, p.precio, p.tasa_compra, p.tasa_compra_d, p.descuento, p.descuento_d,
                   p.conse, p.year, l.id_grado, c.colegio, c.cod_zona, c.responsable
              FROM presupuestos p
              JOIN libros l ON l.id = p.id_libro
              JOIN colegios c ON c.id = p.id_colegio
             WHERE p.id_periodo = ? AND p.definido = '1'";
    $params = [$idPeriodo];
    if ($codZona !== null) {
        $sql .= " AND c.cod_zona = ?";
        $params[] = $codZona;
    }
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
        $asesor = ($u && (int)$u['tipo'] === 6) ? (string)$primero['responsable'] : trim(($u['nombres'] ?? '') . ' ' . ($u['apellidos'] ?? ''));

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
