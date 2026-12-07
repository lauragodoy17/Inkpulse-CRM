<?php
/**
 * El periodo tiene que ser del calendario del colegio (2026-12-07): un colegio de calendario B solo puede
 * tener presupuesto y adopción en los periodos B (2026B, 2027B...) y uno de calendario A en los A (2026,
 * 2027...). La lista de colegios ya ofrece solo esos periodos, pero el periodo también llega por la URL u
 * otros enlaces y así se montó, por ejemplo, una adopción 2027 a un colegio de calendario B.
 */

/** true si el periodo es del calendario del colegio (o si falta alguno de los dos datos: no se bloquea a ciegas). */
function periodo_corresponde_colegio(PDO $bdd, $id_colegio, $id_periodo) {
	$req = $bdd->prepare("SELECT c.id_calendario AS cal_colegio, p.id_calendario AS cal_periodo
	                        FROM colegios c JOIN periodos p ON p.id = ?
	                       WHERE c.id = ?");
	$req->execute([(int)$id_periodo, (int)$id_colegio]);
	$r = $req->fetch(PDO::FETCH_ASSOC);
	if (!$r || (int)$r['cal_colegio'] <= 0 || (int)$r['cal_periodo'] <= 0) return true;
	return (int)$r['cal_colegio'] === (int)$r['cal_periodo'];
}

/** Para los guardados: si el periodo no es del calendario del colegio, no guarda nada y muestra el motivo. */
function exigir_periodo_del_colegio(PDO $bdd, $id_colegio, $id_periodo) {
	if (periodo_corresponde_colegio($bdd, $id_colegio, $id_periodo)) return;
	$req = $bdd->prepare("SELECT c.colegio, cal.calendario, p.periodo
	                        FROM colegios c LEFT JOIN calendarios cal ON cal.id = c.id_calendario, periodos p
	                       WHERE c.id = ? AND p.id = ?");
	$req->execute([(int)$id_colegio, (int)$id_periodo]);
	$d = $req->fetch(PDO::FETCH_ASSOC) ?: [];
	header('Content-Type: text/html; charset=utf-8');
	echo '<div style="font-family:sans-serif;max-width:640px;margin:60px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;border-radius:10px;color:#7f1d1d;">'
	   . '<h3 style="margin-top:0;">No se guardaron los cambios</h3>'
	   . '<p>El colegio <b>' . htmlspecialchars($d['colegio'] ?? '') . '</b> es de calendario <b>' . htmlspecialchars($d['calendario'] ?? '') . '</b>'
	   . ' y el periodo <b>' . htmlspecialchars($d['periodo'] ?? '') . '</b> no es de ese calendario.</p>'
	   . '<p>Entra al colegio con un periodo de su calendario.</p>'
	   . '<p><a href="javascript:history.back()">&larr; Volver</a></p></div>';
	exit;
}
