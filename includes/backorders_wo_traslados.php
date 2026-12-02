<?php
/**
 * Salidas y entradas de almacén (traslados, código SA en World Office) en backorders — pedido por
 * la usuaria 2026-11-27, después de que el tipo de documento TRASLADO ("SALIDA Y ENTRADA DE
 * ALMACEN", tipo_doc.tipo) quedó permitido para las OP de pedidos de venta (includes/tipos_doc_op.php).
 *
 * Qué SA cuenta como despachado (la usuaria, 2026-12-02): SOLO los de prefijo 27 cuyo tercero NO es
 * Eureka. World Office tiene cientos de SA internos que también traen "OP ...; PED ..." en el
 * concepto y no son despachos al cliente: armado/desarme de paquetes y entradas de producto
 * terminado (prefijos T27, T-26) y, con el mismo prefijo 27, traslados entre bodegas a nombre de
 * Eureka (General a Muestras, Muestras General a General). Caso real: OP 6731 / PED 2140 tiene el
 * SA 27-7 (Muestras General a General, tercero Eureka) y el SA 27-8 (Engativá a Ciudad Montes,
 * tercero cliente) con los mismos libros; solo cuenta el 27-8 — sumar los dos los contaba doble.
 *
 * Cómo se liga un SA a su OP (cualquier estado salvo Anulada: la OP 6731 sigue Pendiente con su SA
 * ya hecho; y de cualquier tipo de documento, siempre que sea de un pedido de venta):
 *  1. El concepto del SA trae "OP <año>-<id de esa OP>".
 *  2. O el "Núm. de documento" de la OP es el del SA con su prefijo ("27 8").
 *  3. O el "Núm. de documento" es solo el número y un solo SA de los que cuentan tiene ese número.
 * Los números de SA se repiten entre prefijos, así que se guardan como "PREFIJO NUMERO"
 * (backorders_sa_numero()) en backorder_wo_docs / backorder_wo_renglones, igual que una REM/FV.
 * La relación OP → SA queda en backorder_wo_sa_op y calcular_lineas_backorder() la usa para sumar
 * el SA al pedido de la OP.
 */
require_once __DIR__ . '/prueba_post2.php';
require_once __DIR__ . '/api_wo_cliente.php';
require_once __DIR__ . '/backorders_wo_anulados.php';
require_once __DIR__ . '/backorders_wo_devoluciones.php'; // backorders_devol_extraer_op()

const BACKORDERS_SA_MAX_RENGLONES = 120;
// Prefijo de los SA que son despacho a un cliente y tercero de World Office que es la propia Eureka
// (EUREKA CONTENIDOS EDUCATIVOS SAS, NIT 900677076): sus SA son traslados internos.
const BACKORDERS_SA_PREFIJO = '27';
const BACKORDERS_SA_TERCERO_EUREKA = 1;

function backorders_sa_crear_tablas($bdd) {
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $bdd->exec("CREATE TABLE IF NOT EXISTS backorder_wo_sa_op (
        id_op INT NOT NULL,
        id_wo INT NOT NULL,
        numero VARCHAR(30) NOT NULL,
        updated_at DATETIME NULL,
        PRIMARY KEY (id_op, id_wo),
        KEY idx_numero (numero)
    )");
}

/** "T-26" + "870" → "T26 870"; sin prefijo → "870". Mismo formato para el SA y para el n_doc de la OP. */
function backorders_sa_numero($prefijo, $numero) {
    $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$prefijo));
    $n = preg_replace('/\D/', '', (string)$numero);
    return trim($p . ' ' . $n);
}

/** El "Núm. de documento" escrito en la OP ("T27 1", "SA T-26 870", "SALIDA Y ENTRADA 408") → "T27 1" / "408". */
function backorders_sa_numero_op($nDoc) {
    $t = strtoupper(trim((string)$nDoc));
    $t = preg_replace('/\b(SALIDA|ENTRADA|Y|DE|ALMACEN|ALMACÉN|TRASLADO|SA)\b/u', ' ', $t);
    // El último número es el consecutivo; lo de antes ("T27", "T-26", "27"), el prefijo.
    if (!preg_match('/^(.*?)[\s:#.-]*(\d+)$/', trim($t), $m)) return '';
    return backorders_sa_numero($m[1], $m[2]);
}

/** ¿Este SA del listado de World Office cuenta como despacho? Prefijo 27 y tercero distinto de Eureka. */
function backorders_sa_cuenta(array $row, $prefijo) {
    if (trim($prefijo) !== BACKORDERS_SA_PREFIJO) return false;
    if (isset($row['idTerceroExterno'])) return (int)$row['idTerceroExterno'] !== BACKORDERS_SA_TERCERO_EUREKA;
    return stripos((string)($row['terceroExterno'] ?? ''), 'EUREKA CONTENIDOS') === false;
}

/**
 * Una pasada del sync de SA (php/sync_backorders_wo_rapido.php?tipoDocumento=SA). Devuelve el mismo
 * resumen que REM/FV, o ['error' => mensaje].
 */
function backorders_sync_traslados($bdd) {
    backorders_crear_tablas_wo($bdd);
    backorders_sa_crear_tablas($bdd);
    $resumen = ['documentos' => 0, 'nuevos' => 0, 'modificados' => 0, 'anulados' => 0, 'eliminados' => 0,
                'verificados' => 0, 'sinVerificar' => 0, 'errores' => 0, 'faltan' => 0];

    // OPs no anuladas de pedidos de venta (directas o agrupadas), en cualquier estado y de cualquier tipo.
    $ops = []; // id_op => numero canónico escrito en la OP (puede ser '')
    $stmt = $bdd->query("SELECT o.id, o.n_doc FROM ordenes_pedidos o
                          WHERE o.estado != 4
                            AND (o.id_pedido > 0 OR EXISTS (SELECT 1 FROM op_pedidos_agrupados a WHERE a.op = o.id))");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $ops[(int)$r['id']] = backorders_sa_numero_op($r['n_doc']);

    // ── Listado completo de SA en World Office (sin filtro de moneda: un traslado no tiene) ──
    $filtros = [crear_filtro_api('documentoTipo.codigoDocumento', 'SA', 0, 0)];
    $primera = listar_documentos_salida_almacen($filtros, 0, 500);
    if (($primera['status'] ?? 'error') !== 'OK') {
        return ['error' => 'Error consultando World Office: ' . ($primera['userMessage'] ?? $primera['mensaje_interno'] ?? 'desconocido')];
    }
    $filasWo = $primera['data']['content'] ?? [];
    $totalPaginas = (int)($primera['data']['totalPages'] ?? 1);
    if ($totalPaginas > 1) {
        $peticiones = [];
        for ($p = 1; $p < $totalPaginas; $p++) {
            $peticiones[$p] = ['endpoint' => '/inventarios/listarDocumentoSalidaAlmacen', 'metodo' => 'POST',
                'datos' => cuerpo_listar_documentos_salida_almacen($filtros, $p, 500)];
        }
        foreach (hacer_peticiones_api_paralelo($peticiones) as $resp) {
            if (($resp['status'] ?? '') !== 'OK') return ['error' => 'Error consultando World Office (página del listado).'];
            foreach ($resp['data']['content'] ?? [] as $row) $filasWo[] = $row;
        }
    }
    $lista = []; // id_wo => doc
    $porNumeroSolo = []; // numero sin prefijo => [id_wo, ...]
    $porNumero = []; // numero canónico => [id_wo, ...]
    foreach ($filasWo as $row) {
        if (empty($row['id'])) continue;
        $prefijo = $row['prefijo']['nombre'] ?? ($row['prefijo'] ?? '');
        $prefijo = is_array($prefijo) ? '' : (string)$prefijo;
        if (!backorders_sa_cuenta($row, $prefijo)) continue; // traslado interno, armado de paquetes, etc.
        $idWo = (int)$row['id'];
        $doc = [
            'id_wo' => $idWo,
            'numero' => backorders_sa_numero($prefijo, $row['numero'] ?? ''),
            'prefijo' => $prefijo,
            'fecha' => backorders_fecha_wo($row['fecha'] ?? ''),
            'concepto' => (string)($row['concepto'] ?? ''),
            'anulado' => !empty($row['senAnulado']),
            'fecha_modificacion' => (string)($row['fechaModificacion'] ?? ''),
        ];
        $lista[$idWo] = $doc;
        $porNumero[$doc['numero']][] = $idWo;
        $porNumeroSolo[preg_replace('/\D/', '', (string)($row['numero'] ?? ''))][] = $idWo;
    }
    $resumen['documentos'] = count($lista);

    // ── OP TRASLADO → SA ──
    $ligados = []; // id_op => [id_wo => true]
    foreach ($lista as $idWo => $doc) {
        $idOp = backorders_devol_extraer_op($doc['concepto']);
        if ($idOp && isset($ops[$idOp])) $ligados[$idOp][$idWo] = true;
    }
    foreach ($ops as $idOp => $num) {
        if (isset($ligados[$idOp]) || $num === '') continue;
        if (strpos($num, ' ') !== false) {
            foreach ($porNumero[$num] ?? [] as $idWo) $ligados[$idOp][$idWo] = true;
        } elseif (count($porNumeroSolo[$num] ?? []) === 1) {
            $ligados[$idOp][$porNumeroSolo[$num][0]] = true;
        }
    }
    // verificados = SA ligados a una OP de pedido; sinVerificar = SA que cuentan pero no se ligaron a ninguna.
    $saLigados = [];
    foreach ($ligados as $idsWo) $saLigados += $idsWo;
    $resumen['verificados'] = count($saLigados);
    $resumen['sinVerificar'] = count($lista) - count($saLigados);

    $bdd->beginTransaction();
    $bdd->exec("DELETE FROM backorder_wo_sa_op");
    $stmtMapa = $bdd->prepare("INSERT INTO backorder_wo_sa_op (id_op, id_wo, numero, updated_at) VALUES (?, ?, ?, NOW())");
    $necesarios = []; // id_wo => true
    foreach ($ligados as $idOp => $idsWo) {
        foreach (array_keys($idsWo) as $idWo) {
            $stmtMapa->execute([$idOp, $idWo, $lista[$idWo]['numero']]);
            $necesarios[$idWo] = true;
        }
    }
    $bdd->commit();

    // ── Lo guardado ──
    $guardados = [];
    foreach ($bdd->query("SELECT id_wo, numero, anulado, eliminado, fecha_modificacion FROM backorder_wo_docs WHERE tipo_documento = 'SA'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $guardados[(int)$r['id_wo']] = $r;
    }

    $aTraer = [];
    foreach (array_keys($necesarios) as $idWo) {
        $doc = $lista[$idWo];
        $g = $guardados[$idWo] ?? null;
        if ($doc['anulado']) {
            if (!$g || !(int)$g['anulado']) {
                backorders_marcar_doc_anulado($bdd, 'SA', $doc['numero'], $idWo, $doc['prefijo'], $doc['fecha']);
                $resumen['anulados']++;
            }
            continue;
        }
        if (!$g || (int)$g['anulado']) $aTraer[$idWo] = 'nuevo';
        elseif ((string)$g['fecha_modificacion'] !== $doc['fecha_modificacion']) $aTraer[$idWo] = 'modificado';
    }

    // ── Renglones de los nuevos/modificados ──
    $resumen['faltan'] = max(0, count($aTraer) - BACKORDERS_SA_MAX_RENGLONES);
    $aTraer = array_slice($aTraer, 0, BACKORDERS_SA_MAX_RENGLONES, true);
    if ($aTraer) {
        $peticiones = [];
        foreach (array_keys($aTraer) as $idWo) {
            $peticiones[$idWo] = ['endpoint' => '/documentos/getRenglonesByDocumentoEncabezado/' . $idWo, 'metodo' => 'POST',
                'datos' => cuerpo_renglones_documento(0, 200)];
        }
        $stmtDoc = $bdd->prepare("
            INSERT INTO backorder_wo_docs (tipo_documento, numero, id_wo, prefijo, fecha, anulado, eliminado, fecha_modificacion, created_at, updated_at)
            VALUES ('SA', ?, ?, ?, ?, 0, 0, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE id_wo = VALUES(id_wo), prefijo = VALUES(prefijo), fecha = VALUES(fecha),
                anulado = 0, eliminado = 0, fecha_modificacion = VALUES(fecha_modificacion), updated_at = NOW()
        ");
        $stmtDel = $bdd->prepare("DELETE FROM backorder_wo_renglones WHERE id_wo = ? AND tipo_documento = 'SA'");
        $stmtRenglon = $bdd->prepare("INSERT INTO backorder_wo_renglones (id_wo, tipo_documento, id_libro, isbn, descripcion, cantidad, created_at)
                                      VALUES (?, 'SA', ?, ?, ?, ?, NOW())");
        foreach (hacer_peticiones_api_paralelo($peticiones, 8) as $idWo => $resp) {
            if (($resp['status'] ?? '') !== 'OK') { $resumen['errores']++; continue; }
            $doc = $lista[$idWo];
            $bdd->beginTransaction();
            try {
                $stmtDoc->execute([$doc['numero'], $idWo, $doc['prefijo'], $doc['fecha'], $doc['fecha_modificacion']]);
                $stmtDel->execute([$idWo]);
                foreach ($resp['data']['content'] ?? [] as $r) {
                    // inventario.id = id de INVENTARIO de World Office (se cruza contra libros.id_wo).
                    $inv = $r['inventario'] ?? [];
                    $stmtRenglon->execute([$idWo, $inv['id'] ?? null, $inv['codigo'] ?? null, $inv['descripcion'] ?? null, (float)($r['cantidad'] ?? 0)]);
                }
                $bdd->commit();
                $aTraer[$idWo] === 'nuevo' ? $resumen['nuevos']++ : $resumen['modificados']++;
            } catch (Exception $e) {
                $bdd->rollBack();
                $resumen['errores']++;
            }
        }
    }

    // ── Guardados que ya no salen en el listado: solo un NOT_FOUND confirma que se eliminó ──
    $noVistos = [];
    foreach ($guardados as $idWo => $g) if (!(int)$g['eliminado'] && !isset($lista[$idWo])) $noVistos[$idWo] = $g['numero'];
    if ($noVistos) {
        $peticiones = [];
        foreach (array_slice(array_keys($noVistos), 0, 100) as $idWo) {
            $peticiones[$idWo] = ['endpoint' => '/inventarios/getDocumentoSalidaAlmacenId/' . $idWo, 'metodo' => 'GET'];
        }
        foreach (hacer_peticiones_api_paralelo($peticiones, 8) as $idWo => $resp) {
            if (($resp['status'] ?? '') === 'NOT_FOUND') {
                backorders_marcar_doc_anulado($bdd, 'SA', $noVistos[$idWo], $idWo, '', null, true);
                $resumen['eliminados']++;
            }
        }
    }
    return $resumen;
}
