<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Estadísticas | Justicia Cívica</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/vendor/bootstrap/css/bootstrap.min.css'), 'attr') ?>">
    <?= view('diagnostico/_estilo') ?>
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
    <div class="dashboard-hero"><div><div class="dashboard-kicker">DIAGNÓSTICO MUNICIPAL <span> / </span> PANEL DE ANÁLISIS</div><h1 class="page-title">Estadísticas</h1>
        <p>Explora la participación y los resultados del instrumento. Estos datos no constituyen una clasificación definitiva de gobiernos municipales.</p></div><div class="hero-mark" aria-hidden="true"><span>✦</span><small>JUSTICIA<br>CÍVICA</small></div></div>
    <form id="estadisticas-filtros" class="panel dashboard-filters mb-4">
        <div class="filter-heading"><div><div class="section-kicker">PERSONALIZA TU CONSULTA</div><h2 class="h5">Filtros globales</h2><p>Selecciona el alcance de la información que deseas consultar.</p></div><span class="filter-chip">Vista personalizada</span></div>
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
    <p id="est-estado-carga" role="status" aria-live="polite" class="dashboard-status">Selecciona una versión para consultar.</p>
    <div id="est-contenido" hidden>
        <div id="est-aviso" class="alert alert-warning d-none"></div>
        <nav class="dashboard-jump" aria-label="Secciones del tablero"><a href="#est-seccion-participacion">Participación</a><a href="#est-seccion-cumplimiento">Cumplimiento</a><a href="#est-seccion-indicadores">Indicadores</a><a href="#est-seccion-validacion">Validación</a><a href="#est-seccion-observaciones">Observaciones</a></nav>
        <div class="dashboard-section-heading" id="est-seccion-participacion"><div><div class="section-kicker">PANORAMA GENERAL</div><h2 class="h4">Participación</h2><p>Alcance y encuestas registradas para los filtros seleccionados.</p></div><span class="section-number">01</span></div><div class="dashboard-grid mb-4" id="est-participacion"></div>
        <div class="dashboard-section-heading" id="est-seccion-cumplimiento"><div><div class="section-kicker">RESULTADOS DEL INSTRUMENTO</div><h2 class="h4">Cumplimiento</h2><p>El cumplimiento agregado está ponderado por máximos aplicables; municipios con más encuestas pueden aportar mayor peso. El promedio municipal pondera por igual a los municipios participantes evaluables.</p></div><span class="section-number">02</span></div>
        <div class="dashboard-grid mb-4" id="est-cumplimiento"></div>
        <div class="row g-4 mb-4">
            <div class="col-lg-8"><section class="panel h-100"><h2 class="h5">Cumplimiento por componente</h2><div class="chart-container chart-bars"><canvas id="est-componentes" aria-label="Cumplimiento por componente" role="img"></canvas></div><div id="est-componentes-tabla" class="table-responsive mt-3"></div></section></div>
            <div class="col-lg-4"><section class="panel h-100"><h2 class="h5">Distribución por nivel</h2><label class="form-label" for="est-unidad">Unidad</label><select id="est-unidad" class="form-select mb-3"><option value="encuesta">Encuestas</option><option value="municipio">Municipios participantes</option></select><div class="chart-container"><canvas id="est-niveles" aria-label="Distribución por nivel" role="img"></canvas></div><div id="est-niveles-texto"></div></section></div>
        </div>
        <section class="panel mb-4"><h2 class="h5">Sugerencias automáticas</h2><p class="small text-muted">Derivadas de los criterios de la versión y sujetas a validación.</p><div class="row"><div class="col-md-6"><h3 class="h6">Fortalezas</h3><ul id="est-fortalezas"></ul></div><div class="col-md-6"><h3 class="h6">Áreas prioritarias de mejora</h3><ul id="est-mejoras"></ul></div></div></section>
        <section class="panel dashboard-data mb-4" id="est-seccion-indicadores"><div class="dashboard-data-heading"><div><div class="section-kicker">DATOS GENERALES</div><h2 class="h5">Indicadores del juzgado</h2><p>Consulta los datos de infraestructura, personal y operación.</p></div><div class="dashboard-search"><label for="est-buscar-indicador">Buscar indicador</label><input type="search" class="form-control" id="est-buscar-indicador" placeholder="Ej. salas, personal, presupuesto"></div></div><p class="dashboard-note">Una respuesta por encuesta. Los totales pueden incluir varias encuestas del mismo municipio; los promedios mensuales y tiempos no son cantidades acumulables. Las encuestas anteriores no incluyen estos indicadores.</p><div class="table-responsive"><table class="table dashboard-table"><thead><tr><th>Indicador</th><th>Unidad</th><th>Respuestas</th><th>Total</th><th>Promedio</th><th>Mínimo</th><th>Máximo</th></tr></thead><tbody id="est-indicadores"></tbody></table></div><p id="est-indicadores-vacio" class="dashboard-empty" hidden>No hay indicadores que coincidan con la búsqueda.</p><p id="est-indicadores-conteo" class="dashboard-table-count" role="status" aria-live="polite"></p></section>
        <section class="panel mb-4" id="est-seccion-validacion"><div class="section-kicker">SEGUIMIENTO</div><h2 class="h5">Validación administrativa</h2><div class="dashboard-grid" id="est-validaciones"></div><p class="small text-muted mt-3">La validación del concentrado no implica una auditoría documental.</p><a class="dashboard-link" href="<?= esc(site_url('diagnostico/admin'), 'attr') ?>">Consultar concentrados <span aria-hidden="true">→</span></a></section>
        <section class="panel mb-4" id="est-seccion-observaciones"><div class="section-kicker">CONTEXTO CUALITATIVO</div><h2 class="h5">Observaciones y justificaciones</h2><div class="dashboard-grid" id="est-observaciones"></div><p class="small text-muted mt-3">La distribución corresponde únicamente a respuestas con observaciones registradas, no a todas las respuestas. Las encuestas anteriores al módulo no conservan estos textos.</p><a class="dashboard-link" href="<?= esc(site_url('diagnostico/admin/justificaciones'), 'attr') ?>">Consultar justificaciones <span aria-hidden="true">→</span></a></section>
    </div>
</main>
<script src="<?= esc(base_url('assets/vendor/jquery/jquery.min.js'), 'attr') ?>"></script>
<script src="<?= esc(base_url('assets/vendor/chartjs/chart.umd.js'), 'attr') ?>"></script>
<script src="<?= esc(base_url('assets/vendor/gsap/gsap.min.js'), 'attr') ?>"></script>
<script src="<?= esc(base_url('assets/diagnostico/estadisticas.js'), 'attr') ?>"></script>
</body></html>
