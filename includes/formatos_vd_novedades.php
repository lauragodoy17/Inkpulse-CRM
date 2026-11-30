<?php
/**
 * /includes/formatos_vd_novedades.php
 * Novedades del formato de venta directa (2026-11-30, la usuaria). Lo incluye includes/formatos_vd_datos.php.
 *
 * 1) Pedido de faltantes: si en la venta faltaron libros (en la tabla por grado, Remisionado < Solicitado), desde el
 *    formato se crea un pedido NUEVO (tabla pedidos, estado Pendiente, sigue el flujo normal de aprobación) con lo que
 *    faltó, y queda anclado al formato en formatos_vd_pedidos. El pedido nuevo NO entra en formatos_vd.ids_pedidos: no
 *    cambia lo solicitado, remisionado ni vendido del formato. El encabezado se copia del pedido del formato (colegio,
 *    período, usuario, cliente, tipo, factura/remisión, dirección); las líneas copian la del pedido original del libro
 *    (área, presupuesto, plataforma, descuento) pero sin paquete: van como libros sueltos. Lo ya pedido en otros pedidos
 *    de faltantes del formato (no anulados) se descuenta de lo que falta.
 * 2) Adjuntos: archivos Excel (p. ej. el formato descargado y modificado) guardados en adjuntos/formatos_vd/excel/ y
 *    listados en formatos_vd_adjuntos; se descargan con su nombre original por php/formato_vd_adjunto.php (que valida el
 *    acceso al formato). Quitar uno lo oculta (estado 0) sin borrar el archivo.
 */

const FVDN_ADJ_MAX_BYTES = 15728640; // 15 MB
const FVDN_ADJ_EXT = ['xlsx', 'xlsm', 'xls', 'csv'];
const FVDN_PEDIDO_ANULADO = 3;

/** Tablas de los pedidos de faltantes y de los adjuntos. Antes de cualquier transacción (fvd_asegurar_tablas). */
function fvdn_asegurar_tablas(PDO $bdd) {
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $bdd->exec("CREATE TABLE IF NOT EXISTS formatos_vd_pedidos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_formato INT NOT NULL,
        id_pedido INT NOT NULL,
        id_usuario INT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uniq_formatos_vd_pedidos (id_pedido),
        KEY idx_formatos_vd_pedidos_formato (id_formato)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
    $bdd->exec("CREATE TABLE IF NOT EXISTS formatos_vd_adjuntos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_formato INT NOT NULL,
        archivo VARCHAR(120) NOT NULL,
        nombre VARCHAR(255) NOT NULL,
        tamano INT NOT NULL DEFAULT 0,
        descripcion VARCHAR(255) NULL,
        id_usuario INT NULL,
        created_at DATETIME NOT NULL,
        estado TINYINT NOT NULL DEFAULT 1,
        quitado_por INT NULL,
        quitado_at DATETIME NULL,
        KEY idx_formatos_vd_adjuntos_formato (id_formato)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
}

/* ───────────────────────────── Pedido de faltantes ───────────────────────────── */

/** Pedidos de faltantes anclados al formato: [['id','fecha','estado','estado_texto','unidades','usuario']]. */
function fvdn_pedidos(PDO $bdd, $idFormato) {
    fvdn_asegurar_tablas($bdd);
    $st = $bdd->prepare("SELECT x.id, fp.created_at AS fecha, x.estado, e.estado AS estado_texto, CONCAT(TRIM(u.nombres), ' ', TRIM(u.apellidos)) AS usuario,
                                (SELECT COALESCE(SUM(lp.cantidad), 0) FROM libros_pedidos lp WHERE lp.cod_pedido = x.codigo) AS unidades
                         FROM formatos_vd_pedidos fp JOIN pedidos x ON x.id = fp.id_pedido
                         LEFT JOIN estados_pedidos e ON e.id = x.estado LEFT JOIN usuarios u ON u.id = fp.id_usuario
                         WHERE fp.id_formato = ? ORDER BY fp.id");
    $st->execute([(int)$idFormato]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'estado' => (int)$r['estado'], 'unidades' => (int)$r['unidades']] + $r, $st->fetchAll(PDO::FETCH_ASSOC));
}

/** Unidades por libro ya pedidas en los pedidos de faltantes no anulados del formato: [id_libro => n]. */
function fvdn_ya_pedido(PDO $bdd, $idFormato) {
    fvdn_asegurar_tablas($bdd);
    $st = $bdd->prepare("SELECT lp.id_libro, SUM(lp.cantidad) FROM formatos_vd_pedidos fp JOIN pedidos x ON x.id = fp.id_pedido
                         JOIN libros_pedidos lp ON lp.cod_pedido = x.codigo
                         WHERE fp.id_formato = ? AND x.estado <> " . FVDN_PEDIDO_ANULADO . " GROUP BY lp.id_libro");
    $st->execute([(int)$idFormato]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
}

/**
 * Libros que faltaron en la venta (tabla por grado: Remisionado < Solicitado): [id fila => ['id','id_libro','libro','grado',
 * 'curso','solicitado','remisionado','faltante','pedido','pendiente']]. 'pedido' = lo ya pedido en pedidos de faltantes del
 * formato (se reparte entre las filas del mismo libro en orden); 'pendiente' = faltante − pedido.
 */
function fvdn_faltantes(PDO $bdd, array $f) {
    $filas = fvdl_filas($bdd, $f['id']);
    $ya = fvdn_ya_pedido($bdd, $f['id']);
    $res = [];
    foreach ($filas as $id => $r) {
        $falta = (int)$r['solicitado'] - (int)$r['remisionado'];
        if ($falta <= 0) continue;
        $l = (int)$r['id_libro'];
        $usa = min($falta, $ya[$l] ?? 0);
        $ya[$l] = ($ya[$l] ?? 0) - $usa;
        $res[$id] = ['id' => (int)$id, 'id_libro' => $l, 'libro' => $r['libro'], 'grado' => (string)$r['grado'], 'curso' => (int)$r['curso'],
                     'solicitado' => (int)$r['solicitado'], 'remisionado' => (int)$r['remisionado'], 'faltante' => $falta, 'pedido' => $usa, 'pendiente' => $falta - $usa];
    }
    return $res;
}

/**
 * Línea del pedido original del formato para un libro (para copiar área, presupuesto, plataforma y descuento). Busca por
 * el id del libro y, si no, por el mismo producto del catálogo (libro repetido, dvv_claves_catalogo). Con varias líneas
 * (libro pedido en varios cursos) prefiere la del grado $curso.
 */
function fvdn_linea_original(PDO $bdd, array $f, $idLibro, $curso, array $codigos) {
    if (!$codigos) return null;
    static $cache = [];
    $k = implode(',', $codigos);
    if (!isset($cache[$k])) {
        require_once __DIR__ . '/devoluciones_ventas_datos.php'; // dvv_claves_catalogo
        $in = implode(',', array_fill(0, count($codigos), '?'));
        $st = $bdd->prepare("SELECT lp.id_libro, lp.cod_area, lp.id_presup, lp.plataforma, lp.descuento_aprob,
                                    IF(a.id_grado = 17 AND a.id_grado_otro > 0, a.id_grado_otro, a.id_grado) AS id_grado
                             FROM libros_pedidos lp LEFT JOIN areas_objetivas a ON a.codigo = lp.cod_area AND a.id_colegio = ?
                             WHERE lp.cod_pedido IN ($in) ORDER BY lp.id");
        $st->execute(array_merge([(int)$f['id_colegio']], $codigos));
        $lineas = $st->fetchAll(PDO::FETCH_ASSOC);
        $cache[$k] = ['lineas' => $lineas, 'cat' => dvv_claves_catalogo($bdd, array_map(fn($x) => (int)$x['id_libro'], $lineas))];
    }
    $c = $cache[$k];
    $cat = $c['cat'] + dvv_claves_catalogo($bdd, [(int)$idLibro]);
    $clave = $cat[(int)$idLibro] ?? null;
    $cand = array_values(array_filter($c['lineas'], fn($x) => (int)$x['id_libro'] === (int)$idLibro));
    if (!$cand && $clave !== null) $cand = array_values(array_filter($c['lineas'], fn($x) => ($cat[(int)$x['id_libro']] ?? null) === $clave));
    if (!$cand) return null;
    foreach ($cand as $x) if ($curso && (int)$x['id_grado'] === (int)$curso) return $x;
    return $cand[0];
}

/**
 * Crea el pedido de faltantes con $post['faltante'][id fila] = unidades (0 = no se pide; puede ser más de lo que faltó,
 * 2026-11-30) y lo ancla al formato. Devuelve ['ok','error','id' (formato),'id_pedido'].
 */
function fvdn_crear_pedido(PDO $bdd, array $f, array $post) {
    fvdn_asegurar_tablas($bdd);
    if (!$f['activo']) return ['ok' => false, 'error' => 'El formato está anulado.'];
    $pedir = [];
    foreach ((array)($post['faltante'] ?? []) as $idFila => $v) {
        $txt = trim((string)$v);
        if ($txt === '' || $txt === '0') continue;
        if (!preg_match('/^\d+$/', $txt)) return ['ok' => false, 'error' => 'Las unidades a pedir deben ser números enteros, sin decimales ni negativos.'];
        $pedir[(int)$idFila] = (int)$txt;
    }
    if (!$pedir) return ['ok' => false, 'error' => 'Escribe cuántas unidades pedir de al menos un libro.'];
    $claves = array_values(array_filter(array_map('trim', explode(',', (string)$f['ids_pedidos']))));
    $ids = array_map(fn($c) => (int)substr($c, 1), $claves);
    if (!$ids) return ['ok' => false, 'error' => 'El formato no tiene pedidos de los que copiar el encabezado.'];
    $in = implode(',', array_map('intval', $ids));
    $origenes = $bdd->query("SELECT * FROM pedidos WHERE id IN ($in) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    if (!$origenes) return ['ok' => false, 'error' => 'No se encontraron los pedidos del formato.'];
    $origen = $origenes[0];
    $codigos = array_map(fn($p) => (string)$p['codigo'], $origenes);

    $bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $bdd->beginTransaction();
    try {
        // Bloqueo del formato: dos envíos a la vez no piden dos veces lo mismo (el segundo ve lo ya pedido).
        $bdd->prepare("SELECT id FROM formatos_vd WHERE id = ? FOR UPDATE")->execute([(int)$f['id']]);
        $falt = fvdn_faltantes($bdd, $f);
        $lineas = [];
        foreach ($pedir as $idFila => $n) {
            $x = $falt[$idFila] ?? null;
            if (!$x) throw new RuntimeException('Uno de los libros ya no aparece como faltante. Recarga el formato.');
            // Sin tope (2026-11-30, la usuaria): se puede pedir más de lo que faltó.
            $lo = fvdn_linea_original($bdd, $f, $x['id_libro'], $x['curso'], $codigos);
            if (!$lo) throw new RuntimeException('"' . $x['libro'] . '" no está en los pedidos del formato: no se puede copiar su línea.');
            $k = (int)$lo['id_libro'] . '|' . $lo['cod_area'];
            if (isset($lineas[$k])) $lineas[$k]['cantidad'] += $n;
            else $lineas[$k] = ['id_libro' => (int)$lo['id_libro'], 'cod_area' => (string)$lo['cod_area'], 'id_presup' => $lo['id_presup'], 'plataforma' => $lo['plataforma'],
                                'descuento_aprob' => (string)$lo['descuento_aprob'], 'cantidad' => $n];
        }
        do {
            $codigo = (string)random_int(1000000000, 9999999999);
            $st = $bdd->prepare("SELECT COUNT(*) FROM pedidos WHERE codigo = ?");
            $st->execute([$codigo]);
        } while ($st->fetchColumn() > 0);
        $obs = trim('Faltantes de la venta: ' . fvd_numero($f['consecutivo']) . ' (pedido' . (count($ids) > 1 ? 's' : '') . ' #' . implode(', #', $ids) . ').'
               . (trim((string)($post['observaciones'] ?? '')) !== '' ? ' ' . trim((string)$post['observaciones']) : ''));
        $bdd->prepare("INSERT INTO pedidos (codigo, id_periodo, id_colegio, id_usuario, fecha_r, dir_ent, observaciones, cliente, fac_rem, tipo, estado,
                                            para_andrea, vd_responsable, vd_tel_responsable, created_at)
                       VALUES (?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW())")
            ->execute([$codigo, $origen['id_periodo'], $origen['id_colegio'], (int)$_SESSION['id'], $origen['dir_ent'], mb_substr($obs, 0, 2000),
                       $origen['cliente'], $origen['fac_rem'], $origen['tipo'], (int)$origen['para_andrea'], $origen['vd_responsable'], $origen['vd_tel_responsable']]);
        $idPedido = (int)$bdd->lastInsertId();
        $ins = $bdd->prepare("INSERT INTO libros_pedidos (cod_pedido, id_libro, cod_area, id_presup, cantidad, cantidad_aprob, descuento_aprob, plataforma, id_paquete)
                              VALUES (?, ?, ?, ?, ?, '', ?, ?, NULL)");
        foreach ($lineas as $l) $ins->execute([$codigo, $l['id_libro'], $l['cod_area'], $l['id_presup'], $l['cantidad'], $l['descuento_aprob'], $l['plataforma']]);
        $bdd->prepare("INSERT INTO formatos_vd_pedidos (id_formato, id_pedido, id_usuario, created_at) VALUES (?, ?, ?, NOW())")
            ->execute([(int)$f['id'], $idPedido, (int)$_SESSION['id'] ?: null]);
        $bdd->commit();
        return ['ok' => true, 'error' => null, 'id' => (int)$f['id'], 'id_pedido' => $idPedido];
    } catch (RuntimeException $e) {
        if ($bdd->inTransaction()) $bdd->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Exception $e) {
        if ($bdd->inTransaction()) $bdd->rollBack();
        error_log('Formato venta directa ' . (int)$f['id'] . ': no se creó el pedido de faltantes: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo crear el pedido. Intenta de nuevo.'];
    }
}

/* ───────────────────────────── Adjuntos ───────────────────────────── */

/** Carpeta de los adjuntos (se crea si no existe). */
function fvdn_dir_adjuntos() {
    $dir = dirname(__DIR__) . '/adjuntos/formatos_vd/excel/';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    // Solo se descargan por php/formato_vd_adjunto.php (valida el acceso al formato), nunca directo.
    if (is_dir($dir) && !is_file($dir . '.htaccess')) @file_put_contents($dir . '.htaccess', 'Require all denied' . PHP_EOL);
    return $dir;
}

/** Adjuntos vigentes del formato: [['id','nombre','tamano','descripcion','created_at','usuario']]. */
function fvdn_adjuntos(PDO $bdd, $idFormato) {
    fvdn_asegurar_tablas($bdd);
    $st = $bdd->prepare("SELECT a.id, a.nombre, a.tamano, a.descripcion, a.created_at, CONCAT(TRIM(u.nombres), ' ', TRIM(u.apellidos)) AS usuario
                         FROM formatos_vd_adjuntos a LEFT JOIN usuarios u ON u.id = a.id_usuario
                         WHERE a.id_formato = ? AND a.estado = 1 ORDER BY a.id DESC");
    $st->execute([(int)$idFormato]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Un adjunto vigente del formato, o null. */
function fvdn_adjunto(PDO $bdd, $idFormato, $idAdjunto) {
    fvdn_asegurar_tablas($bdd);
    $st = $bdd->prepare("SELECT * FROM formatos_vd_adjuntos WHERE id = ? AND id_formato = ? AND estado = 1");
    $st->execute([(int)$idAdjunto, (int)$idFormato]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Guarda el Excel subido ($files['adjunto']) con su descripción. Devuelve ['ok','error','id' (formato)]. */
function fvdn_subir_adjunto(PDO $bdd, array $f, array $post, array $files) {
    fvdn_asegurar_tablas($bdd);
    $a = $files['adjunto'] ?? null;
    $err = $a['error'] ?? UPLOAD_ERR_NO_FILE;
    if (is_array($err)) return ['ok' => false, 'error' => 'Sube un archivo a la vez.'];
    if ($err === UPLOAD_ERR_NO_FILE) return ['ok' => false, 'error' => 'Elige el archivo Excel que quieres adjuntar.'];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int)$a['size'] > FVDN_ADJ_MAX_BYTES) return ['ok' => false, 'error' => 'El archivo supera 15 MB.'];
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($a['tmp_name'])) return ['ok' => false, 'error' => 'No se pudo subir el archivo. Intenta de nuevo.'];
    $nombre = trim(basename(str_replace('\\', '/', (string)$a['name'])));
    $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
    if (!in_array($ext, FVDN_ADJ_EXT, true)) return ['ok' => false, 'error' => 'Solo se pueden adjuntar archivos de Excel (.xlsx, .xlsm, .xls) o .csv.'];
    // El contenido debe corresponder: .xlsx/.xlsm son un ZIP, .xls un documento OLE de Office, .csv texto.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($a['tmp_name']);
    $okMime = [
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'xlsm' => ['application/vnd.ms-excel.sheet.macroenabled.12', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/cdfv2', 'application/octet-stream'],
        'csv' => ['text/plain', 'text/csv', 'application/csv', 'text/x-csv'],
    ][$ext];
    if (!in_array(strtolower((string)$mime), $okMime, true)) return ['ok' => false, 'error' => 'El archivo no parece un Excel válido (' . $mime . ').'];
    $archivo = 'f' . (int)$f['id'] . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!@move_uploaded_file($a['tmp_name'], fvdn_dir_adjuntos() . $archivo)) return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.'];
    $desc = trim((string)($post['descripcion_adjunto'] ?? ''));
    $bdd->prepare("INSERT INTO formatos_vd_adjuntos (id_formato, archivo, nombre, tamano, descripcion, id_usuario, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
        ->execute([(int)$f['id'], $archivo, mb_substr($nombre, 0, 255), (int)$a['size'], $desc !== '' ? mb_substr($desc, 0, 255) : null, (int)$_SESSION['id'] ?: null]);
    return ['ok' => true, 'error' => null, 'id' => (int)$f['id']];
}

/** Quita (oculta) un adjunto del formato. Devuelve ['ok','error','id' (formato)]. */
function fvdn_quitar_adjunto(PDO $bdd, array $f, $idAdjunto) {
    if (!fvdn_adjunto($bdd, $f['id'], $idAdjunto)) return ['ok' => false, 'error' => 'El archivo no existe o ya se quitó.'];
    $bdd->prepare("UPDATE formatos_vd_adjuntos SET estado = 0, quitado_por = ?, quitado_at = NOW() WHERE id = ? AND id_formato = ?")
        ->execute([(int)$_SESSION['id'] ?: null, (int)$idAdjunto, (int)$f['id']]);
    return ['ok' => true, 'error' => null, 'id' => (int)$f['id']];
}
