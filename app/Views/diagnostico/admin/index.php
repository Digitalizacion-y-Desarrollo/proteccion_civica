<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Concentrado | Justicia Cívica</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/vendor/bootstrap/css/bootstrap.min.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(base_url('assets/diagnostico/estilo.css'), 'attr') ?>">
</head>
<body>
    <header class="topbar">
        <div class="container-xl d-flex justify-content-between align-items-center gap-3">
            <div>
                <div class="eyebrow">ADMINISTRACIÓN</div>
                <div class="brand-title">Justicia Cívica</div>
            </div>
            <form method="post" action="<?= esc(site_url('diagnostico/admin/salir'), 'attr') ?>"><?= csrf_field() ?><button class="btn btn-outline-light btn-sm">Cerrar sesión</button></form>
        </div>
    </header>
    <?= view('diagnostico/_logos') ?>
    <main class="container-xl py-4 py-lg-5">
        <?= view('diagnostico/admin/_nav', ['activo' => 'concentrado']) ?>
        <div class="mb-4">
            <div class="eyebrow text-muted">RESULTADOS PROVISIONALES</div>
            <h1 class="page-title">Concentración de resultados</h1>
            <p class="text-muted">Las clasificaciones y sugerencias son provisionales y requieren validación administrativa.</p>
        </div>
        <div class="panel mb-4">
            <h2>Filtros</h2>
            <form id="admin-filters" data-lista="<?= esc(site_url('diagnostico/admin/datos'), 'attr') ?>" data-territorio="<?= esc(site_url('diagnostico/admin/territorio'), 'attr') ?>" data-municipios="<?= esc(site_url('diagnostico/admin/municipios'), 'attr') ?>" data-detalle="<?= esc(site_url('diagnostico/admin/detalle'), 'attr') ?>">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="f-estado">Entidad</label>
                        <select class="form-select" id="f-estado" name="estado">
                            <option value="">Todas</option>
                            <?php foreach ($estados as $clave => $nombre): ?><option value="<?= esc($clave, 'attr') ?>"><?= esc($nombre) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="f-municipio">Municipio</label>
                        <select class="form-select" id="f-municipio" name="municipio" disabled><option value="">Todos</option></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="f-version">Versión</label>
                        <select class="form-select" id="f-version" name="version">
                            <option value="">Todas</option>
                            <?php foreach ($versiones as $version): ?><option value="<?= esc($version, 'attr') ?>"><?= esc($version) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="f-nivel">Nivel</label>
                        <select class="form-select" id="f-nivel" name="nivel">
                            <option value="">Todos</option>
                            <?php foreach ($niveles as $nivel): ?><option value="<?= esc($nivel, 'attr') ?>"><?= esc($nivel) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="f-validacion">Validación</label>
                        <select class="form-select" id="f-validacion" name="validacion">
                            <option value="">Todas</option>
                            <option value="pendiente">Pendiente de validación</option>
                            <option value="validado">Validado</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="f-q">Búsqueda</label>
                        <input class="form-control" id="f-q" name="q" type="search" placeholder="Folio, entidad, municipio o presidente">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="f-desde">Desde</label>
                        <input class="form-control" id="f-desde" name="desde" type="date">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="f-hasta">Hasta</label>
                        <input class="form-control" id="f-hasta" name="hasta" type="date">
                    </div>
                </div>
            </form>
        </div>
        <div id="admin-alert" class="alert d-none" role="status"></div>
        <div class="panel mb-4">
            <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                <h2 class="mb-0">Encuestas registradas</h2>
                <small id="list-count" class="text-muted"></small>
            </div>
            <div class="table-responsive mt-3">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Folio</th><th>Entidad</th><th>Municipio</th><th>Presidente municipal</th><th>Versión</th><th>Fecha</th><th>Puntos</th><th>Máximo</th><th>Porcentaje</th><th>Nivel</th><th>Validación</th><th>Acciones</th></tr></thead>
                    <tbody id="admin-rows"></tbody>
                </table>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="page-prev">Anterior</button>
                <span id="page-label" class="small"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="page-next">Siguiente</button>
            </div>
        </div>
        <div class="panel">
            <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                <div>
                    <h2 class="mb-1">Concentración territorial</h2>
                    <p class="text-muted mb-0">Cada agrupación conserva la versión del cuestionario.</p>
                </div>
                <div>
                    <label class="form-label" for="group-by">Agrupar por</label>
                    <select id="group-by" class="form-select">
                        <option value="estado">Entidad</option>
                        <option value="municipio" selected>Municipio</option>
                        <option value="componente">Componente</option>
                        <option value="version">Versión</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive mt-3">
                <table class="table align-middle">
                    <thead><tr><th>Versión</th><th>Entidad</th><th>Municipio</th><th>Componente</th><th>Encuestas consideradas</th><th>Puntos</th><th>Máximo</th><th>Porcentaje</th><th>Nivel</th></tr></thead>
                    <tbody id="territory-rows"></tbody>
                </table>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="territory-prev">Anterior</button>
                <span id="territory-page" class="small"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="territory-next">Siguiente</button>
            </div>
        </div>
    </main>
    <script src="<?= esc(base_url('assets/vendor/jquery/jquery.min.js'), 'attr') ?>"></script>
    <script src="<?= esc(base_url('assets/diagnostico/admin.js'), 'attr') ?>"></script>
</body>
</html>
