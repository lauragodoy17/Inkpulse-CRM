<?php require_once("php/aut.php"); ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - Reportes de pedidos</title>
  <link rel="apple-touch-icon" sizes="180x180" href="vendors/images/apple-touch-icon.png" />
  <link rel="icon" type="image/png" sizes="32x32" href="vendors/images/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="vendors/images/favicon-16x16.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/core.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/icon-font.min.css" />
  <link rel="stylesheet" type="text/css" href="vendors/styles/style.css" />
</head>
<body>

<?php include("template/nav_side.php"); ?>
<div class="main-container">
  <div class="pd-ltr-20 xs-pd-20-10">
    <div class="min-height-200px">

      <div class="page-header">
        <div class="row align-items-center">
          <div class="col-md-8 col-sm-12">
            <div class="title"><h4>Reportes de pedidos</h4></div>
          </div>
        </div>
      </div>

      <!-- Pedidos de un colegio con su estado (2026-12-21): includes/reporte_pedidos_colegio.php -->
      <p style="font-size:12px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:.08em; margin-bottom:10px;">
        Pedidos por colegio
      </p>

      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon"><i class="bi bi-building"></i></span>
          <span class="sm-section-title">Pedidos de un colegio y su estado</span>
        </div>
        <div class="sm-section-body">
          <form action="php/pedidos_colegio_excel.php" method="POST" id="rpc-form">
            <div class="row">
              <div class="col-md-6 col-12 mb-3">
                <label class="control-label">Colegio <small style="color:red;">*</small></label>
                <select class="form-control" name="colegio" id="rpc-colegio" required></select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Desde <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="desde" id="rpc-desde" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Hasta <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="hasta" id="rpc-hasta" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
            </div>
            <div class="sm-footer" style="gap:10px; flex-wrap:wrap;">
              <button type="button" class="btn btn-primary" id="rpc-consultar"><i class="bi bi-search"></i> Consultar</button>
              <button type="submit" class="btn btn-success"><i class="bi bi-download"></i> Exportar Excel</button>
            </div>
          </form>
          <p id="rpc-resumen" style="margin:16px 0 0; font-size:13px; color:#475569;"></p>
          <div class="table-responsive" id="rpc-tabla" style="display:none; margin-top:10px;">
            <table class="table table-sm table-hover" style="font-size:13px;">
              <thead>
                <tr><th># Pedido</th><th>Fecha</th><th>Período</th><th>Solicitado por</th><th>Cliente</th><th class="text-right">Unidades</th><th>OP</th><th>Documento</th><th>Estado</th></tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>

      <p style="font-size:12px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:.08em; margin-bottom:10px;">
        Pedidos — libro a libro
      </p>

      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon green"><i class="bi bi-check-circle"></i></span>
          <span class="sm-section-title">Con adopciones</span>
        </div>
        <div class="sm-section-body">
          <form action="php/pedidos_excel.php" method="POST">
            <div class="row">
              <div class="col-md-4 col-12 mb-3">
                <label class="control-label">Usuario <small style="color:red;">*</small></label>
                <select class="form-control custom-select2" name="usuario" id="usuario2" required>
                  <option value="">Seleccionar</option>
                  <option value="0">Todos</option>
                  <?php
                    $sql = "SELECT id, CONCAT(nombres, ' ', apellidos) as nombre_c FROM usuarios";
                    $req = $bdd->prepare($sql); $req->execute();
                    foreach ($req->fetchAll() as $d)
                      echo '<option value="'.$d['id'].'">'.$d['nombre_c'].'</option>';
                  ?>
                </select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Desde <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="desde" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Hasta <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="hasta" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
            </div>
            <div class="sm-footer">
              <button class="btn btn-primary"><i class="bi bi-download"></i> Exportar Excel</button>
            </div>
          </form>
        </div>
      </div>

      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon"><i class="bi bi-x-circle"></i></span>
          <span class="sm-section-title">Sin adopciones</span>
        </div>
        <div class="sm-section-body">
          <form action="php/pedidos_sa_excel.php" method="POST">
            <div class="row">
              <div class="col-md-4 col-12 mb-3">
                <label class="control-label">Usuario <small style="color:red;">*</small></label>
                <select class="form-control custom-select2" name="usuario" id="usuario1" required>
                  <option value="">Seleccionar</option>
                  <option value="0">Todos</option>
                  <?php
                    $sql = "SELECT id, CONCAT(nombres, ' ', apellidos) as nombre_c FROM usuarios WHERE tipo!=3";
                    $req = $bdd->prepare($sql); $req->execute();
                    foreach ($req->fetchAll() as $d)
                      echo '<option value="'.$d['id'].'">'.$d['nombre_c'].'</option>';
                  ?>
                </select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Desde <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="desde" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Hasta <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="hasta" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
            </div>
            <div class="sm-footer">
              <button class="btn btn-primary"><i class="bi bi-download"></i> Exportar Excel</button>
            </div>
          </form>
        </div>
      </div>

      <p style="font-size:12px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:.08em; margin-bottom:10px; margin-top:6px;">
        Pedidos general con OP y su estado
      </p>

      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon purple"><i class="bi bi-check-circle"></i></span>
          <span class="sm-section-title">Con adopciones</span>
        </div>
        <div class="sm-section-body">
          <form action="php/pedidos_excel_op.php" method="POST">
            <div class="row">
              <div class="col-md-4 col-12 mb-3">
                <label class="control-label">Usuario <small style="color:red;">*</small></label>
                <select class="form-control custom-select2" name="usuario" id="usuario4" required>
                  <option value="">Seleccionar</option>
                  <option value="0">Todos</option>
                  <?php
                    $sql = "SELECT id, CONCAT(nombres, ' ', apellidos) as nombre_c FROM usuarios";
                    $req = $bdd->prepare($sql); $req->execute();
                    foreach ($req->fetchAll() as $d)
                      echo '<option value="'.$d['id'].'">'.$d['nombre_c'].'</option>';
                  ?>
                </select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Desde <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="desde" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Hasta <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="hasta" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
            </div>
            <div class="sm-footer">
              <button class="btn btn-primary"><i class="bi bi-download"></i> Exportar Excel</button>
            </div>
          </form>
        </div>
      </div>

      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon orange"><i class="bi bi-x-circle"></i></span>
          <span class="sm-section-title">Sin adopciones</span>
        </div>
        <div class="sm-section-body">
          <form action="php/pedidos_sa_excel_op.php" method="POST">
            <div class="row">
              <div class="col-md-4 col-12 mb-3">
                <label class="control-label">Usuario <small style="color:red;">*</small></label>
                <select class="form-control custom-select2" name="usuario" id="usuario3" required>
                  <option value="">Seleccionar</option>
                  <option value="0">Todos</option>
                  <?php
                    $sql = "SELECT id, CONCAT(nombres, ' ', apellidos) as nombre_c FROM usuarios WHERE tipo!=3";
                    $req = $bdd->prepare($sql); $req->execute();
                    foreach ($req->fetchAll() as $d)
                      echo '<option value="'.$d['id'].'">'.$d['nombre_c'].'</option>';
                  ?>
                </select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Desde <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="desde" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Hasta <small style="color:red;">*</small></label>
                <div class="input-group">
                  <input type="text" class="form-control date-picker" name="hasta" data-date-format="yyyy-mm-dd" required autocomplete="off" placeholder="Seleccionar fecha" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                  </div>
                </div>
              </div>
            </div>
            <div class="sm-footer">
              <button class="btn btn-primary"><i class="bi bi-download"></i> Exportar Excel</button>
            </div>
          </form>
        </div>
      </div>

    </div>
    <?php include("template/footer.php"); ?>
  </div>
</div>

<script src="vendors/scripts/core.js"></script>
<script src="vendors/scripts/script.min.js"></script>
<script src="vendors/scripts/process.js"></script>
<script src="vendors/scripts/layout-settings.js"></script>
<script src="src/ink-alerts.js"></script>
<script>
// Pedidos por colegio
(function () {
  var COLORES = { 1: ['#fef3c7', '#b45309'], 2: ['#dbeafe', '#1d4ed8'], 3: ['#fee2e2', '#dc2626'], 4: ['#dcfce7', '#15803d'],
                  5: ['#ede9fe', '#6d28d9'], 6: ['#ffedd5', '#c2410c'], 7: ['#cffafe', '#0e7490'] };
  $('#rpc-colegio').select2({
    placeholder: 'Busca el colegio por nombre, ciudad o DANE...', allowClear: true, width: '100%', minimumInputLength: 2,
    ajax: { url: 'ajax/reporte_pedidos_colegio.php', dataType: 'json', delay: 300, data: function (p) { return { q: p.term }; } },
    language: { inputTooShort: function () { return 'Escribe al menos 2 letras'; }, noResults: function () { return 'Sin resultados'; },
                searching: function () { return 'Buscando...'; } }
  });

  function resumen(texto, error) { $('#rpc-resumen').text(texto).css('color', error ? '#dc2626' : '#475569'); }

  $('#rpc-consultar').on('click', function () {
    var filtros = { colegio: $('#rpc-colegio').val() || '', desde: $('#rpc-desde').val(), hasta: $('#rpc-hasta').val() };
    var $btn = $(this).prop('disabled', true);
    $('#rpc-tabla').hide().find('tbody').empty();
    resumen('Consultando...');
    $.getJSON('ajax/reporte_pedidos_colegio.php', filtros).done(function (r) {
      if (r.error) return resumen(r.error, true);
      if (!r.pedidos.length) return resumen('El colegio no tiene pedidos en ese rango de fechas.');
      var porEstado = {}, unidades = 0;
      var $filas = r.pedidos.map(function (p) {
        porEstado[p.estado] = (porEstado[p.estado] || 0) + 1;
        unidades += p.unidades;
        var c = COLORES[p.id_estado] || ['#f1f5f9', '#64748b'];
        var $tr = $('<tr>');
        $('<td>').append($('<a target="_blank">').attr('href', 'pedido_colegio.php?id_pedido=' + p.id + '&tp=' + p.tp).text('#' + p.id)).appendTo($tr);
        [p.fecha.substr(0, 16), p.periodo, p.usuario, p.cliente].forEach(function (v) { $('<td>').text(v || '—').appendTo($tr); });
        $('<td class="text-right">').text(p.unidades.toLocaleString('es-CO')).appendTo($tr);
        [p.op, p.documento].forEach(function (v) { $('<td>').text(v || '—').appendTo($tr); });
        $('<td>').append($('<span>').text(p.estado || '—').css({ background: c[0], color: c[1], borderRadius: '20px', padding: '3px 10px', fontWeight: 600, fontSize: '12px', whiteSpace: 'nowrap' })).appendTo($tr);
        return $tr;
      });
      $('#rpc-tabla').show().find('tbody').append($filas);
      resumen(r.pedidos.length + (r.pedidos.length === 1 ? ' pedido' : ' pedidos') + ', ' + unidades.toLocaleString('es-CO') + ' unidades. ' +
        Object.keys(porEstado).map(function (e) { return (e || 'Sin estado') + ': ' + porEstado[e]; }).join(' · '));
    }).fail(function () { resumen('No se pudo consultar. Intenta de nuevo.', true); })
      .always(function () { $btn.prop('disabled', false); });
  });
})();
</script>
</body>
</html>
