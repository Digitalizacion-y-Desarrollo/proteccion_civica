<?php
$urls = $urls ?? [];
$indicadores = $indicadores ?? ['total' => 0, 'publicada' => 0, 'borradores' => 0, 'archivadas' => 0];
$attr = static fn ($valor): string => esc((string) $valor, 'attr');
$e = static fn ($valor): string => esc((string) $valor);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="<?= $attr(csrf_hash()) ?>">
    <title>Cuestionarios | Justicia Cívica</title>
    <link rel="stylesheet" href="<?= $attr(base_url('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= $attr(base_url('assets/diagnostico/estilo.css')) ?>">
</head>
<body>
    <header class="topbar">
        <div class="container-xl d-flex justify-content-between align-items-center gap-3">
            <div>
                <div class="eyebrow">ADMINISTRACIÓN</div>
                <div class="brand-title">Justicia Cívica</div>
            </div>
            <form method="post" action="<?= $attr(site_url('diagnostico/admin/salir')) ?>"><?= csrf_field() ?><button class="btn btn-outline-light btn-sm">Cerrar sesión</button></form>
        </div>
    </header>
    <?= view('diagnostico/_logos') ?>
    <main class="container-xl py-4 py-lg-5">
        <?= view('diagnostico/admin/_nav', ['activo' => 'cuestionarios']) ?>
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4">
            <div>
                <div class="eyebrow text-muted">CUESTIONARIOS Y VERSIONES</div>
                <h1 class="page-title">Cuestionarios</h1>
                <p class="text-muted mb-0">Administra versiones del diagnóstico, su publicación, archivado e histórico sin modificar encuestas ya registradas.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-primary" id="btn-abrir-crear">Nueva versión</button>
                <button type="button" class="btn btn-outline-secondary" id="btn-abrir-importar">Importar JSON</button>
                <a class="btn btn-outline-secondary" href="<?= $attr($urls['ejemplo'] ?? '#') ?>">Descargar ejemplo</a>
            </div>
        </div>
        <?php if (session()->getFlashdata('ok')): ?><div class="alert alert-success" role="status"><?= $e(session()->getFlashdata('ok')) ?></div><?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?><div class="alert alert-danger" role="alert"><?= $e(session()->getFlashdata('error')) ?></div><?php endif; ?>

        <div id="cuestionarios-app"
             data-datos="<?= $attr($urls['datos'] ?? '') ?>"
             data-crear="<?= $attr($urls['crear'] ?? '') ?>"
             data-editar="<?= $attr($urls['editar'] ?? '') ?>"
             data-duplicar="<?= $attr($urls['duplicar'] ?? '') ?>"
             data-eliminar="<?= $attr($urls['eliminar'] ?? '') ?>"
             data-publicar="<?= $attr($urls['publicar'] ?? '') ?>"
             data-archivar="<?= $attr($urls['archivar'] ?? '') ?>"
             data-vista-previa="<?= $attr($urls['vistaPrevia'] ?? '') ?>"
             data-exportar="<?= $attr($urls['exportar'] ?? '') ?>"
             data-importar-previsualizar="<?= $attr($urls['importarPrevisualizar'] ?? '') ?>"
             data-importar="<?= $attr($urls['importar'] ?? '') ?>"
             data-importar-inicial="<?= $attr($urls['importarInicial'] ?? '') ?>"
             data-vincular="<?= $attr($urls['vincular'] ?? '') ?>"
             data-max-bytes="<?= (int) ($maxBytesImportacion ?? 2097152) ?>">
            <div class="row g-3 mb-4" aria-label="Indicadores de versiones">
                <div class="col-6 col-lg-3"><div class="panel metric-card"><span class="metric-label">Total de versiones</span><strong class="metric-value" id="ind-total"><?= (int) ($indicadores['total'] ?? 0) ?></strong></div></div>
                <div class="col-6 col-lg-3"><div class="panel metric-card"><span class="metric-label">Versión publicada actual</span><strong class="metric-value" id="ind-publicada"><?= (int) ($indicadores['publicada'] ?? 0) ?></strong></div></div>
                <div class="col-6 col-lg-3"><div class="panel metric-card"><span class="metric-label">Borradores</span><strong class="metric-value" id="ind-borradores"><?= (int) ($indicadores['borradores'] ?? 0) ?></strong></div></div>
                <div class="col-6 col-lg-3"><div class="panel metric-card"><span class="metric-label">Versiones archivadas</span><strong class="metric-value" id="ind-archivadas"><?= (int) ($indicadores['archivadas'] ?? 0) ?></strong></div></div>
            </div>

            <section class="panel mb-4" aria-labelledby="filtros-titulo">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
                    <h2 class="mb-0" id="filtros-titulo">Filtros</h2>
                    <div class="d-flex gap-2 flex-wrap">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-importar-inicial">Importar JSON actual</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-vincular-historicas">Vincular encuestas históricas</button>
                    </div>
                </div>
                <form id="cuestionarios-filtros" class="row g-3" novalidate>
                    <div class="col-md-4 col-xl-3">
                        <label class="form-label" for="cf-nombre">Nombre</label>
                        <input class="form-control" id="cf-nombre" name="nombre" type="search" maxlength="150" placeholder="Nombre del cuestionario">
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="cf-version">Versión</label>
                        <input class="form-control" id="cf-version" name="version" type="search" maxlength="100" placeholder="Identificador de versión">
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="cf-tipo">Tipo</label>
                        <select class="form-select" id="cf-tipo" name="tipo">
                            <option value="">Todos</option>
                            <option value="provisional">Provisional</option>
                            <option value="oficial">Oficial</option>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="cf-estado">Estado</label>
                        <select class="form-select" id="cf-estado" name="estado">
                            <option value="">Todos</option>
                            <option value="borrador">Borrador</option>
                            <option value="publicado">Publicado</option>
                            <option value="archivado">Archivado</option>
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-3">
                        <label class="form-label" for="cf-q">Búsqueda</label>
                        <input class="form-control" id="cf-q" name="q" type="search" maxlength="100" placeholder="Nombre, versión o descripción">
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <label class="form-label" for="cf-desde">Creada desde</label>
                        <input class="form-control" id="cf-desde" name="desde" type="date">
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <label class="form-label" for="cf-hasta">Creada hasta</label>
                        <input class="form-control" id="cf-hasta" name="hasta" type="date">
                    </div>
                    <div class="col-12 d-flex gap-2 flex-wrap align-items-end">
                        <button class="btn btn-outline-secondary btn-sm" type="button" id="btn-limpiar-filtros">Limpiar filtros</button>
                    </div>
                </form>
            </section>

            <div id="cuestionarios-alert" class="alert d-none" role="status"></div>

            <section class="panel" aria-labelledby="lista-titulo">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
                    <h2 class="mb-0" id="lista-titulo">Versiones del cuestionario</h2>
                    <small id="cuestionarios-count" class="text-muted"></small>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle cuestionarios-table">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Versión</th>
                                <th>Tipo</th>
                                <th>Estado</th>
                                <th>Componentes</th>
                                <th>Preguntas</th>
                                <th>Encuestas</th>
                                <th>Creación (UTC)</th>
                                <th>Publicación / Archivado (UTC)</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="cuestionarios-rows"></tbody>
                    </table>
                </div>
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="cuestionarios-prev">Anterior</button>
                    <span id="cuestionarios-page" class="small"></span>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="cuestionarios-next">Siguiente</button>
                </div>
            </section>
        </div>
    </main>

    <!-- Crear versión -->
    <div class="modal fade" id="modal-crear" tabindex="-1" aria-labelledby="modal-crear-titulo" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form class="modal-content" id="form-crear" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="modal-crear-titulo">Nueva versión en borrador</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">La nueva versión se crea siempre como borrador. No se publica automáticamente ni afecta a la versión vigente o encuestas registradas.</p>
                    <div id="crear-error" class="alert alert-danger d-none" role="alert"></div>
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label" for="crear-nombre">Nombre del cuestionario *</label>
                            <input class="form-control" id="crear-nombre" name="nombre" type="text" maxlength="150" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="crear-version">Identificador de versión *</label>
                            <input class="form-control" id="crear-version" name="version" type="text" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" required placeholder="ej. oficial-2027">
                            <div class="form-text">Letras, números, punto, guion y guion bajo; debe ser único.</div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="crear-tipo">Tipo de cuestionario *</label>
                            <select class="form-select" id="crear-tipo" name="tipo" required>
                                <option value="provisional" selected>Provisional</option>
                                <option value="oficial">Oficial</option>
                            </select>
                            <div class="form-text">El tipo oficial es una decisión explícita.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="crear-descripcion">Descripción</label>
                            <textarea class="form-control" id="crear-descripcion" name="descripcion" rows="3" maxlength="2000"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="crear-guardar">Crear borrador</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Importar JSON -->
    <div class="modal fade" id="modal-importar" tabindex="-1" aria-labelledby="modal-importar-titulo" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="modal-importar-titulo">Importar cuestionario desde JSON</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">Se creará únicamente un borrador. No se publica ni se sobrescribe una versión existente. Solo se leen componentes, preguntas, identificadores y reglas; encuestas, resultados, credenciales o datos personales incluidos en el archivo se ignoran.</p>
                    <div id="importar-error" class="alert alert-danger d-none" role="alert"></div>
                    <div class="mb-3">
                        <label class="form-label" for="importar-archivo">Archivo JSON (UTF-8, máximo <?= number_format(((int) ($maxBytesImportacion ?? 2097152)) / 1024, 0) ?> KB)</label>
                        <input class="form-control" id="importar-archivo" type="file" accept=".json,application/json">
                    </div>
                    <div class="row g-3 d-none" id="importar-datos">
                        <div class="col-md-7">
                            <label class="form-label" for="importar-nombre">Nombre para el borrador</label>
                            <input class="form-control" id="importar-nombre" type="text" maxlength="150">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="importar-version">Identificador de versión</label>
                            <input class="form-control" id="importar-version" type="text" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._-]*">
                        </div>
                    </div>
                    <div id="importar-colision" class="alert alert-warning d-none mt-3" role="status"></div>
                    <div id="importar-preview" class="mt-3"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-outline-secondary" id="btn-previsualizar">Previsualizar</button>
                    <button type="button" class="btn btn-primary" id="btn-importar" disabled>Importar como borrador</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Duplicar -->
    <div class="modal fade" id="modal-duplicar" tabindex="-1" aria-labelledby="modal-duplicar-titulo" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="form-duplicar" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="modal-duplicar-titulo">Duplicar versión</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted" id="duplicar-info">Se creará un borrador con la misma configuración, reglas e identificadores. No se copian encuestas, resultados ni justificaciones.</p>
                    <div id="duplicar-error" class="alert alert-danger d-none" role="alert"></div>
                    <div class="mb-3">
                        <label class="form-label" for="duplicar-versione">Nuevo identificador de versión</label>
                        <input class="form-control" id="duplicar-versione" type="text" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="duplicar-nombre">Nombre de la copia</label>
                        <input class="form-control" id="duplicar-nombre" type="text" maxlength="150">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="duplicar-guardar">Duplicar como borrador</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Confirmación de acciones -->
    <div class="modal fade" id="modal-confirmar" tabindex="-1" aria-labelledby="confirmar-titulo" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="confirmar-titulo">Confirmar acción</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="confirmar-error" class="alert alert-danger d-none" role="alert"></div>
                    <div id="confirmar-texto"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="confirmar-accion">Confirmar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Resultado de operaciones (vinculación / importación inicial) -->
    <div class="modal fade" id="modal-resultado" tabindex="-1" aria-labelledby="resultado-titulo" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="resultado-titulo">Resultado</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body" id="resultado-contenido"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= $attr(base_url('assets/vendor/jquery/jquery.min.js')) ?>"></script>
    <script src="<?= $attr(base_url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
    <script src="<?= $attr(base_url('assets/diagnostico/cuestionarios-admin.js')) ?>"></script>
</body>
</html>
