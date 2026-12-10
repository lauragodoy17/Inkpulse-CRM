<?php
require_once('conexion/bdd.php');

// Detección de página activa para el menú
$current_page = basename($_SERVER['PHP_SELF']);

$zonificacion_active = in_array($current_page, ['ver_colegios.php','agregar_colegio.php','colegio.php','colegio2.php']);
$agenda_active       = $current_page === 'agenda.php';
$muestreo_active     = in_array($current_page, ['solicitar_muestreo.php','legalizaciones_muestras.php','lista_muestreo.php','ver_muestreo.php','muestras_entregadas.php']);
$pedidos_active      = in_array($current_page, ['ver_pedidos.php','lista_pedidos.php','agrupar_pedidos.php','pedido_colegio.php']);
$devoluciones_active = in_array($current_page, ['devol_muestras_sa.php','devoluciones_muestras.php','devoluciones_ventas.php','saldos_colegio.php','ver_devol_muestras.php','ver_devol_ventas.php','ver_devol_proveedores.php','proveedores.php']);
$venta_directa_active = in_array($current_page, ['formatos_venta_directa.php','formato_venta_directa.php','ver_formato_venta_directa.php','devoluciones_venta_directa.php','ver_saldo_devolucion.php','reporte_venta_directa.php','calendario_venta_directa.php','solicitudes_venta_directa.php','planillas_devolucion.php','reporte_vd_consolidado.php','reporte_vd_ventas.php']);
// devoluciones_ventas.php?vd=1 = Devolución de venta directa (2026-11-10): se resalta el menú Venta directa, no Devoluciones.
if ($current_page === 'devoluciones_ventas.php' && (string)($_REQUEST['vd'] ?? '') === '1') { $venta_directa_active = true; $devoluciones_active = false; }
$pedidos_sa_active   = in_array($current_page, ['solicitar_pedido_sa.php','ver_pedidos_sa.php','lista_pedidos_sa.php','pedido_colegio_sa.php']);
$presupuesto_active  = $current_page === 'colegios_presup.php';
$atenciones_active   = $current_page === 'lista_atenciones.php';
$ops_active          = in_array($current_page, ['solicitar_op.php','lista_op.php','clientes_op.php']);
$empaque_active      = in_array($current_page, ['lista_empaque.php','listas_empaque.php','lista_empaque_ver.php']);
$opds_active         = in_array($current_page, ['solicitar_orden_pd.php','ver_opds.php','reporte_opd.php']);
$oe_active           = in_array($current_page, ['solicitar_orden_externa.php','ver_ordenes_externas.php','oe_solicitada.php']);
$reportes_active     = in_array($current_page, ['reporte_zonificacion.php','reporte_cubrimiento.php','reporte_visitas.php','reporte_atenciones.php','calendar_ti.php','reporte_valoriza.php','reporte_valoriza_global.php','reporte_trabajadores.php','reporte_cant_adop.php','reporte_adopciones.php','reporte_muestreo_f.php','reporte_pedidos.php','reporte_stock.php','reporte_existencias_wo.php','reporte_devoluciones.php','reporte_colocacion.php','reporte_colocacion_usuario.php','reporte_seguimiento_gerencia.php','reporte_paquetes.php','reporte_backorders.php','reporte_editorial.php','reporte_planillas_procesamiento.php','reporte_ventas_cobrar.php','reporte_remisiones_producto.php']);
$libros_active       = $current_page === 'libros.php';
$libros_bodega_active = $current_page === 'libros_bodega.php';
$usuarios_active     = $current_page === 'usuarios.php';
$zonas_active        = $current_page === 'zonas.php';
$ubicaciones_active  = in_array($current_page, ['ubicaciones.php','ubicacion_detalle.php']);
$periodos_active     = $current_page === 'periodos.php';

// Recordatorio de ventas directas cercanas (includes/alertas_vd.php, 2026-11-10): como máximo cada 30 minutos, al
// terminar de servir la página, para no demorar a quien navega. Nunca rompe la página.
register_shutdown_function(function () use ($bdd) {
    try {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        require_once(__DIR__ . '/../includes/alertas_vd.php');
        alertas_vd_recordatorios($bdd);
    } catch (Throwable $e) {
        error_log('Alertas venta directa (recordatorio): ' . $e->getMessage());
    }
});
?>
<!--<div class="pre-loader">
			<div class="pre-loader-box">
				<div class="loader-logo">
					<img src="vendors/images/deskapp-logo.svg" alt="" />
				</div>
				<div class="loader-progress" id="progress_div">
					<div class="bar" id="bar1"></div>
				</div>
				<div class="percent" id="percent1">0%</div>
				<div class="loading-text">Loading...</div>
			</div>
		</div>-->

		<div class="header d-print-none">
			<div class="header-left">
				<div class="menu-icon bi bi-list"></div>
				<div
					class="search-toggle-icon bi bi-search"
					data-toggle="header_search"
				></div>
				
			</div>
			<div class="header-right">
				
				<div class="user-notification">
					<div class="dropdown">
						<a
							class="dropdown-toggle no-arrow"
							href="#"
							role="button"
							data-toggle="dropdown"
						>
							<i class="icon-copy dw dw-notification"></i>
							<span class="badge notification-active"></span>
						</a>
						<div class="dropdown-menu dropdown-menu-right">
							<div class="notification-list mx-h-350 customscroll">
								<ul>
									<li>
										<a href="#">
											<h3>Eureka</h3>
											<p>
												Bienvenido(a) al nuevo CRM
											</p>
										</a>
									</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
				<div class="user-info-dropdown">
					<div class="dropdown">
						<a
							class="dropdown-toggle"
							href="#"
							role="button"
							data-toggle="dropdown"
						>
							<!--<span class="user-icon">
								<img src="vendors/images/photo1.jpg" alt="" />
							</span>-->
							<?php 
														
								$sql = "SELECT CONCAT(nombres, ' ',apellidos)  as nombre_completo FROM usuarios WHERE id='".$_SESSION['id']."'";

								$req = $bdd->prepare($sql);
								$req->execute();
								$usuario = $req->fetch();

								echo '<span class="user-name">'.$usuario["nombre_completo"].'</span>';
							?>
							
						</a>
						<div
							class="dropdown-menu dropdown-menu-right dropdown-menu-icon-list"
						>
							<!--<a class="dropdown-item" href="profile.html"
								><i class="dw dw-user1"></i> Profile</a
							>
							<a class="dropdown-item" href="profile.html"
								><i class="dw dw-settings2"></i> Setting</a
							>
							<a class="dropdown-item" href="faq.html"
								><i class="dw dw-help"></i> Help</a
							>-->
							<a class="dropdown-item" href="php/cerrar_sesion.php"
								><i class="dw dw-logout"></i> Salir</a
							>
						</div>
					</div>
				</div>
				<!--<div class="github-link">
					<a href="https://github.com/dropways/deskapp" target="_blank"
						><img src="vendors/images/github.svg" alt=""
					/></a>
				</div>-->
			</div>
		</div>

		<div class="right-sidebar d-print-none">
			<div class="sidebar-title">
				<h3 class="weight-600 font-16 text-blue">
					Layout Settings
					<span class="btn-block font-weight-400 font-12"
						>User Interface Settings</span
					>
				</h3>
				<div class="close-sidebar" data-toggle="right-sidebar-close">
					<i class="icon-copy ion-close-round"></i>
				</div>
			</div>
			<div class="right-sidebar-body customscroll">
				<div class="right-sidebar-body-content">
					<h4 class="weight-600 font-18 pb-10">Header Background</h4>
					<div class="sidebar-btn-group pb-30 mb-10">
						<a
							href="javascript:void(0);"
							class="btn btn-outline-primary header-white active"
							>White</a
						>
						<a
							href="javascript:void(0);"
							class="btn btn-outline-primary header-dark"
							>Dark</a
						>
					</div>

					<h4 class="weight-600 font-18 pb-10">Sidebar Background</h4>
					<div class="sidebar-btn-group pb-30 mb-10">
						<a
							href="javascript:void(0);"
							class="btn btn-outline-primary sidebar-light"
							>White</a
						>
						<a
							href="javascript:void(0);"
							class="btn btn-outline-primary sidebar-dark active"
							>Dark</a
						>
					</div>

					<h4 class="weight-600 font-18 pb-10">Menu Dropdown Icon</h4>
					<div class="sidebar-radio-group pb-10 mb-10">
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebaricon-1"
								name="menu-dropdown-icon"
								class="custom-control-input"
								value="icon-style-1"
								checked=""
							/>
							<label class="custom-control-label" for="sidebaricon-1"
								><i class="fa fa-angle-down"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebaricon-2"
								name="menu-dropdown-icon"
								class="custom-control-input"
								value="icon-style-2"
							/>
							<label class="custom-control-label" for="sidebaricon-2"
								><i class="ion-plus-round"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebaricon-3"
								name="menu-dropdown-icon"
								class="custom-control-input"
								value="icon-style-3"
							/>
							<label class="custom-control-label" for="sidebaricon-3"
								><i class="fa fa-angle-double-right"></i
							></label>
						</div>
					</div>

					<h4 class="weight-600 font-18 pb-10">Menu List Icon</h4>
					<div class="sidebar-radio-group pb-30 mb-10">
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebariconlist-1"
								name="menu-list-icon"
								class="custom-control-input"
								value="icon-list-style-1"
								checked=""
							/>
							<label class="custom-control-label" for="sidebariconlist-1"
								><i class="ion-minus-round"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebariconlist-2"
								name="menu-list-icon"
								class="custom-control-input"
								value="icon-list-style-2"
							/>
							<label class="custom-control-label" for="sidebariconlist-2"
								><i class="fa fa-circle-o" aria-hidden="true"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebariconlist-3"
								name="menu-list-icon"
								class="custom-control-input"
								value="icon-list-style-3"
							/>
							<label class="custom-control-label" for="sidebariconlist-3"
								><i class="dw dw-check"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebariconlist-4"
								name="menu-list-icon"
								class="custom-control-input"
								value="icon-list-style-4"
								checked=""
							/>
							<label class="custom-control-label" for="sidebariconlist-4"
								><i class="icon-copy dw dw-next-2"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebariconlist-5"
								name="menu-list-icon"
								class="custom-control-input"
								value="icon-list-style-5"
							/>
							<label class="custom-control-label" for="sidebariconlist-5"
								><i class="dw dw-fast-forward-1"></i
							></label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input
								type="radio"
								id="sidebariconlist-6"
								name="menu-list-icon"
								class="custom-control-input"
								value="icon-list-style-6"
							/>
							<label class="custom-control-label" for="sidebariconlist-6"
								><i class="dw dw-next"></i
							></label>
						</div>
					</div>

					<div class="reset-options pt-30 text-center">
						<button class="btn btn-danger" id="reset-settings">
							Reset Settings
						</button>
					</div>
				</div>
			</div>
		</div>

		<div class="left-side-bar sidebar-modern">
			<div class="brand-logo">
				<a href="index.php">
					<img src="vendors/images/logo_ink-pulse.png" alt="" class="dark-logo" />
					<img
						src="vendors/images/logo_ink-pulse.png"
						alt=""
						class="light-logo"
					/>
				</a>
				<div class="close-sidebar" data-toggle="left-sidebar-close">
					<i class="ion-close-round"></i>
				</div>
			</div>
			<div class="menu-block customscroll">

				<div class="sidebar-menu">
					<ul id="accordion-menu">
						<li><div class="sidebar-small-cap nav-sec">Navegación</div></li>
						<li>
							<a href="index.php" class="dropdown-toggle no-arrow <?= $current_page==='index.php' ? 'active' : '' ?>">
								<span class="micon bi bi-house"></span
								><span class="mtext">Inicio</span>
							</a>
						</li>
						<?php if ($_SESSION["tipo"] !=8) {?>
							<li class="dropdown <?= $zonificacion_active ? 'show' : '' ?>" id="zonificacion">
								<a href="javascript:;" class="dropdown-toggle <?= $zonificacion_active ? 'active' : '' ?>">
									<span class="micon bi bi-building"></span
									><span class="mtext">Zonificación</span>
								</a>
								<ul class="submenu" <?= $zonificacion_active ? 'style="display:block"' : '' ?>>
									<?php if ($_SESSION["tipo"] ==1) {?>
										<li>
											<a href="agregar_colegio.php" class="<?= $current_page==='agregar_colegio.php' ? 'active' : '' ?>">Crear colegio</a>
										</li>
									<?php } ?>
									<li>
										<a href="ver_colegios.php" class="<?= $current_page==='ver_colegios.php' ? 'active' : '' ?>" id="ver_zonificacion">Ver colegios</a>
									</li>
								</ul>
							</li>
							<li>
								<a href="agenda.php" class="dropdown-toggle no-arrow <?= $agenda_active ? 'active' : '' ?>" id="plan_trabajo">
									<span class="micon bi bi-calendar4-week"></span
									><span class="mtext">Plan de trabajo</span>
								</a>
							</li>
						<?php }?>
						
						<?php if ($_SESSION["tipo"] !=5  && $_SESSION["tipo"] !=4 && $_SESSION["tipo"] !=8) {?>
							<li><div class="sidebar-small-cap proc-sec">Procesos</div></li>
							<li class="dropdown <?= $muestreo_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $muestreo_active ? 'active' : '' ?>">
									<span class="micon bi bi-book"></span
									><span class="mtext">Muestreo</span>
								</a>
								<ul class="submenu" <?= $muestreo_active ? 'style="display:block"' : '' ?>>
									<?php if ($_SESSION["tipo"]!=3 && $_SESSION["tipo"]!=6 ) {?>
										<li>
											<a href="solicitar_muestreo.php?tp=1" id="">Solicitar muestreo</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=2" id="">Pendientes</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=3" id="">Aprobados</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=6" id="">Procesando</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=7" id="">En facturación</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=8" id="">En despacho</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=4" id="">Entregados</a>
										</li>
										<li>
											<a href="lista_muestreo.php?tp=5" id="">Anulados</a>
										</li>
										<li>
											<a href="legalizaciones_muestras.php" id="">Legalizar muestras</a>
										</li>
										<li>
											<a href="muestras_entregadas.php" id="">Muestras legalizadas</a>
										</li>
									<?php }else{ ?>
										<li>
											<a href="solicitar_muestreo.php?tp=1" id="">Solicitar muestreo</a>
										</li>
										<li>
											<a href="ver_muestreo.php" id="">Muestras solicitadas</a>
										</li>
										<li>
											<a href="legalizaciones_muestras.php" id="">Legalizar muestras</a>
										</li>
										<li>
											<a href="muestras_entregadas.php" id="">Muestras legalizadas</a>
										</li>
									<?php } ?>
									
								</ul>
							</li>

						<?php } ?>

						<?php if ($_SESSION["tipo"] !=4 && $_SESSION["tipo"] !=8 && $_SESSION["tipo"] !=5) {?>

							<li class="dropdown <?= $pedidos_active ? 'show' : '' ?>" id="pedidos">
								<a href="javascript:;" class="dropdown-toggle <?= $pedidos_active ? 'active' : '' ?>">
									<span class="micon bi bi-truck"></span
									><span class="mtext">Pedidos</span>
								</a>
								<ul class="submenu">
									<?php if ($_SESSION["tipo"]==3 || $_SESSION["tipo"]==6) {?>
										<li>
											<a href="#"  data-toggle="modal" data-target="#modal_pedidos">Solicitar pedido</a>
										</li>
										<li>
											<a href="ver_pedidos.php" >Ver pedidos</a>
										</li>
									<?php }else { ?>
										<li>
											<a href="#"  data-toggle="modal" data-target="#modal_pedidos">Solicitar</a>
										</li>
										<li>
											<a href="lista_pedidos.php?tp=2" >Pendientes</a>
											<a href="lista_pedidos.php?tp=3" >Aprobados</a>
											<a href="lista_pedidos.php?tp=6" >Procesando</a>
											<a href="lista_pedidos.php?tp=7" >En facturación</a>
											<a href="lista_pedidos.php?tp=8" >En despacho</a>
											<a href="lista_pedidos.php?tp=4" >Entregados</a>
											<a href="agrupar_pedidos.php" >Agrupar pedidos</a>
											<a href="lista_pedidos.php?tp=5" >Anulados</a>
										</li>
									<?php } ?>
									
									
						
								</ul>
							</li>

							<li class="dropdown <?= $devoluciones_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $devoluciones_active ? 'active' : '' ?>">
									<span class="micon bi bi-arrow-bar-left"></span
									><span class="mtext">Devoluciones</span>
								</a>
								<ul class="submenu">

									<?php if ($_SESSION["tipo"]==1 || $_SESSION["tipo"] ==2) { ?>
										<li class="menu-subgroup-label">Proveedores</li>
										<li><a href="proveedores.php">Cargar Proveedores</a></li>
										<li><a href="devol_muestras_sa.php?tp=2">Devoluciones de proveedores</a></li>
										<li><a href="ver_devol_proveedores.php">Ver devoluciones de proveedores</a></li>
									<?php } ?>

									<li class="menu-subgroup-label">Muestras</li>
									<li><a href="devoluciones_muestras.php">Devolución de muestras</a></li>
									<li><a href="ver_devol_muestras.php">Ver devoluciones de muestras</a></li>

									<li class="menu-subgroup-label">Ventas</li>
									<!-- 2026-10-26: igual que devoluciones de muestras (antes modal de período → colegios_devols.php). -->
									<li><a href="devoluciones_ventas.php">Devolución de ventas</a></li>
									<?php if ($_SESSION["tipo"]==1 || $_SESSION["tipo"] ==2 || $_SESSION["id"] ==2) { ?>
										<li><a href="devol_muestras_sa.php?tp=3">Devoluciones de ventas sin adopción</a></li>
									<?php } ?>
									<li><a href="ver_devol_ventas.php">Ver devoluciones de ventas</a></li>
									<li><a href="saldos_colegio.php">Saldos de colegio</a></li>

								</ul>
							</li>

							<!-- Venta directa: módulo aparte de Devoluciones (2026-10-21). Se sigue guardando en devoluciones_v. -->
							<li class="dropdown <?= $venta_directa_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $venta_directa_active ? 'active' : '' ?>">
									<span class="micon bi bi-bag-check"></span
									><span class="mtext">Venta directa</span>
								</a>
								<ul class="submenu">
									<!-- 2026-11-10: sin "Legalización venta directa" ni devolución propia; las devoluciones de venta directa se hacen en Devoluciones → Devolución de ventas (devoluciones_ventas.php). -->
									<li><a href="solicitudes_venta_directa.php">Solicitudes</a></li><!-- 2026-11-24: el formato se asigna el día de la venta -->
									<li><a href="formatos_venta_directa.php">Formatos de venta directa</a></li>
									<!-- 2026-11-13: sin "Ver devoluciones venta directa" ni "Saldos de devolución" (ya no se manejan desde aquí; las devoluciones se ven en Devoluciones → Ver devoluciones de ventas). -->
									<li><a href="calendario_venta_directa.php">Calendario</a></li>
									<li><a href="planillas_devolucion.php">Planillas de devolución</a></li><!-- 2026-11-25 -->
									<li><a href="reporte_venta_directa.php">Reporte</a></li>
									<li><a href="reporte_vd_ventas.php">Ventas por consecutivo</a></li>
									<li><a href="reporte_vd_consolidado.php">Consolidado de ventas</a></li>
								</ul>
							</li>

						<?php } ?>

						<?php if ($_SESSION["tipo"] !=8 && $_SESSION["tipo"] !=3 && $_SESSION["tipo"] !=10 && $_SESSION["tipo"] !=5) {?>

							<li class="dropdown <?= $pedidos_sa_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $pedidos_sa_active ? 'active' : '' ?>">
									<span class="micon bi bi-truck-flatbed"></span
									><span class="mtext">Pedidos sin adopción</span>
								</a>
								<ul class="submenu">
									<?php if ($_SESSION["tipo"] ==6 || $_SESSION["tipo"] ==4 || $_SESSION["tipo"] ==3) { ?>
										<li>
											<a href="solicitar_pedido_sa.php">Solicitar pedido</a>
										</li>
										<li>
											<a href="ver_pedidos_sa.php" >Ver pedidos</a>
										</li>
									<?php }else { ?>
										<li>
											<a href="solicitar_pedido_sa.php">Solicitar</a>
										</li>
										<li>
											<a href="lista_pedidos_sa.php?tp=2" >Pendientes</a>
											<a href="lista_pedidos_sa.php?tp=3" >Aprobados</a>
											<a href="lista_pedidos_sa.php?tp=6" >Procesando</a>
											<a href="lista_pedidos_sa.php?tp=7" >En facturación</a>
											<a href="lista_pedidos_sa.php?tp=8" >En despacho</a>
											<a href="lista_pedidos_sa.php?tp=4" >Entregados</a>
											<a href="lista_pedidos_sa.php?tp=5" >Anulados</a>
										</li>
									<?php } ?>
									
									
						
								</ul>
							</li>

						<?php } ?>

						<?php if ($_SESSION["tipo"] ==1 || $_SESSION["tipo"] ==3 || $_SESSION["tipo"] ==10) {?>
						<li><div class="sidebar-small-cap gest-sec">Gestión</div></li>
						<li>
							<a href="colegios_presup.php" class="dropdown-toggle no-arrow <?= $presupuesto_active ? 'active' : '' ?>">
								<span class="micon bi bi-currency-dollar"></span
								><span class="mtext">Presupuesto</span>
							</a>
						</li>
						<?php }?>

						<?php if ($_SESSION["tipo"] ==1 || $_SESSION["tipo"] ==2) {?>
						<li>
							<a href="reporte_backorders_pedido.php" class="dropdown-toggle no-arrow <?= $current_page == 'reporte_backorders_pedido.php' ? 'active' : '' ?>">
								<span class="micon bi bi-search"></span
								><span class="mtext">Backorders por pedido</span>
							</a>
						</li>
						<?php $bsa_active = in_array($current_page, ['backorders_sa.php', 'backorders_sa_informe.php']); ?>
						<li class="dropdown <?= $bsa_active ? 'show' : '' ?>">
							<a href="javascript:;" class="dropdown-toggle <?= $bsa_active ? 'active' : '' ?>">
								<span class="micon bi bi-journal-plus"></span
								><span class="mtext">Backorders sin adopción</span>
							</a>
							<ul class="submenu">
								<li><a href="backorders_sa.php">Administrar</a></li>
								<li><a href="backorders_sa_informe.php">Informe</a></li>
							</ul>
						</li>
						<li class="dropdown <?= $empaque_active ? 'show' : '' ?>">
							<a href="javascript:;" class="dropdown-toggle <?= $empaque_active ? 'active' : '' ?>">
								<span class="micon bi bi-box-seam"></span
								><span class="mtext">Listas de empaque</span>
							</a>
							<ul class="submenu">
								<li><a href="lista_empaque.php">Nueva lista</a></li>
								<li><a href="listas_empaque.php">Historial</a></li>
							</ul>
						</li>
						<?php $oc_active = in_array($current_page, ['ordenes_compra.php', 'orden_compra.php', 'oc_backorders.php']); ?>
						<li class="dropdown <?= $oc_active ? 'show' : '' ?>">
							<a href="javascript:;" class="dropdown-toggle <?= $oc_active ? 'active' : '' ?>">
								<span class="micon bi bi-cart-check"></span
								><span class="mtext">Órdenes de compra</span>
							</a>
							<ul class="submenu">
								<li><a href="ordenes_compra.php">Órdenes de compra</a></li>
								<li><a href="oc_backorders.php">Backorders</a></li>
							</ul>
						</li>
						<li>
							<a href="guias_web.php" class="dropdown-toggle no-arrow <?= $current_page === 'guias_web.php' ? 'active' : '' ?>">
								<span class="micon bi bi-truck"></span
								><span class="mtext">Gestión de guías – Web</span>
							</a>
						</li>
						<li>
							<a href="faltantes_paquetes.php" class="dropdown-toggle no-arrow <?= $current_page === 'faltantes_paquetes.php' ? 'active' : '' ?>">
								<span class="micon bi bi-box2"></span
								><span class="mtext">Faltantes página web</span>
							</a>
						</li>
						<?php }?>

						<?php if ($_SESSION["tipo"] ==1 || $_SESSION["tipo"] ==2 || $_SESSION["tipo"] ==7 || $_SESSION["tipo"] ==9 ) {?>
							<li class="dropdown <?= $atenciones_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $atenciones_active ? 'active' : '' ?>">
									<span class="micon bi bi-gift"></span
									><span class="mtext">Atenciones</span>
								</a>
								<ul class="submenu">
									<li><a href="lista_atenciones.php?tp=1">Todas</a></li>
									<li><a href="lista_atenciones.php?tp=2">Pendientes</a></li>
									<li><a href="lista_atenciones.php?tp=3">Aprobadas</a></li>
									<li><a href="lista_atenciones.php?tp=4">Entregadas</a></li>
									<li><a href="lista_atenciones.php?tp=5">Anuladas</a></li>
								</ul>
							</li>
						<?php } ?>

						<?php if ($_SESSION["tipo"] !=3 && $_SESSION["tipo"] !=4 && $_SESSION["tipo"] !=6 && $_SESSION["tipo"] !=8 && $_SESSION["tipo"] !=10 && $_SESSION["tipo"] !=5) {?>
							<li class="dropdown <?= $ops_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $ops_active ? 'active' : '' ?>">
									<span class="micon bi bi-receipt"></span
									><span class="mtext">Órdenes de Pedido</span>
								</a>
								<ul class="submenu">
									<?php if ($_SESSION["tipo"] ==1 || $_SESSION["tipo"] ==2) {?>
										<li><a href="clientes_op.php">Comparar clientes</a></li>
									<?php } ?>
									<li><a href="solicitar_op.php">Solicitar</a></li>
									<li><a href="lista_op.php?tp=1">Todas</a></li>
									<li><a href="lista_op.php?tp=2">Pendientes</a></li>
									<li><a href="lista_op.php?tp=3">Atendidas</a></li>
									<li><a href="lista_op.php?tp=4">Anuladas</a></li>
									<li><a href="lista_op.php?vd=1&tp=1">OP de venta directa</a></li>
								</ul>
							</li>
						<?php } ?>

						<?php if ($_SESSION["tipo"] ==1 || $_SESSION["tipo"] ==2 || $_SESSION["tipo"] ==8) {?>
							<li class="dropdown <?= $opds_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $opds_active ? 'active' : '' ?>">
									<span class="micon bi bi-printer"></span
									><span class="mtext">Órdenes de Producción</span>
								</a>
								<ul class="submenu">

									<?php if ($_SESSION["tipo"] !=8) {?>
										<li><a href="solicitar_orden_pd.php">Solicitar</a></li>
									<?php }?>
									<li><a href="ver_opds.php">Ver</a></li>

									<li><a href="reporte_opd.php">Reporte</a></li>


								</ul>
							</li>
						<?php } ?>

						<?php if ($_SESSION["tipo"] ==1 || $_SESSION["tipo"] ==2) {?>
							<li class="dropdown <?= $oe_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $oe_active ? 'active' : '' ?>">
									<span class="micon bi bi-truck"></span
									><span class="mtext">Órdenes Externas</span>
								</a>
								<ul class="submenu">

									<li><a href="solicitar_orden_externa.php">Solicitar</a></li>
									<li><a href="ver_ordenes_externas.php">Ver</a></li>

								</ul>
							</li>
						<?php } ?>

						<?php if (in_array($_SESSION["id"], [1, 93, 94,25]) || $_SESSION["id"] == 21) {?>
						<li><div class="sidebar-small-cap admin-sec">Administrativo</div></li>
						<li>
							<a href="libros.php" class="dropdown-toggle no-arrow <?= $libros_active ? 'active' : '' ?>">
								<span class="micon bi bi-book"></span
								><span class="mtext">Libros</span>
							</a>
						</li>
						<li>
							<a href="libros_bodega.php" class="dropdown-toggle no-arrow <?= $libros_bodega_active ? 'active' : '' ?>">
								<span class="micon bi bi-boxes"></span
								><span class="mtext">Clasificar por bodega</span>
							</a>
						</li>
						<?php if (in_array($_SESSION["id"], [1, 93, 94])) {?>
						<li>
							<a href="usuarios.php" class="dropdown-toggle no-arrow <?= $usuarios_active ? 'active' : '' ?>">
								<span class="micon bi bi-people"></span
								><span class="mtext">Usuarios</span>
							</a>
						</li>
						<li>
							<a href="zonas.php" class="dropdown-toggle no-arrow <?= $zonas_active ? 'active' : '' ?>">
								<span class="micon bi bi-geo-alt"></span
								><span class="mtext">Zonas</span>
							</a>
						</li>
						<li>
							<a href="periodos.php" class="dropdown-toggle no-arrow <?= $periodos_active ? 'active' : '' ?>">
								<span class="micon bi bi-calendar-range"></span
								><span class="mtext">Períodos</span>
							</a>
						</li>
						<?php }?>
						<li>
							<a href="ubicaciones.php" class="dropdown-toggle no-arrow <?= $ubicaciones_active ? 'active' : '' ?>">
								<span class="micon bi bi-columns-gap"></span
								><span class="mtext">Ubicaciones</span>
							</a>
						</li>
						<?php }?>

						<?php if ($_SESSION["tipo"] !=8) {?>
							<li><div class="sidebar-small-cap anal-sec">Análisis</div></li>
							<li class="dropdown <?= $reportes_active ? 'show' : '' ?>">
								<a href="javascript:;" class="dropdown-toggle <?= $reportes_active ? 'active' : '' ?>">
									<span class="micon bi bi-clipboard2-data"></span
									><span class="mtext">Reportes</span>
								</a>
								<ul class="submenu">

									<?php if ($_SESSION["tipo"] != 7 && $_SESSION["tipo"] != 9) { ?>
										<li class="menu-subgroup-label">Territorial</li>
										<?php if ($_SESSION["tipo"] != 4) { ?>
											<li><a href="reporte_zonificacion.php">Zonificación</a></li>
											<li><a href="reporte_cubrimiento.php">Cubrimiento</a></li>
										<?php } ?>
										<li><a href="reporte_visitas.php">Visitas</a></li>
									<?php } ?>

									<?php if (in_array($_SESSION["tipo"], [1,2,3,4,5,7,9])) { ?>
										<li class="menu-subgroup-label">Clientes</li>
										<?php if ($_SESSION["tipo"] == 1 || $_SESSION["tipo"] == 2 || $_SESSION["tipo"] == 7 || $_SESSION["tipo"] == 9 || $_SESSION["tipo"] == 5) { ?>
											<li><a href="reporte_atenciones.php">Atenciones a clientes</a></li>
										<?php } ?>
										<?php if ($_SESSION["tipo"]==1 || $_SESSION["tipo"]==3 || $_SESSION["tipo"]==4 || $_SESSION["tipo"]==7 || $_SESSION["tipo"]==5) { ?>
											<li><a href="calendar_ti.php">Calendario consultorías</a></li>
										<?php } ?>
									<?php } ?>

									<?php if ($_SESSION["tipo"] != 10 && $_SESSION["tipo"] != 4) { ?>
										<li class="menu-subgroup-label">Muestreo</li>
										<li><a href="reporte_muestreo_f.php?tp=1">Muestreos solicitados</a></li>
										<li><a href="reporte_muestreo_f.php?tp=2">Muestreos entregados</a></li>
									<?php } ?>

									<?php if ($_SESSION["tipo"] != 4) { ?>
										<li class="menu-subgroup-label">Ventas</li>
										<li><a href="reporte_valoriza.php">Valorización libro a libro</a></li>
										<li><a href="reporte_valoriza_global.php">Valorización global</a></li>
										<li><a href="reporte_mercado.php">Mercado editorial</a></li>
										<li><a href="reporte_mercado_colegio.php">Mercado editorial por colegio (EUREKA)</a></li>
										<?php if ($_SESSION["tipo"] != 1) { ?>
											<li><a href="reporte_colocacion_usuario.php">Colocación</a></li>
										<?php } ?>
										<?php if ($_SESSION["tipo"] != 10) { ?>
											<li><a href="reporte_cant_adop.php">Cantidad adopciones</a></li>
											<li><a href="reporte_adopciones.php">Adopciones</a></li>
											<li><a href="reporte_trabajadores.php">Contactos</a></li>
										<?php } ?>
										<?php if ($_SESSION["tipo"]==1 || $_SESSION["tipo"]==2) { ?>
											<li><a href="reporte_pedidos.php">Pedidos</a></li>
											<li><a href="reporte_stock.php">Stock</a></li>
											<li><a href="reporte_existencias_wo.php">Existencias World Office</a></li>
											<li><a href="reporte_devoluciones.php">Devoluciones</a></li>
											<li><a href="reporte_colocacion.php">Colocación</a></li>
											<li><a href="reporte_ventas_cobrar.php">Ventas por cobrar por cliente</a></li>
											<li><a href="reporte_remisiones_producto.php">Remisiones por cliente libro a libro</a></li>
											<li><a href="reporte_backorders.php">Backorders</a></li>
											<li><a href="reporte_seguimiento_gerencia.php">Seguimiento gerencia</a></li>
											<li><a href="reporte_editorial.php">Informe Cumplimiento</a></li>
										<?php } ?>
										<?php if (in_array($_SESSION["tipo"], [1, 2]) && $_SESSION["id"] != 69) { // fichas técnicas: tipo 1 y 2 (no Héctor) ?>
											<li><a href="reporte_paquetes.php">Paquetes</a></li>
										<?php } ?>
									<?php } ?>

									<?php if ($_SESSION["tipo"]==1 || $_SESSION["tipo"]==2) { ?>
										<li class="menu-subgroup-label">Órdenes de Pedido</li>
										<li><a href="php/oppend_excel.php">Pendientes</a></li>
										<li><a href="php/opaten_excel.php">Atendidas</a></li>
										<li><a href="php/opanu_excel.php">Anuladas</a></li>
									<?php } ?>

									<?php if ($_SESSION["tipo"]==1 || $_SESSION["tipo"]==2) { ?>
										<li class="menu-subgroup-label">Planillas</li>
										<li><a href="reporte_planillas_procesamiento.php">Planillas generadas</a></li>
									<?php } ?>

								</ul>
							</li>
						<?php } ?>
						
						<!--<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-archive"></span
								><span class="mtext"> UI Elements </span>
							</a>
							<ul class="submenu">
								<li><a href="ui-buttons.html">Buttons</a></li>
								<li><a href="ui-cards.html">Cards</a></li>
								<li><a href="ui-cards-hover.html">Cards Hover</a></li>
								<li><a href="ui-modals.html">Modals</a></li>
								<li><a href="ui-tabs.html">Tabs</a></li>
								<li>
									<a href="ui-tooltip-popover.html">Tooltip &amp; Popover</a>
								</li>
								<li><a href="ui-sweet-alert.html">Sweet Alert</a></li>
								<li><a href="ui-notification.html">Notification</a></li>
								<li><a href="ui-timeline.html">Timeline</a></li>
								<li><a href="ui-progressbar.html">Progressbar</a></li>
								<li><a href="ui-typography.html">Typography</a></li>
								<li><a href="ui-list-group.html">List group</a></li>
								<li><a href="ui-range-slider.html">Range slider</a></li>
								<li><a href="ui-carousel.html">Carousel</a></li>
							</ul>
						</li>
						<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-command"></span
								><span class="mtext">Icons</span>
							</a>
							<ul class="submenu">
								<li><a href="bootstrap-icon.html">Bootstrap Icons</a></li>
								<li><a href="font-awesome.html">FontAwesome Icons</a></li>
								<li><a href="foundation.html">Foundation Icons</a></li>
								<li><a href="ionicons.html">Ionicons Icons</a></li>
								<li><a href="themify.html">Themify Icons</a></li>
								<li><a href="custom-icon.html">Custom Icons</a></li>
							</ul>
						</li>
						<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-pie-chart"></span
								><span class="mtext">Charts</span>
							</a>
							<ul class="submenu">
								<li><a href="highchart.html">Highchart</a></li>
								<li><a href="knob-chart.html">jQuery Knob</a></li>
								<li><a href="jvectormap.html">jvectormap</a></li>
								<li><a href="apexcharts.html">Apexcharts</a></li>
							</ul>
						</li>
						<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-file-earmark-text"></span
								><span class="mtext">Additional Pages</span>
							</a>
							<ul class="submenu">
								<li><a href="video-player.html">Video Player</a></li>
								<li><a href="login.html">Login</a></li>
								<li><a href="forgot-password.html">Forgot Password</a></li>
								<li><a href="reset-password.html">Reset Password</a></li>
							</ul>
						</li>
						<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-bug"></span
								><span class="mtext">Error Pages</span>
							</a>
							<ul class="submenu">
								<li><a href="400.html">400</a></li>
								<li><a href="403.html">403</a></li>
								<li><a href="404.html">404</a></li>
								<li><a href="500.html">500</a></li>
								<li><a href="503.html">503</a></li>
							</ul>
						</li>

						<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-back"></span
								><span class="mtext">Extra Pages</span>
							</a>
							<ul class="submenu">
								<li><a href="blank.html">Blank</a></li>
								<li><a href="contact-directory.html">Contact Directory</a></li>
								<li><a href="blog.html">Blog</a></li>
								<li><a href="blog-detail.html">Blog Detail</a></li>
								<li><a href="product.html">Product</a></li>
								<li><a href="product-detail.html">Product Detail</a></li>
								<li><a href="faq.html">FAQ</a></li>
								<li><a href="profile.html">Profile</a></li>
								<li><a href="gallery.html">Gallery</a></li>
								<li><a href="pricing-table.html">Pricing Tables</a></li>
							</ul>
						</li>
						<li class="dropdown">
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-hdd-stack"></span
								><span class="mtext">Multi Level Menu</span>
							</a>
							<ul class="submenu">
								<li><a href="javascript:;">Level 1</a></li>
								<li><a href="javascript:;">Level 1</a></li>
								<li><a href="javascript:;">Level 1</a></li>
								<li class="dropdown">
									<a href="javascript:;" class="dropdown-toggle">
										<span class="micon fa fa-plug"></span
										><span class="mtext">Level 2</span>
									</a>
									<ul class="submenu child">
										<li><a href="javascript:;">Level 2</a></li>
										<li><a href="javascript:;">Level 2</a></li>
									</ul>
								</li>
								<li><a href="javascript:;">Level 1</a></li>
								<li><a href="javascript:;">Level 1</a></li>
								<li><a href="javascript:;">Level 1</a></li>
							</ul>
						</li>
						<li>
							<a href="sitemap.html" class="dropdown-toggle no-arrow">
								<span class="micon bi bi-diagram-3"></span
								><span class="mtext">Sitemap</span>
							</a>
						</li>
						<li>
							<a href="chat.html" class="dropdown-toggle no-arrow">
								<span class="micon bi bi-chat-right-dots"></span
								><span class="mtext">Chat</span>
							</a>
						</li>
						<li>
							<a href="invoice.html" class="dropdown-toggle no-arrow">
								<span class="micon bi bi-receipt-cutoff"></span
								><span class="mtext">Invoice</span>
							</a>
						</li>
						<li>
							<div class="dropdown-divider"></div>
						</li>
						<li>
							<div class="sidebar-small-cap">Extra</div>
						</li>
						<li>
							<a href="javascript:;" class="dropdown-toggle">
								<span class="micon bi bi-file-pdf"></span
								><span class="mtext">Documentation</span>
							</a>
							<ul class="submenu">
								<li><a href="introduction.html">Introduction</a></li>
								<li><a href="getting-started.html">Getting Started</a></li>
								<li><a href="color-settings.html">Color Settings</a></li>
								<li>
									<a href="third-party-plugins.html">Third Party Plugins</a>
								</li>
							</ul>
						</li>
						<li>
							<a
								href="https://dropways.github.io/deskapp-free-single-page-website-template/"
								target="_blank"
								class="dropdown-toggle no-arrow"
							>
								<span class="micon bi bi-layout-text-window-reverse"></span>
								<span class="mtext"
									>Landing Page
									<img src="vendors/images/coming-soon.png" alt="" width="25"
								/></span>
							</a>
						</li>-->
					</ul>
				</div>
			</div>
		</div>
		<div class="mobile-menu-overlay"></div>
<script>
// Recordatorios de "Gestión y seguimiento" de colegios (includes/seguimientos_colegio.php): una vez al día
// por navegador se piden al servidor, por si la tarea programada no corrió. No repite correos ya enviados.
(function () {
  var clave = 'seg_recordatorios_' + new Date().toISOString().slice(0, 10);
  try { if (localStorage.getItem(clave)) return; localStorage.setItem(clave, '1'); } catch (e) {}
  if (window.fetch) fetch('php/seguimientos_recordatorios.php', { credentials: 'same-origin' }).catch(function () {});
})();
</script>
