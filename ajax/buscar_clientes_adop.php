<?php
/**
 * Clientes que se pueden elegir en la pestaña Adopciones de un colegio (2026-12-21): solo los suyos y los de su zona,
 * ver clientes_para_adopcion(). El administrador puede elegir cualquiera: al escribir ve además los demás clientes del CRM
 * y los de World Office en vivo. Los que aún no están en el CRM van con id "wo:{id}" y php/guardar_definicion.php los
 * registra en `clientes` al guardar la adopción.
 */
require_once("../php/aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/pedido_cliente.php");

header('Content-Type: application/json; charset=utf-8');

$q       = trim($_GET['q'] ?? '');
$colegio = intval($_GET['colegio'] ?? 0);
$periodo = intval($_GET['periodo'] ?? 0);

$aItem = fn($c) => ['id' => $c['id'], 'text' => $c['cliente']];
$buscadas = pedido_cliente_palabras($q);
$resultados = [];
foreach (clientes_para_adopcion($bdd, $colegio, $periodo) as $c) {
    $texto = implode(' ', pedido_cliente_palabras($c['cliente']));
    foreach ($buscadas as $b) if (strpos($texto, $b) === false) continue 2;
    $resultados[] = $aItem($c);
}

if ((int)$_SESSION['tipo'] === 1 && mb_strlen($q) >= 2) {
    session_write_close(); // World Office puede tardar: no bloquear la sesión
    $sugeridos = $resultados;
    $resultados = $sugeridos ? [['text' => 'Del colegio y su zona', 'children' => $sugeridos]] : [];
    $yaEsta = array_flip(array_column($sugeridos, 'id'));

    $st = $bdd->prepare("SELECT id, cliente FROM clientes WHERE cliente LIKE ? OR documento LIKE ? ORDER BY cliente LIMIT 50");
    $st->execute(['%' . $q . '%', '%' . $q . '%']);
    $otros = array_values(array_filter(array_map($aItem, $st->fetchAll()), fn($o) => !isset($yaEsta[$o['id']])));
    if ($otros) $resultados[] = ['text' => 'Otros clientes', 'children' => $otros];

    require_once("../includes/backorders_sa_datos.php"); // bsa_buscar_terceros_wo()
    $terceros = bsa_buscar_terceros_wo($q, 50);
    if ($terceros === null) {
        $resultados[] = ['text' => 'No se pudo consultar World Office. Intenta de nuevo.', 'children' => []];
    } elseif ($terceros) {
        // Los que ya están en el CRM salen arriba.
        $ids = array_column($terceros, 'id_wo');
        $st = $bdd->prepare("SELECT id_wo FROM clientes WHERE id_wo IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
        $st->execute($ids);
        $enCrm = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
        $deWo = [];
        foreach ($terceros as $t) {
            if ($t['id_wo'] <= 0 || isset($enCrm[$t['id_wo']])) continue;
            $deWo[] = ['id' => 'wo:' . $t['id_wo'], 'text' => $t['nombre'] . ($t['identificacion'] !== '' ? ' — ' . $t['identificacion'] : '')];
        }
        if ($deWo) $resultados[] = ['text' => 'World Office (aún no están en el CRM)', 'children' => $deWo];
    }
}

echo json_encode($resultados, JSON_UNESCAPED_UNICODE);
