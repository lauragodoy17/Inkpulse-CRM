<?php
/**
 * /includes/informe_remisiones_producto_datos.php
 * Informe "Remisiones por cliente agrupado por producto" (pedido por la usuaria 2026-12-01, modelo:
 * Hector_2026.xlsx). Sale del reporte "Ventas por Producto Detallado por Documento" de World Office,
 * consultado en vivo, dejando solo remisiones (REM) y devoluciones de remisión (DREM) de prefijo CEUR.
 * Por cliente y por libro van primero las remisiones y luego las devoluciones, cada una con su concepto.
 *
 * El reporte acepta el token permanente de apis_externas si se mandan los tres filtros (empresa,
 * fechas y tipos de documento): verificado en vivo 2026-12-01. Las filas traen el tipo
 * ("REM"/"DREM") y el prefijo, pero no el id del tipo, así que se piden todos y se filtra aquí.
 *
 * El modelo muestra "REM RCEUR"/"DREM RCEUR" (enero a junio de 2026), pero WO solo tiene datos desde
 * julio de 2026 y ahí esa misma numeración sigue como CEUR (RCEUR 7553 el 26/06, CEUR 7558 el 14/07).
 * Ningún documento de WO tiene prefijo RCEUR (revisado 2026-12-01); se acepta por si llega a aparecer.
 */
require_once __DIR__ . '/informe_cobrar_datos.php';

const INFORME_REMPROD_PREFIJOS = ['CEUR', 'RCEUR'];

/** Número del documento para ordenar ("REM CEUR 7558" → 7558). */
function informe_remprod_numero(array $doc) {
    return preg_match('/(\d+)\s*$/', $doc['documento'], $m) ? (int)$m[1] : 0;
}

/**
 * Datos del informe entre dos fechas (Y-m-d). $identificacionCliente (opcional, la que se elige en el
 * desplegable de terceros de WO) deja solo ese cliente. Devuelve ['clientes' => [...]] o ['error' => mensaje].
 * Cada cliente: id, nombre, cantidad, total y 'productos' (código, nombre, cantidad, total,
 * 'documentos': primero las remisiones y luego las devoluciones, cada grupo por fecha y número).
 */
function obtener_informe_remisiones_producto($desde, $hasta, $identificacionCliente = '') {
    $clase = 'documentoMovimientoInventario';
    $r = informe_cobrar_consultar_reporte('obtenerInformacionVentasProductos', 'REPORTE_VENTAS_PRODUCTO', [
        informe_cobrar_filtro('documentoEncabezado.empresa.id', '', null, 0, 6, [INFORME_COBRAR_EMPRESA_WO], $clase),
        informe_cobrar_filtro('documentoEncabezado.fecha', $desde, $hasta, 8, 3, null, $clase),
        informe_cobrar_filtro('documentoEncabezado.documentoTipo.id', '', null, 0, 6, range(1, 80), $clase),
    ], 'documentoEncabezado.prefijo');
    if ($r['status'] !== 'OK') return ['error' => $r['mensaje']];

    $filtro = trim((string)$identificacionCliente);
    $clientes = [];
    foreach ($r['filas'] as $f) {
        $tipo = trim((string)($f['documentoTipo'] ?? ''));
        $prefijo = trim((string)($f['documentoPrefijo'] ?? ''));
        if (!in_array($tipo, ['REM', 'DREM'], true) || !in_array($prefijo, INFORME_REMPROD_PREFIJOS, true)) continue;

        $id = trim((string)($f['idCliente'] ?? ''));
        $nombre = trim((string)($f['cliente'] ?? ''));
        if ($filtro !== '' && $id !== $filtro) continue;

        $codigo = trim((string)($f['codigoInventario'] ?? ''));
        $producto = trim((string)($f['inventario'] ?? '')) ?: trim("$codigo " . ($f['descripcionInventario'] ?? ''));
        $cantidad = (float)($f['cantidad'] ?? 0);
        $total = (float)($f['total'] ?? 0);

        $claveCliente = $id !== '' ? $id : $nombre;
        $claveProducto = $codigo !== '' ? $codigo : $producto;
        if (!isset($clientes[$claveCliente])) {
            $clientes[$claveCliente] = ['id' => $id, 'nombre' => $nombre, 'cantidad' => 0.0, 'total' => 0.0, 'productos' => []];
        }
        $c = &$clientes[$claveCliente];
        if (!isset($c['productos'][$claveProducto])) {
            $c['productos'][$claveProducto] = ['codigo' => $codigo, 'nombre' => $producto, 'cantidad' => 0.0, 'total' => 0.0, 'documentos' => []];
        }
        $p = &$c['productos'][$claveProducto];
        $p['documentos'][] = [
            'tipo' => $tipo,
            'documento' => preg_replace('/\s+/', ' ', trim((string)($f['documento'] ?? "$tipo $prefijo " . ($f['documentoNumero'] ?? '')))),
            'fecha' => informe_cobrar_fecha_sql($f['fechaCalculada'] ?? ''),
            'concepto' => trim((string)($f['concepto'] ?? '')),
            'cantidad' => $cantidad,
            'total' => $total,
        ];
        $p['cantidad'] += $cantidad;
        $p['total'] += $total;
        $c['cantidad'] += $cantidad;
        $c['total'] += $total;
        unset($p, $c);
    }

    $ordenDocs = fn($a, $b) => [$a['tipo'] === 'DREM', $a['fecha'], informe_remprod_numero($a)]
                           <=> [$b['tipo'] === 'DREM', $b['fecha'], informe_remprod_numero($b)];
    foreach ($clientes as &$c) {
        foreach ($c['productos'] as &$p) usort($p['documentos'], $ordenDocs);
        unset($p);
        uasort($c['productos'], fn($a, $b) => strcmp($a['nombre'], $b['nombre']));
        $c['productos'] = array_values($c['productos']);
    }
    unset($c);
    uasort($clientes, function ($a, $b) {
        $claveA = informe_cobrar_clave_orden($a['nombre']);
        $claveB = informe_cobrar_clave_orden($b['nombre']);
        return strcmp($claveA['persona'], $claveB['persona'])
            ?: ($claveA['temporada'] <=> $claveB['temporada'])
            ?: strcmp($a['nombre'], $b['nombre']);
    });

    return ['clientes' => array_values($clientes)];
}
