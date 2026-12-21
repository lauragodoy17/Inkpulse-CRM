<?php
/**
 * /php/anular_oe.php (POST oe, motivo)
 * Anula una orden externa pendiente o en proceso de entrega. No borra nada: los materiales y las
 * entregas ya registradas se conservan.
 */
require_once("../php/aut.php");
require_once("../conexion/bdd.php");
require_once("../includes/ordenes_externas.php");

if (!in_array($_SESSION["tipo"] ?? null, [1, 2])) {
    header("Location: ../index.php");
    exit;
}

$oe     = intval($_POST['oe'] ?? 0);
$motivo = leer_motivo_anulacion($_POST['motivo'] ?? '');

$volver = function ($ok, $msg) use ($oe) {
    header("Location: ../oe_solicitada.php?oe=" . $oe . "&ink_status=" . ($ok ? 'ok' : 'error') . "&ink_msg=" . urlencode($msg));
    exit;
};

if ($oe <= 0) { header("Location: ../ver_ordenes_externas.php"); exit; }
if ($motivo === '') $volver(false, 'Para anular la orden debes escribir el motivo. No se hizo ningún cambio.');

crear_tabla_historial_estados($bdd); // DDL: antes de la transacción
try {
    $bdd->beginTransaction();
    // La condición de estado evita anular dos veces o anular una que alguien acaba de cumplir.
    $stmt = $bdd->prepare("UPDATE ordenes_externas SET estado = ? WHERE id = ? AND estado IN (" . implode(',', OE_ESTADOS_ANULABLES) . ")");
    $stmt->execute([ESTADO_ANULADO, $oe]);
    $anulada = $stmt->rowCount() === 1;
    if ($anulada) registrar_historial_estado($bdd, OE_MODULO_HISTORIAL, $oe, ESTADO_ANULADO, intval($_SESSION['id'] ?? 0), $motivo);
    $bdd->commit();
} catch (Exception $e) {
    if ($bdd->inTransaction()) $bdd->rollBack();
    $volver(false, 'No se pudo anular la orden. No se hizo ningún cambio.');
}
if (!$anulada) $volver(false, 'La orden ya está cumplida o anulada; no se puede anular.');
$volver(true, 'Orden externa anulada correctamente.');
