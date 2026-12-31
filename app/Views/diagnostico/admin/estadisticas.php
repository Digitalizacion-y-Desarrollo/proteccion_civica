<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Estadísticas | Justicia Cívica</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/vendor/bootstrap/css/bootstrap.min.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(base_url('assets/diagnostico/estilo.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(base_url('assets/diagnostico/estadisticas.css'), 'attr') ?>">
</head>
<body>
<header class="topbar"><div class="container-xl d-flex justify-content-between align-items-center gap-3">
    <div><div class="eyebrow">ADMINISTRACIÓN</div><div class="brand-title">Justicia Cívica</div></div>
    <form method="post" action="<?= esc(site_url('diagnostico/admin/salir'), 'attr') ?>"><?= csrf_field() ?><button class="btn btn-outline-light btn-sm">Cerrar sesión</button></form>
</div></header>
<?= view('diagnostico/_logos') ?>
<main class="container-xl py-4 py-lg-5" id="estadisticas-app"
    data-url="<?= esc(site_url('diagnostico/admin/estadisticas/datos'), 'attr') ?>"
    data-municipios="<?= esc(site_url('diagnostico/admin/municipios'), 'attr') ?>">
    <?= view('diagnostico/admin/_nav', ['activo' => 'estadisticas']) ?>
    <div class="mb-4"><div class="eyebrow text-muted">DIAGNÓSTICO MUNICIPAL</div><h1 class="page-title">Estadísticas</h1>
        <p class="text-muted">Participación y resultados del instrumento; no constituyen una clasificación definitiva de gobiernos municipales.</p></div>
    <form id="estadisticas-filtros" class="panel mb-4">
        <h2 class="h5">Filtros globales</h2>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="est-version">Versión del cuestionario</label><select class="form-select" id="est-version" name="version_id" required>
                <?php if (!$versiones): ?><option value="">Sin versiones disponibles</option><?php endif; ?>
                <?php foreach ($versiones as $v): ?><option value="<?= (int) $v['id'] ?>"<?= (string) $v['id'] === $seleccion ? ' selected' : '' ?>><?= esc($v['version'] . ' · ' . $v['nombre'] . ' (' . $v['estado'] . ')') ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-4"><label class="form-label" for="est-estado">Entidad</label><select class="form-select" id="est-estado" name="estado"><option value="">Todas</option><?php foreach ($estados as $clave => $nombre): ?><option value="<?= esc((string) $clave, 'attr') ?>"><?= esc($nombre) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label class="form-label" for="est-municipio">Municipio</label><select class="form-select" id="est-municipio" name="municipio" disabled><option value="">Todos</option></select></div>
            <div class="col-md-3"><label class="form-label" for="est-desde">Registro desde</label><input class="form-control" type="date" id="est-desde" name="desde"></div>
            <div class="col-md-3"><label class="form-label" for="est-hasta">Registro hasta</label><input class="form-control" type="date" id="est-hasta" name="hasta"></div>
            <div class="col-md-3"><label class="form-label" for="est-validacion">Validación</label><select class="form-select" id="est-validacion" name="validacion"><option value="">Todas</option><option value="validado">Validadas</option><option value="pendiente">Pendientes</option></select></div>
            <div class="col-md-3 d-flex align-items-end gap-2"><button class="btn btn-primary" type="submit">Aplicar filtros</button><button class="btn btn-outline-secondary" type="button" id="est-limpiar">Limpiar</button></div>
        </div>
        <p class="small text-muted mt-3 mb-0">Fechas según registro de la encuesta (zona configurada: <?= esc($zona) ?>). Los denominadores se obtienen del catálogo territorial local.</p>
    </form>
    <div id="est-error" class="alert alert-danger d-none" role="alert"></div>
    <p id="est-estado-carga" role="status" aria-live="polite" class="text-muted">Selecciona una versión para consultar.</p>
    <div id="est-contenido" hidden>
        <div id="est-aviso" class="alert alert-warning d-none"></div>
        <h2 class="h4">Participación</h2><div class="dashboard-grid mb-4" id="est-participacion"></div>
        <h2 class="h4">Cumplimiento</h2><p class="small text-muted">El cumplimiento agregado está ponderado por máximos aplicables; municipios con más encuestas pueden aportar mayor peso. El promedio municipal pondera por igual a los municipios participantes evaluables.</p>
        <div class="dashboard-grid mb-4" id="est-cumplimiento"></div>
        <div class="row g-4 mb-4">
            <div class="col-lg-8"><section class="panel h-100"><h2 class="h5">Cumplimiento por componente</h2><div class="chart-container chart-bars"><canvas id="est-componentes" aria-label="Cumplimiento por componente" role="img"></canvas></div><div id="est-componentes-tabla" class="table-responsive mt-3"></div></section></div>
            <div class="col-lg-4"><section class="panel h-100"><h2 class="h5">Distribución por nivel</h2><label class="form-label" for="est-unidad">Unidad</label><select id="est-unidad" class="form-select mb-3"><option value="encuesta">Encuestas</option><option value="municipio">Municipios participantes</option></select><div class="chart-container"><canvas id="est-niveles" aria-label="Distribución por nivel" role="img"></canvas></div><div id="est-niveles-texto"></div></section></div>
        </div>
        <section class="panel mb-4"><h2 class="h5">Sugerencias automáticas</h2><p class="small text-muted">Derivadas de los criterios de la versión y sujetas a validación.</p><div class="row"><div class="col-md-6"><h3 class="h6">Fortalezas</h3><ul id="est-fortalezas"></ul></div><div class="col-md-6"><h3 class="h6">Áreas prioritarias de mejora</h3><ul id="est-mejoras"></ul></div></div></section>
        <section class="panel mb-4"><h2 class="h5">Validación administrativa</h2><div class="dashboard-grid" id="est-validaciones"></div><p class="small text-muted mt-3">La validación del concentrado no implica una auditoría documental.</p><a href="<?= esc(site_url('diagnostico/admin'), 'attr') ?>">Consultar concentrados</a></section>
        <section class="panel mb-4"><h2 class="h5">Observaciones y justificaciones</h2><div class="dashboard-grid" id="est-observaciones"></div><p class="small text-muted mt-3">La distribución corresponde únicamente a respuestas con observaciones registradas, no a todas las respuestas. Las encuestas anteriores al módulo no conservan estos textos.</p><a href="<?= esc(site_url('diagnostico/admin/justificaciones'), 'attr') ?>">Consultar justificaciones</a></section>
    </div>
</main>
<script src="<?= esc(base_url('assets/vendor/jquery/jquery.min.js'), 'attr') ?>"></script>
<script src="<?= esc(base_url('assets/vendor/chartjs/chart.umd.js'), 'attr') ?>"></script>
<script src="<?= esc(base_url('assets/vendor/gsap/gsap.min.js'), 'attr') ?>"></script>
<script src="<?= esc(base_url('assets/diagnostico/estadisticas.js'), 'attr') ?>"></script>
</body></html>
