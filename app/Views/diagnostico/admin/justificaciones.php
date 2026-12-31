<?php
$filtros = $filtros ?? [];
$valorFiltro = static fn (string $clave): string => (string) ($filtros[$clave] ?? '');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Justificaciones y observaciones | Justicia Cívica</title>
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
        <?= view('diagnostico/admin/_nav', ['activo' => 'justificaciones']) ?>
        <div class="mb-4">
            <div class="eyebrow text-muted">MEMORIA DOCUMENTAL DEL DIAGNÓSTICO</div>
            <h1 class="page-title">Justificaciones y observaciones</h1>
            <p class="text-muted">Consulta de las evidencias, observaciones y justificaciones originales capturadas por los aplicantes. La información es de solo lectura y no modifica los resultados.</p>
        </div>

        <div class="row g-3 mb-4" id="justificaciones-indicadores" aria-live="polite">
            <div class="col-6 col-lg">
                <div class="panel metric-card h-100">
                    <span class="metric-label">Total de observaciones</span>
                    <strong class="metric-value" id="ind-total-observaciones">—</strong>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="panel metric-card h-100">
                    <span class="metric-label">Total de justificaciones No aplica</span>
                    <strong class="metric-value" id="ind-total-na">—</strong>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="panel metric-card h-100">
                    <span class="metric-label">Observaciones de Sí</span>
                    <strong class="metric-value" id="ind-total-si">—</strong>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="panel metric-card h-100">
                    <span class="metric-label">Observaciones de Parcialmente</span>
                    <strong class="metric-value" id="ind-total-parcial">—</strong>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="panel metric-card h-100">
                    <span class="metric-label">Observaciones de No</span>
                    <strong class="metric-value" id="ind-total-no">—</strong>
                </div>
            </div>
        </div>

        <div class="panel mb-4">
            <h2>Filtros</h2>
            <form id="justificaciones-filters"
                  data-datos="<?= esc(site_url('diagnostico/admin/justificaciones/datos'), 'attr') ?>"
                  data-municipios="<?= esc(site_url('diagnostico/admin/municipios'), 'attr') ?>">
                <div class="row g-3">
                    <div class="col-md-4 col-xl-3">
                        <label class="form-label" for="jf-estado">Entidad federativa</label>
                        <select class="form-select" id="jf-estado" name="estado">
                            <option value="">Todas</option>
                            <?php foreach ($estados as $clave => $nombre): ?>
                                <option value="<?= esc((string) $clave, 'attr') ?>"<?= $valorFiltro('estado') === (string) $clave ? ' selected' : '' ?>><?= esc($nombre) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-3">
                        <label class="form-label" for="jf-municipio">Municipio</label>
                        <select class="form-select" id="jf-municipio" name="municipio"<?= $valorFiltro('estado') === '' ? ' disabled' : '' ?>>
                            <option value="">Todos</option>
                            <?php foreach ($municipios as $clave => $nombre): ?>
                                <option value="<?= esc((string) $clave, 'attr') ?>"<?= $valorFiltro('municipio') === (string) $clave ? ' selected' : '' ?>><?= esc($nombre) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="jf-folio">Folio</label>
                        <input class="form-control" id="jf-folio" name="folio" type="number" min="1" step="1" inputmode="numeric" value="<?= esc($valorFiltro('folio'), 'attr') ?>" placeholder="Ej. 12">
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="jf-version">Versión</label>
                        <select class="form-select" id="jf-version" name="version">
                            <option value="">Todas</option>
                            <?php foreach ($versiones as $version): ?>
                                <option value="<?= esc((string) $version, 'attr') ?>"<?= $valorFiltro('version') === (string) $version ? ' selected' : '' ?>><?= esc((string) $version) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="jf-componente">Componente</label>
                        <select class="form-select" id="jf-componente" name="componente">
                            <option value="">Todos</option>
                            <?php foreach ($componentes as $componente): ?>
                                <option value="<?= esc((string) $componente['componente'], 'attr') ?>"<?= $valorFiltro('componente') === (string) $componente['componente'] ? ' selected' : '' ?>><?= esc((string) $componente['nombre_componente']) ?> (<?= esc((string) $componente['componente']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="jf-respuesta">Tipo de respuesta</label>
                        <select class="form-select" id="jf-respuesta" name="respuesta">
                            <option value="">Todas</option>
                            <?php foreach ($respuestas as $clave => $etiqueta): ?>
                                <option value="<?= esc((string) $clave, 'attr') ?>"<?= $valorFiltro('respuesta') === (string) $clave ? ' selected' : '' ?>><?= esc($etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-3">
                        <label class="form-label" for="jf-desde">Desde</label>
                        <input class="form-control" id="jf-desde" name="desde" type="date" value="<?= esc($valorFiltro('desde'), 'attr') ?>">
                    </div>
                    <div class="col-md-4 col-xl-3">
                        <label class="form-label" for="jf-hasta">Hasta</label>
                        <input class="form-control" id="jf-hasta" name="hasta" type="date" value="<?= esc($valorFiltro('hasta'), 'attr') ?>">
                    </div>
                    <div class="col-md-8 col-xl-6">
                        <label class="form-label" for="jf-q">Texto contenido en la observación</label>
                        <input class="form-control" id="jf-q" name="q" type="search" maxlength="100" value="<?= esc($valorFiltro('q'), 'attr') ?>" placeholder="Buscar por texto en la observación o justificación">
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap mt-3">
                    <button class="btn btn-outline-secondary btn-sm" type="button" id="justificaciones-clear">Limpiar filtros</button>
                </div>
            </form>
        </div>

        <div id="justificaciones-alert" class="alert d-none" role="status"></div>

        <div class="panel">
            <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
                <h2 class="mb-0">Observaciones registradas</h2>
                <small id="justificaciones-count" class="text-muted"></small>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle observaciones-table">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Entidad</th>
                            <th>Municipio</th>
                            <th>Presidente municipal</th>
                            <th>Versión</th>
                            <th>Fecha de registro</th>
                            <th>Componente</th>
                            <th>Pregunta original</th>
                            <th>Respuesta</th>
                            <th>Observación o justificación</th>
                        </tr>
                    </thead>
                    <tbody id="justificaciones-rows"></tbody>
                </table>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="justificaciones-prev">Anterior</button>
                <span id="justificaciones-page" class="small"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="justificaciones-next">Siguiente</button>
            </div>
        </div>
    </main>
    <script src="<?= esc(base_url('assets/vendor/jquery/jquery.min.js'), 'attr') ?>"></script>
    <script src="<?= esc(base_url('assets/diagnostico/justificaciones.js'), 'attr') ?>"></script>
</body>
</html>
