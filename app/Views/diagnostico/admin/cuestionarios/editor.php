<?php
$attr = static fn ($valor): string => esc((string) $valor, 'attr');
$e = static fn ($valor): string => esc((string) $valor);
$estados = [
    'borrador' => 'Borrador',
    'publicado' => 'Publicado',
    'archivado' => 'Archivado',
];
$estado = (string) $version['estado'];
$payload = [
    'id' => (int) $version['id'],
    'estado' => $estado,
    'editable' => (bool) $editable,
    'hash_configuracion' => (string) $version['hash_configuracion'],
    'updated_at' => (string) $version['updated_at'],
    'config' => $config,
    'limites' => $limites,
    'urls' => $urls,
];
$json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="<?= $attr(csrf_hash()) ?>">
    <title><?= $e($version['nombre'] ?: 'Cuestionario') ?> · <?= $e($version['version'] ?? 'sin versión') ?> | Cuestionarios</title>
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
        <a class="btn btn-link px-0 mb-2" href="<?= $attr($urls['lista'] ?? site_url('diagnostico/admin/cuestionarios')) ?>">← Volver a cuestionarios</a>
        <?php if (session()->getFlashdata('ok')): ?><div class="alert alert-success" role="status"><?= $e(session()->getFlashdata('ok')) ?></div><?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?><div class="alert alert-danger" role="alert"><?= $e(session()->getFlashdata('error')) ?></div><?php endif; ?>

        <div id="editor-app"
             data-id="<?= (int) $version['id'] ?>"
             data-editable="<?= $editable ? '1' : '0' ?>"
             data-estado="<?= $attr($estado) ?>"
             data-guardar="<?= $attr($urls['guardar'] ?? '') ?>"
             data-publicar="<?= $attr($urls['publicar'] ?? '') ?>"
             data-archivar="<?= $attr($urls['archivar'] ?? '') ?>"
             data-duplicar="<?= $attr($urls['duplicar'] ?? '') ?>"
             data-eliminar="<?= $attr($urls['eliminar'] ?? '') ?>"
             data-vista-previa="<?= $attr($urls['vistaPrevia'] ?? '') ?>"
             data-exportar="<?= $attr($urls['exportar'] ?? '') ?>"
             data-lista="<?= $attr($urls['lista'] ?? '') ?>">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
                <div>
                    <div class="eyebrow text-muted">EDITOR DE CUESTIONARIO</div>
                    <h1 class="page-title mb-1"><?= $e($version['nombre'] ?: 'Cuestionario sin nombre') ?></h1>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="badge-estado badge-<?= $attr($estado) ?>" id="editor-estado"><?= $e($estados[$estado] ?? $estado) ?></span>
                        <span class="text-muted small">Versión <strong id="editor-version-etiqueta"><?= $e($version['version'] ?? 'Sin identificador') ?></strong></span>
                        <span class="text-muted small">Tipo: <?= $e(ucfirst((string) ($version['tipo'] ?? ''))) ?></span>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap editor-acciones">
                    <?php if ($editable): ?>
                        <button type="button" class="btn btn-primary" id="btn-guardar">Guardar cambios</button>
                    <?php endif; ?>
                    <a class="btn btn-outline-secondary" id="btn-vista-previa" target="_blank" rel="noopener" href="<?= $attr($urls['vistaPrevia'] ?? '#') ?>">Vista previa</a>
                    <a class="btn btn-outline-secondary" href="<?= $attr($urls['exportar'] ?? '#') ?>">Exportar JSON</a>
                    <button type="button" class="btn btn-outline-secondary" id="btn-duplicar">Duplicar</button>
                    <?php if ($editable): ?>
                        <button type="button" class="btn btn-primary" id="btn-publicar">Publicar</button>
                        <button type="button" class="btn btn-outline-danger" id="btn-eliminar">Eliminar borrador</button>
                    <?php elseif ($estado === 'publicado'): ?>
                        <button type="button" class="btn btn-outline-danger" id="btn-archivar">Archivar versión</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (! $editable): ?>
                <div class="alert alert-info" role="status">Esta versión está <strong><?= $e(strtolower($estados[$estado] ?? $estado)) ?></strong> y es inmutable. Puedes consultarla, previsualizarla, exportarla o duplicarla como nuevo borrador; no puede editarse ni eliminarse.</div>
            <?php endif; ?>
            <?php if ($version['version_origen_id']): ?>
                <p class="small text-muted">Origen: versión <a href="<?= $attr(site_url('diagnostico/admin/cuestionarios/editar/' . (int) $version['version_origen_id'])) ?>">#<?= (int) $version['version_origen_id'] ?></a></p>
            <?php endif; ?>

            <div id="editor-status" class="alert alert-secondary py-2" role="status" aria-live="polite">Cargando editor…</div>
            <div id="editor-errores" class="alert alert-danger d-none" role="alert" tabindex="-1"></div>

            <section class="panel mb-4" aria-labelledby="datos-cuestionario-titulo">
                <h2 class="h5 mb-3" id="datos-cuestionario-titulo">Datos de la versión</h2>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="meta-nombre">Nombre del cuestionario</label>
                        <input class="form-control" id="meta-nombre" type="text" maxlength="<?= (int) $limites['maxLongitudNombre'] ?>" value="<?= $attr($version['nombre']) ?>"<?= $editable ? '' : ' disabled' ?>>
                        <div class="field-error" data-error-for="nombre"></div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="meta-version">Identificador de versión</label>
                        <input class="form-control" id="meta-version" type="text" maxlength="<?= (int) $limites['maxLongitudVersion'] ?>" value="<?= $attr($version['version'] ?? '') ?>"<?= $editable ? '' : ' disabled' ?>>
                        <div class="field-error" data-error-for="version"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="meta-tipo">Tipo de cuestionario</label>
                        <select class="form-select" id="meta-tipo"<?= $editable ? '' : ' disabled' ?>>
                            <option value=""<?= (string) ($version['tipo'] ?? '') === '' ? ' selected' : '' ?>>Sin definir</option>
                            <option value="provisional"<?= (string) ($version['tipo'] ?? '') === 'provisional' ? ' selected' : '' ?>>Provisional</option>
                            <option value="oficial"<?= (string) ($version['tipo'] ?? '') === 'oficial' ? ' selected' : '' ?>>Oficial</option>
                        </select>
                        <div class="form-text">El tipo oficial es una decisión explícita.</div>
                        <div class="field-error" data-error-for="tipo"></div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="meta-descripcion">Descripción</label>
                        <textarea class="form-control" id="meta-descripcion" rows="2" maxlength="<?= (int) $limites['maxLongitudDescripcion'] ?>"<?= $editable ? '' : ' disabled' ?>><?= $e($version['descripcion']) ?></textarea>
                        <div class="field-error" data-error-for="descripcion"></div>
                    </div>
                </div>
                <p class="small text-muted mb-0 mt-3">Las reglas de evaluación y puntuación (escala Sí 2 / Parcialmente 1 / No 0, exclusión de No aplica y niveles) son inmutables y las conserva la versión; el editor no permite modificarlas.</p>
            </section>

            <div class="row g-4 editor-layout">
                <aside class="col-lg-4 col-xl-3">
                    <div class="panel editor-sidebar">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                            <h2 class="h6 mb-0">Componentes</h2>
                            <?php if ($editable): ?><button type="button" class="btn btn-primary btn-sm" id="btn-agregar-componente">Agregar</button><?php endif; ?>
                        </div>
                        <label class="form-label small" for="editor-buscar">Buscar componente o pregunta</label>
                        <input class="form-control form-control-sm mb-3" id="editor-buscar" type="search" placeholder="Buscar…">
                        <p class="small text-muted">Arrastra para reordenar o usa los botones de subir/bajar. Con teclado, enfoca un elemento y pulsa Alt+↑ o Alt+↓.</p>
                        <ul id="editor-componentes" class="editor-componentes" aria-label="Componentes del cuestionario"></ul>
                        <div id="editor-sin-componentes" class="empty-state small d-none">Aún no hay componentes.<?= $editable ? ' Usa “Agregar” para crear el primero.' : '' ?></div>
                    </div>
                </aside>
                <div class="col-lg-8 col-xl-9">
                    <div class="panel" id="editor-panel-componente">
                        <div id="editor-componente-vacio" class="empty-state">
                            <strong>Selecciona un componente</strong>
                            <p class="mb-0">Elige un componente del menú lateral o agrega uno nuevo para editar sus preguntas.</p>
                        </div>
                        <div id="editor-componente-contenido" class="d-none">
                            <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-3">
                                <div>
                                    <div class="eyebrow text-muted">COMPONENTE <span id="editor-componente-numero">1</span></div>
                                    <h2 class="h4 mb-0" id="editor-componente-titulo">Componente</h2>
                                </div>
                                <div class="d-flex gap-2 flex-wrap">
                                    <?php if ($editable): ?>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-componente-subir">Subir</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-componente-bajar">Bajar</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-componente-duplicar">Duplicar</button>
                                        <button type="button" class="btn btn-outline-danger btn-sm" id="btn-componente-eliminar">Eliminar</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-5">
                                    <label class="form-label" for="componente-clave">Identificador del componente</label>
                                    <input class="form-control" id="componente-clave" type="text" maxlength="<?= (int) $limites['maxLongitudClaveComponente'] ?>"<?= $editable ? '' : ' disabled' ?>>
                                    <div class="field-error" data-error-for="componente.clave"></div>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label" for="componente-titulo">Título del componente</label>
                                    <input class="form-control" id="componente-titulo" type="text" maxlength="<?= (int) $limites['maxLongitudTituloComponente'] ?>"<?= $editable ? '' : ' disabled' ?>>
                                    <div class="field-error" data-error-for="componente.titulo"></div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                                <h3 class="h6 mb-0">Preguntas del componente</h3>
                                <div class="d-flex gap-2 align-items-center">
                                    <?php if ($editable): ?><button type="button" class="btn btn-primary btn-sm" id="btn-agregar-pregunta">Agregar pregunta</button><?php endif; ?>
                                </div>
                            </div>
                            <div id="editor-preguntas" class="editor-preguntas"></div>
                            <div id="editor-sin-preguntas" class="empty-state small d-none">Este componente no tiene preguntas visibles.<?= $editable ? ' Agrega una nueva o ajusta la búsqueda.' : '' ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Confirmar publicación / archivado / eliminación -->
    <div class="modal fade" id="modal-editor-confirmar" tabindex="-1" aria-labelledby="editor-confirmar-titulo" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="editor-confirmar-titulo">Confirmar acción</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="editor-confirmar-error" class="alert alert-danger d-none" role="alert"></div>
                    <div id="editor-confirmar-texto"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="editor-confirmar-accion">Confirmar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Duplicar -->
    <div class="modal fade" id="modal-editor-duplicar" tabindex="-1" aria-labelledby="editor-duplicar-titulo" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="form-editor-duplicar" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="editor-duplicar-titulo">Duplicar versión</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">Se creará un borrador con la configuración, reglas e identificadores actuales. No se copian encuestas, resultados ni justificaciones.</p>
                    <div id="editor-duplicar-error" class="alert alert-danger d-none" role="alert"></div>
                    <div class="mb-3">
                        <label class="form-label" for="editor-duplicar-version">Nuevo identificador de versión</label>
                        <input class="form-control" id="editor-duplicar-version" type="text" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="editor-duplicar-nombre">Nombre de la copia</label>
                        <input class="form-control" id="editor-duplicar-nombre" type="text" maxlength="150">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Duplicar como borrador</button>
                </div>
            </form>
        </div>
    </div>

    <script type="application/json" id="editor-data"><?= $json ?></script>
    <script src="<?= $attr(base_url('assets/vendor/jquery/jquery.min.js')) ?>"></script>
    <script src="<?= $attr(base_url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
    <script src="<?= $attr(base_url('assets/diagnostico/cuestionario-editor.js')) ?>"></script>
</body>
</html>
