<?php
	
	include("../conexion/bdd.php");

	foreach ($_POST["lib_p"] as $lib_p) {
		
		list($cant,$lib) =explode("/", $lib_p);

		$sql_e = "UPDATE libros_devol_v SET cant_recibida='".$cant."' WHERE id='".$lib."'";

		$query_e = $bdd->prepare( $sql_e );
		if ($query_e == false) {
			print_r($bdd->errorInfo());
			die ('Erreur prepare');
		}
		$sth_e = $query_e->execute();
		if ($sth_e == false) {
			print_r($query_e->errorInfo());
			die ('Erreur execute');
		}

	}

	$sql = "UPDATE devoluciones_v SET estado='2', novedades='".$_POST["novedades"]."' WHERE id='".$_POST["devolucion"]."'";
	$req = $bdd->prepare($sql);
	$req->execute();
	$volver = $_SERVER['HTTP_REFERER'] ?? '../ver_devol_ventas.php';
	header("Location: " . $volver);

?>