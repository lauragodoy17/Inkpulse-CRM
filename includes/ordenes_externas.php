<?php
/**
 * Anulación de órdenes externas (ordenes_externas.estado): 0 = pendiente, 2 = en proceso de entrega,
 * 3 = anulada, 4 = cumplida. El motivo, quién y cuándo quedan en historial_estados (módulo 'ordenes_externas').
 */
require_once(__DIR__ . '/historial_estados.php');

const OE_MODULO_HISTORIAL = 'ordenes_externas';
// Solo se anula lo que sigue abierto: una orden cumplida ya se recibió.
const OE_ESTADOS_ANULABLES = [0, 2];

/** Una orden anulada no admite cambios, entregas ni marcarse cumplida: vuelve a su ficha con el aviso. */
function oe_bloquear_si_anulada(PDO $bdd, $oe) {
    $stmt = $bdd->prepare("SELECT estado FROM ordenes_externas WHERE id = ?");
    $stmt->execute([(int)$oe]);
    if ((int)$stmt->fetchColumn() !== ESTADO_ANULADO) return;
    header("Location: ../oe_solicitada.php?oe=" . (int)$oe . "&ink_status=error&ink_msg=" . urlencode('La orden está anulada; no se hizo ningún cambio.'));
    exit;
}
