<?php require_once("php/aut.php"); require_once("includes/reporte_adopciones_datos.php"); ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Inkpulse - Reporte de adopciones</title>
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
            <div class="title"><h4>Reporte de adopciones</h4></div>
          </div>
        </div>
      </div>

      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon"><i class="bi bi-file-earmark-excel"></i></span>
          <span class="sm-section-title">Parámetros del reporte</span>
        </div>
        <div class="sm-section-body">
          <?php if (!in_array((int)$_SESSION['tipo'], [1, 2, 7], true)): ?>
            <p class="text-muted" style="font-size:.85rem;">Solo salen los colegios de tu zona.</p>
          <?php endif; ?>
          <form action="php/reporte_adopciones_excel.php" method="POST">
            <div class="row">
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Periodo <small style="color:red;">*</small></label>
                <select name="periodo" class="form-control" required>
                  <?php
                    foreach ($bdd->query("SELECT id, periodo FROM periodos ORDER BY id DESC")->fetchAll() as $p)
                      echo '<option value="' . (int)$p['id'] . '">' . htmlspecialchars($p['periodo']) . '</option>';
                  ?>
                </select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Estado de la adopción</label>
                <select name="estado" class="form-control">
                  <?php foreach (RA_ESTADOS as $k => $v): ?>
                    <option value="<?= $k ?>"><?= $v ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <?php if (in_array((int)$_SESSION['tipo'], [1, 2, 7], true)): ?>
                <div class="col-md-3 col-12 mb-3">
                  <label class="control-label">Empresa</label>
                  <select name="empresa" class="form-control">
                    <option value="">Todas</option>
                    <?php foreach (ra_empresas($bdd) as $k => $v): ?>
                      <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              <?php endif; ?>
            </div>
            <div class="sm-footer">
              <button class="btn btn-success"><i class="bi bi-download"></i> Exportar Excel</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Libros consolidados: cada libro una sola vez, con ISBN y precio -->
      <div class="sm-section">
        <div class="sm-section-head">
          <span class="sm-sec-icon green"><i class="bi bi-book"></i></span>
          <span class="sm-section-title">Libros consolidados</span>
        </div>
        <div class="sm-section-body">
          <form action="php/reporte_adopciones_libros_excel.php" method="POST">
            <div class="row">
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Periodo <small style="color:red;">*</small></label>
                <select name="periodo" class="form-control" required>
                  <?php
                    foreach ($bdd->query("SELECT id, periodo FROM periodos ORDER BY id DESC")->fetchAll() as $p)
                      echo '<option value="' . (int)$p['id'] . '">' . htmlspecialchars($p['periodo']) . '</option>';
                  ?>
                </select>
              </div>
              <div class="col-md-3 col-12 mb-3">
                <label class="control-label">Estado de la adopción</label>
                <select name="estado" class="form-control">
                  <?php foreach (RA_ESTADOS as $k => $v): ?>
                    <option value="<?= $k ?>"><?= $v ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="sm-footer">
              <button class="btn btn-success"><i class="bi bi-download"></i> Exportar Excel</button>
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
</body>
</html>
