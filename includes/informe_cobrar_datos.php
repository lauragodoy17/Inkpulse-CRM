<?php
/**
 * /includes/informe_cobrar_datos.php
 * Informe de ventas por cobrar por cliente (pedido por la usuaria 2026-11-03, modelo:
 * Informe_Ventas_por_Cobrar_por_Cliente.xlsx). Junta por número de identificación dos reportes de
 * World Office consultados en vivo:
 *  - "Estado de Cuenta Saldos" (cuentas por cobrar, a una fecha de corte): origen "Cartera".
 *  - "Ventas por Documento" (entre dos fechas), solo REM y DREM: origen "Remisiones".
 *
 * Viven en el microservicio de reportes y sí aceptan el token permanente de apis_externas. Si falta
 * un filtro obligatorio, el servicio responde "codigoError 003", el mismo código que da un token
 * inválido: confirmado en vivo 2026-11-03, antes de agregar el tipo de cuenta y los tipos de documento.
 *
 * Cada cliente se parte en dos bloques y NETO es la suma de los dos subtotales (ver
 * informe_cobrar_es_abono()). Ojo: el Estado de Cuenta solo trae lo que sigue abierto; un recibo de
 * caja ya cruzado por completo contra sus facturas no sale aquí, igual que esas facturas.
 */
require_once __DIR__ . '/../conexion/api_wo_config.php';
require_once __DIR__ . '/matching_colegios.php';

const INFORME_COBRAR_EMPRESA_WO = 1;
const INFORME_COBRAR_TIPO_CUENTA_POR_COBRAR = '2';
// Pedido por la usuaria 2026-11-04: comprobantes de egreso, notas contables y nómina no van en el informe.
const INFORME_COBRAR_CODIGOS_EXCLUIDOS = ['CE', 'NC', 'NO'];

function informe_cobrar_clasificacion($codigo) {
    $nombres = [
        'FV' => 'Factura de venta', 'SI' => 'Saldo inicial', 'NCV' => 'Nota crédito de venta', 'NC' => 'Nota contable',
        'POS' => 'Venta POS', 'RC' => 'Recibo de caja', 'CE' => 'Comprobante de egreso', 'NO' => 'Nómina',
        'REM' => 'Remisión', 'DREM' => 'Devolución de remisión',
    ];
    return $nombres[$codigo] ?? $codigo;
}

/**
 * Reglas de la usuaria 2026-11-03: los recibos de caja siempre van a SUB TOTAL ABONOS y los saldos
 * iniciales nunca (restan o suman en SUBTOTAL DESPACHOS). Lo demás va por signo: negativo a abonos.
 */
function informe_cobrar_es_abono($codigo, $valor) {
    if ($codigo === 'RC') return true;
    if ($codigo === 'SI') return false;
    return $valor < 0;
}

/**
 * Clave para dejar seguidas las cuentas de una misma persona: ['persona' => nombre comparable sin el
 * prefijo de temporada ni "venta(s)"/"muestra(s)", 'temporada' => número del prefijo, 0 si no tiene].
 * Así "AA26- HECTOR MORALES" y "AA27- HECTOR MORALES - VENTAS" quedan juntos y en orden de temporada.
 */
function informe_cobrar_clave_orden($nombre) {
    $n = normalizar_nombre_colegio($nombre);
    $temporada = preg_match('/^aa\s*(\d+)\b/', $n, $m) ? (int)$m[1] : 0;
    $n = preg_replace('/^aa\s*\d+\b/', '', $n);
    $n = preg_replace('/\b(ventas?|muestras?)\b/', '', $n);
    return ['persona' => trim(preg_replace('/\s+/', ' ', $n)), 'temporada' => $temporada];
}

/** Consulta un reporte del microservicio: ['status' => 'OK', 'filas' => ...] o ['status' => 'error', 'mensaje' => ...]. */
function informe_cobrar_consultar_reporte($accion, $codigo, array $filtros, $columnaOrdenar) {
    $ch = curl_init('https://wo-reportes-prodinst1-dufecyb8a4cbejdx.eastus2-01.azurewebsites.net/reporte/mensaje');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: text/plain',   // así lo manda la propia interfaz de WO
        'Accept: application/json',
        'Authorization: ' . API_TOKEN,
        'Origin: https://worldoffice.cloud',
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'id' => null, 'accion' => $accion, 'codigo' => $codigo, 'canal' => 'WEB',
        'filtro' => ['columnaOrdenar' => $columnaOrdenar, 'orden' => 'ASC', 'filtros' => $filtros, 'opcionesAdicionales' => []],
    ]));
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    $respuesta = curl_exec($ch);
    if ($respuesta === false) return ['status' => 'error', 'mensaje' => 'No se pudo conectar con World Office: ' . curl_error($ch)];

    $data = json_decode($respuesta, true);
    if (!is_array($data)) return ['status' => 'error', 'mensaje' => 'World Office no devolvió una respuesta válida.'];
    if (!isset($data['rows'])) {
        $error = $data['codigoError'] ?? ($data[0]['codigoError'] ?? 'desconocido');
        return ['status' => 'error', 'mensaje' => "World Office rechazó la consulta de $codigo (código $error)."];
    }
    return ['status' => 'OK', 'filas' => $data['rows']];
}

function informe_cobrar_filtro($atributo, $valor, $valor2, $tipoFiltro, $tipoDato, $valores, $clase) {
    return ['atributo' => $atributo, 'valor' => $valor, 'valor2' => $valor2, 'tipoFiltro' => $tipoFiltro, 'tipoDato' => $tipoDato,
            'nombreColumna' => null, 'valores' => $valores, 'clase' => $clase, 'operador' => 0];
}

function informe_cobrar_fecha_sql($fecha) {
    return preg_match('#^(\d{2})/(\d{2})/(\d{4})#', trim((string)$fecha), $m) ? "$m[3]-$m[2]-$m[1]" : null;
}

/** Valida una fecha Y-m-d; si no sirve, devuelve $porDefecto. */
function informe_cobrar_fecha_valida($fecha, $porDefecto) {
    $fecha = trim((string)$fecha);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return $fecha;
    return $porDefecto;
}

/** "REM CEUR  7558" → "REM CEUR 7558", para cruzar el mismo documento entre dos reportes. */
function informe_cobrar_clave_documento($documento) {
    return preg_replace('/\s+/', ' ', trim((string)$documento));
}

/**
 * Concepto de cada remisión y devolución: ["REM CEUR 7558" => concepto]. "Ventas por Documento" no lo
 * trae; sale de "Ventas por Producto" (una fila por libro, todas con el concepto del documento).
 * Devuelve null si World Office no respondió.
 */
function informe_cobrar_conceptos_remisiones($desde, $hasta) {
    $clase = 'documentoMovimientoInventario';
    $r = informe_cobrar_consultar_reporte('obtenerInformacionVentasProductos', 'REPORTE_VENTAS_PRODUCTO', [
        informe_cobrar_filtro('documentoEncabezado.empresa.id', '', null, 0, 6, [INFORME_COBRAR_EMPRESA_WO], $clase),
        informe_cobrar_filtro('documentoEncabezado.fecha', $desde, $hasta, 8, 3, null, $clase),
        informe_cobrar_filtro('documentoEncabezado.documentoTipo.id', '', null, 0, 6, range(1, 80), $clase),
    ], 'documentoEncabezado.prefijo');
    if ($r['status'] !== 'OK') return null;
    $conceptos = [];
    foreach ($r['filas'] as $f) {
        if (!in_array($f['documentoTipo'] ?? '', ['REM', 'DREM'], true)) continue;
        $concepto = trim((string)($f['concepto'] ?? ''));
        if ($concepto !== '') $conceptos[informe_cobrar_clave_documento($f['documento'] ?? '')] = $concepto;
    }
    return $conceptos;
}

/**
 * Datos del informe. Devuelve ['clientes' => [...], 'control_cartera' => float, 'control_remisiones' => float],
 * clientes ordenados por persona y temporada (ver informe_cobrar_clave_orden()), o ['error' => mensaje]
 * si falla algún reporte. Los controles tampoco cuentan los documentos excluidos, para que la diferencia
 * del Excel siga dando 0.
 */
function obtener_informe_cobrar($corte, $ventasDesde, $ventasHasta) {
    // Tipos de cuenta (enum del portal): 1 = por pagar, 2 = por cobrar. Tipos de dato: 1 boolean,
    // 3 fecha, 4 long, 6 lista. Tipos de filtro: 0 igual, 6 menor o igual, 8 entre.
    $cartera = informe_cobrar_consultar_reporte('obtenerInformacionContabilidadEstadoCuentaS', 'ESTADO_CUENTA_S', [
        informe_cobrar_filtro('documentoEncabezado.empresa.id', '', null, 0, 6, [INFORME_COBRAR_EMPRESA_WO], ''),
        informe_cobrar_filtro('documentoEncabezado.fecha', $corte, null, 6, 3, [], ''),
        informe_cobrar_filtro('documentoCompromisoTipo.id', INFORME_COBRAR_TIPO_CUENTA_POR_COBRAR, null, 0, 4, [], ''),
        informe_cobrar_filtro('registrosSinCentroCosto', 'true', null, 0, 1, [], ''),
    ], 'id');
    if ($cartera['status'] !== 'OK') return ['error' => $cartera['mensaje']];

    // El tipo de documento es obligatorio y la respuesta no trae su id: se piden todos y abajo se
    // dejan solo REM y DREM por su código.
    $vista = 'VentasPorDocumentoView';
    $ventas = informe_cobrar_consultar_reporte('obtenerVentasPorDocumentoView', 'REPORTE_VENTAS_DOCUMENTO', [
        informe_cobrar_filtro('empresaId', '', null, 0, 6, [INFORME_COBRAR_EMPRESA_WO], $vista),
        informe_cobrar_filtro('fecha', $ventasDesde, $ventasHasta, 8, 3, null, $vista),
        informe_cobrar_filtro('documentoTipoId', '', null, 0, 6, range(1, 80), $vista),
    ], 'documentoEncabezado.prefijo');
    if ($ventas['status'] !== 'OK') return ['error' => $ventas['mensaje']];

    $clientes = [];
    $agregar = function ($id, $nombre, array $doc) use (&$clientes) {
        $id = trim((string)$id);
        $nombre = trim((string)$nombre);
        $clave = $id !== '' ? $id : $nombre;
        if (!isset($clientes[$clave])) {
            $clientes[$clave] = ['id' => $id, 'nombre' => $nombre, 'despachos' => [], 'abonos' => [],
                'subtotal_despachos' => 0.0, 'subtotal_abonos' => 0.0, 'neto' => 0.0];
        }
        $c = &$clientes[$clave];
        if (informe_cobrar_es_abono($doc['codigo'], $doc['valor'])) {
            $c['abonos'][] = $doc;
            $c['subtotal_abonos'] += $doc['valor'];
        } else {
            $c['despachos'][] = $doc;
            $c['subtotal_despachos'] += $doc['valor'];
        }
        $c['neto'] += $doc['valor'];
    };

    $controlCartera = 0.0;
    foreach ($cartera['filas'] as $r) {
        if (!isset($r['documentoId'])) continue; // grupos y totales del reporte
        $codigo = (string)($r['codigoDocumento'] ?? '');
        if (in_array($codigo, INFORME_COBRAR_CODIGOS_EXCLUIDOS, true)) continue;
        $valor = (float)($r['saldoFinal'] ?? 0);
        $controlCartera += $valor;
        $agregar($r['numeroDocumentoTercero'] ?? '', $r['nombreTercero'] ?? '', [
            'clasificacion' => informe_cobrar_clasificacion($codigo), 'codigo' => $codigo,
            'documento' => preg_replace('/\s+/', ' ', trim((string)($r['documento'] ?? ''))),
            'fecha' => informe_cobrar_fecha_sql($r['fechaDocumento'] ?? ''),
            'vencimiento' => informe_cobrar_fecha_sql($r['fechaVencimiento'] ?? ''),
            'cuenta' => (string)($r['codigoCuenta'] ?? ''), 'concepto' => (string)($r['conceptoDocumento'] ?? ''),
            'valor' => $valor, 'origen' => 'Cartera',
        ]);
    }

    // Sin los conceptos el informe sigue sirviendo: se avisa en la columna en vez de dejarla vacía.
    $conceptos = informe_cobrar_conceptos_remisiones($ventasDesde, $ventasHasta);
    $controlRemisiones = 0.0;
    foreach ($ventas['filas'] as $r) {
        $codigo = (string)($r['documentoTipo'] ?? '');
        if (!in_array($codigo, ['REM', 'DREM'], true)) continue;
        $valor = (float)($r['total'] ?? 0);
        $controlRemisiones += $valor;
        $agregar($r['idCliente'] ?? '', $r['cliente'] ?? '', [
            'clasificacion' => informe_cobrar_clasificacion($codigo), 'codigo' => $codigo,
            'documento' => trim((string)($r['documento'] ?? '')),
            'fecha' => informe_cobrar_fecha_sql($r['fechaCalculada'] ?? ''),
            'vencimiento' => null, 'cuenta' => '',
            'concepto' => $conceptos === null ? 'No se pudo consultar el concepto en World Office'
                : ($conceptos[informe_cobrar_clave_documento($r['documento'] ?? '')] ?? ''),
            'valor' => $valor, 'origen' => 'Remisiones',
        ]);
    }

    $ordenarDocs = fn($a, $b) => [$a['fecha'], $a['documento']] <=> [$b['fecha'], $b['documento']];
    foreach ($clientes as &$c) {
        usort($c['despachos'], $ordenarDocs);
        usort($c['abonos'], $ordenarDocs);
    }
    unset($c);
    uasort($clientes, function ($a, $b) {
        $claveA = informe_cobrar_clave_orden($a['nombre']);
        $claveB = informe_cobrar_clave_orden($b['nombre']);
        return strcmp($claveA['persona'], $claveB['persona'])
            ?: ($claveA['temporada'] <=> $claveB['temporada'])
            ?: strcmp($a['nombre'], $b['nombre']);
    });

    return ['clientes' => array_values($clientes), 'control_cartera' => $controlCartera, 'control_remisiones' => $controlRemisiones];
}
