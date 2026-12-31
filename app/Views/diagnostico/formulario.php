<?php
$preview = $preview ?? false;
$municipiosUrl = $municipiosUrl ?? site_url('diagnostico/municipios');
$previewAcciones = $previewAcciones ?? '';
$versionRow = $versionRow ?? ['id' => 0, 'version' => $config['version'] ?? '', 'hash_configuracion' => ''];
$draftScope = $preview ? 'preview-' . (int) ($versionRow['id'] ?? 0) : (string) session()->get('diagnostico_draft_scope');
$tipoEtiqueta = strtoupper((string) ($config['tipo'] ?? 'provisional')) === 'OFICIAL' ? 'OFICIAL' : 'PROVISIONAL';
?>
<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Diagnóstico Municipal de Justicia Cívica</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/vendor/bootstrap/css/bootstrap.min.css'), 'attr') ?>">
    <?= view('diagnostico/_estilo') ?>
    <link rel="stylesheet" href="<?= esc(base_url('assets/diagnostico/indicadores.css'), 'attr') ?>">
</head>

<body>
    <header class="topbar">
        <div class="container-xl d-flex justify-content-between align-items-center gap-3">
            <div>
                <div class="eyebrow">DIAGNÓSTICO MUNICIPAL</div>
                <div class="brand-title">Justicia Cívica</div>
            </div>
            <?php if ($preview): ?>
                <a class="btn btn-outline-light btn-sm" href="<?= esc(site_url('diagnostico/admin/cuestionarios/editar/' . (int) ($versionRow['id'] ?? 0)), 'attr') ?>">Volver al editor</a>
            <?php else: ?>
                <form method="post" action="<?= esc(site_url('diagnostico/salir'), 'attr') ?>"><?= csrf_field() ?><button class="btn btn-outline-light btn-sm">Cerrar sesión</button></form>
            <?php endif; ?>
        </div>
    </header>
    <?= view('diagnostico/_logos') ?>
    <main class="container-xl py-4 py-lg-5">
        <?php if ($preview): ?>
            <div class="alert alert-warning" role="status"><strong>Vista previa administrativa.</strong> Estás revisando una versión del cuestionario sin publicar. La interacción es de prueba: no se guardan respuestas ni se crean encuestas y el envío está deshabilitado.</div>
        <?php endif; ?>
        <div class="mb-4">
            <div class="eyebrow text-muted">CUESTIONARIO <?= esc($tipoEtiqueta) ?> · <?= esc((string) ($config['nombre'] ?? '')) ?></div>
            <h1 class="page-title">Diagnóstico Municipal de Justicia Cívica</h1>
            <p class="text-muted mb-0">Completa los bloques de evaluación. Los resultados se concentran por municipio.</p>
        </div>
        <div id="aviso" class="alert d-none" role="alert" tabindex="-1"></div>
        <div class="row g-4" id="wizard">
            <aside class="col-lg-4 col-xl-3">
                <div class="sidebar">
                    <div class="d-flex justify-content-between align-items-center mb-2"><strong>Avance de captura</strong><span id="progress-label">0%</span></div>
                    <div class="progress mb-3" role="progressbar" aria-label="Preguntas respondidas" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width:0%"></div>
                    </div><small id="count-label" class="text-muted"></small>
                    <div class="draft-status"><small id="save-status" role="status">Sin cambios pendientes</small><button type="button" id="reset-survey">Reiniciar</button></div>
                    <nav id="steps" aria-label="Bloques del cuestionario" class="mt-4"><button type="button" class="step active" data-index="0"><span>01</span> Datos generales</button><?php foreach ($config['bloques'] as $i => $b): ?><button type="button" class="step" data-index="<?= $i + 1 ?>" disabled><span><?= str_pad((string)($i + 2), 2, '0', STR_PAD_LEFT) ?></span> <?= esc($b['titulo']) ?></button><?php endforeach; ?><button type="button" class="step" data-index="<?= count($config['bloques']) + 1 ?>" disabled><span><?= str_pad((string)(count($config['bloques']) + 2), 2, '0', STR_PAD_LEFT) ?></span> Revisión y envío</button></nav>
                </div>
            </aside>
            <div class="col-lg-8 col-xl-9">
                <form id="survey" action="<?= esc($preview ? '#' : site_url('diagnostico/guardar'), 'attr') ?>" method="post" novalidate data-municipios="<?= esc($municipiosUrl, 'attr') ?>" data-envio="<?= esc(site_url('diagnostico/envio'), 'attr') ?>" data-version="<?= esc((string) ($versionRow['version'] ?? $config['version'] ?? ''), 'attr') ?>" data-version-hash="<?= esc((string) ($versionRow['hash_configuracion'] ?? ''), 'attr') ?>" data-draft-scope="<?= esc($draftScope, 'attr') ?>" data-preview="<?= $preview ? '1' : '0' ?>" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>"><?= csrf_field() ?><input type="hidden" name="token" value="<?= esc($token, 'attr') ?>">
                    <section class="panel" data-step="0">
                        <div class="eyebrow text-muted">BLOQUE 01 · IDENTIFICACIÓN</div>
                        <h2>Datos generales</h2>
                        <p class="text-muted">Selecciona la entidad federativa y el municipio que se evalúa. Los campos con * son obligatorios.</p>
                        <div class="row g-3">
                            <div class="col-md-6"><label for="estado" class="form-label">Entidad federativa *</label><select name="estado" id="estado" class="form-select" required>
                                    <option value="">Selecciona una entidad</option><?php foreach ($estados as $code => $name): ?><option value="<?= esc((string)$code, 'attr') ?>"><?= esc($name) ?></option><?php endforeach; ?>
                                </select></div>
                            <div class="col-md-6"><label for="municipio" class="form-label">Municipio o alcaldía *</label><select name="municipio" id="municipio" class="form-select" required disabled>
                                    <option value="">Selecciona primero la entidad</option>
                                </select><button type="button" id="retry-geo" class="btn btn-link btn-sm d-none">Reintentar carga</button></div>
                        </div>
                        <div class="row g-3 mt-2">
                            <div class="col-md-6"><label for="poblacion_total" class="form-label">Población total</label><input type="number" class="form-control" name="poblacion_total" id="poblacion_total" min="0" max="999999999" step="1"></div>
                            <div class="col-md-6"><label for="presidente_municipal" class="form-label">Titular de Presidencia Municipal</label><input type="text" class="form-control" name="presidente_municipal" id="presidente_municipal" maxlength="200"></div>
                            <div class="col-md-6"><label for="dependencia_responsable" class="form-label">Dependencia responsable</label><input type="text" class="form-control" name="dependencia_responsable" id="dependencia_responsable" maxlength="250"></div>
                            <div class="col-md-6"><label for="titular_area" class="form-label">Titular del área</label><input type="text" class="form-control" name="titular_area" id="titular_area" maxlength="200"></div>
                            <div class="col-md-4"><label for="numero_juzgados" class="form-label">Número de juzgados</label><input type="number" class="form-control" name="numero_juzgados" id="numero_juzgados" min="0" max="999999999" step="1"></div>
                            <div class="col-md-4"><label for="numero_jueces" class="form-label">Número de jueces</label><input type="number" class="form-control" name="numero_jueces" id="numero_jueces" min="0" max="999999999" step="1"></div>
                            <div class="col-md-4"><label for="horario_funcionamiento" class="form-label">Horario de funcionamiento</label><input type="text" class="form-control" name="horario_funcionamiento" id="horario_funcionamiento" maxlength="250"></div>
                            <div class="col-md-6"><label for="infracciones_mensuales" class="form-label">Infracciones mensuales promedio</label><input type="number" class="form-control" name="infracciones_mensuales" id="infracciones_mensuales" min="0" max="999999999.99" step="0.01"></div>
                            <div class="col-md-6"><label for="conflictos_mensuales" class="form-label">Conflictos comunitarios mensuales promedio</label><input type="number" class="form-control" name="conflictos_mensuales" id="conflictos_mensuales" min="0" max="999999999.99" step="0.01"></div>
                            <div class="col-md-4"><label for="fecha_aplicacion" class="form-label">Fecha de aplicación</label><input type="date" class="form-control" name="fecha_aplicacion" id="fecha_aplicacion"></div>
                            <div class="col-md-8"><label for="nombre_cargo" class="form-label">Nombre y cargo de quien responde</label><input type="text" class="form-control" name="nombre_cargo" id="nombre_cargo" maxlength="300"></div>
                        </div>
                        <div class="indicadores-intro">
                            <div class="eyebrow text-muted">INFORMACIÓN DEL JUZGADO</div>
                            <h3 class="h5 mb-1">Infraestructura, personal y operación</h3>
                            <p class="text-muted mb-0" id="indicadores-ayuda">Completa todos los indicadores. Si no cuentan con algún recurso, espacio o personal, o no tienen registros, escribe <strong>0</strong> en el campo correspondiente.</p>
                        </div>
                        <?php
                        $gruposIndicadores = [
                            ['Infraestructura y espacios', 'Sedes, superficies y capacidad de atención.', ['sedes', 'superficie_total', 'superficie_justicia', 'salas_audiencia', 'salas_mediacion', 'espacios_atencion', 'capacidad_espera', 'capacidad_resguardo']],
                            ['Personal', 'Personas adscritas y funciones del juzgado.', ['personal_total', 'jueces_civicos', 'secretarios', 'facilitadores', 'medicos', 'psicologos_trabajadores', 'policias_procesales', 'administrativos']],
                            ['Equipamiento y presupuesto', 'Recursos disponibles para Justicia Cívica.', ['equipos_computo', 'camaras', 'presupuesto']],
                            ['Actividad y atención', 'Volumen de trabajo y tiempo de atención.', ['infracciones_promedio', 'conflictos_promedio', 'audiencias_promedio', 'mediaciones_anuales', 'tiempo_espera']],
                        ];
                        foreach ($gruposIndicadores as $grupo): ?>
                            <fieldset class="indicadores-grupo" aria-describedby="indicadores-ayuda">
                                <legend class="indicadores-leyenda"><?= esc($grupo[0]) ?></legend>
                                <p class="indicadores-descripcion"><?= esc($grupo[1]) ?></p>
                                <div class="indicadores-grid">
                                    <?php foreach ($grupo[2] as $clave): [$etiqueta, $unidad, $decimal] = \App\Config\DiagnosticoIndicadores::CAMPOS[$clave]; ?>
                                        <div class="indicador-campo">
                                            <label class="form-label" for="indicador-<?= esc($clave, 'attr') ?>"><?= esc($etiqueta) ?> <span aria-hidden="true">*</span></label>
                                            <div class="input-group"><input class="form-control" type="number" id="indicador-<?= esc($clave, 'attr') ?>" name="indicadores[<?= esc($clave, 'attr') ?>]" min="0" max="999999999" step="<?= $decimal ? '0.01' : '1' ?>" required aria-describedby="unidad-<?= esc($clave, 'attr') ?>"><span class="input-group-text" id="unidad-<?= esc($clave, 'attr') ?>"><?= esc($unidad) ?></span></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        <?php endforeach; ?>
                        <div class="notice mt-4"><strong>Antes de comenzar</strong>
                            <p class="mb-0 mt-1">Selecciona una respuesta por pregunta. No aplica requiere justificación obligatoria; en las demás respuestas la evidencia u observaciones es opcional. Las observaciones capturadas se conservan para respaldar el diagnóstico. <strong>No incluyas datos personales sensibles innecesarios.</strong> No cierres la página hasta recibir el folio.</p>
                        </div>
                    </section>
                    <?php $n = 0;
                    foreach ($config['bloques'] as $i => $b): ?><section class="panel d-none" data-step="<?= $i + 1 ?>" data-component="<?= esc($b['clave'], 'attr') ?>">
                            <div class="eyebrow text-muted">BLOQUE <?= str_pad((string)($i + 2), 2, '0', STR_PAD_LEFT) ?> · <?= count($b['preguntas']) ?> PREGUNTAS</div>
                            <h2><?= esc($b['titulo']) ?></h2>
                            <p class="text-muted">Selecciona la opción que corresponda a cada pregunta.</p>
                            <div class="scale-key"><span>Sí</span><span>Parcialmente</span><span>No</span><span>No aplica · requiere justificación</span></div><?php foreach ($b['preguntas'] as $p): $id = $p['id'];
                                                                                                                                                                                        $n++; ?><fieldset class="question" data-question="<?= esc($id, 'attr') ?>">
                                    <legend><span class="question-num"><?= $n ?>.</span> <?= esc($p['texto']) ?></legend>
                                    <div class="options"><?php foreach (['si' => 'Sí', 'parcial' => 'Parcialmente', 'no' => 'No', 'na' => 'No aplica'] as $value => $label): ?><label class="choice"><input type="radio" name="r[<?= esc($id, 'attr') ?>]" value="<?= $value ?>" required><span><?= $label ?></span></label><?php endforeach; ?></div>
                                    <div class="mt-3"><label class="form-label small observation-label" for="j-<?= esc($id, 'attr') ?>"><span class="observation-label-text">Evidencia u observaciones</span> <span class="observation-requirement text-muted">(opcional)</span></label><textarea class="form-control observation" id="j-<?= esc($id, 'attr') ?>" name="j[<?= esc($id, 'attr') ?>]" rows="2" maxlength="2000" placeholder="Describe evidencia u observaciones. No incluyas datos personales sensibles innecesarios."></textarea></div>
                                    <div class="invalid-feedback">Selecciona una respuesta y, si eliges No aplica, escribe la justificación obligatoria.</div>
                                </fieldset><?php endforeach; ?>
                        </section><?php endforeach; ?>
                    <section class="panel d-none" data-step="<?= count($config['bloques']) + 1 ?>">
                        <div class="eyebrow text-muted">ÚLTIMO PASO</div>
                        <h2>Revisión y envío</h2>
                        <p class="text-muted">Revisa tus datos y las respuestas antes de confirmar el envío.</p>
                        <dl class="row review-summary mb-3">
                            <dt class="col-sm-5">Entidad federativa</dt><dd class="col-sm-7" id="review-estado"></dd>
                            <dt class="col-sm-5">Municipio</dt><dd class="col-sm-7" id="review-municipio"></dd>
                            <dt class="col-sm-5">Presidente municipal</dt><dd class="col-sm-7" id="review-presidente"></dd>
                            <dt class="col-sm-5">Nombre y cargo de quien responde</dt><dd class="col-sm-7" id="review-responsable"></dd>
                            <dt class="col-sm-5">Preguntas totales</dt><dd class="col-sm-7" id="review-total"></dd>
                            <dt class="col-sm-5">Respondidas</dt><dd class="col-sm-7" id="review-answered"></dd>
                            <dt class="col-sm-5">Pendientes</dt><dd class="col-sm-7" id="review-pending"></dd>
                            <dt class="col-sm-5">Bloques completos</dt><dd class="col-sm-7" id="review-complete"></dd>
                            <dt class="col-sm-5">Avance de captura</dt><dd class="col-sm-7" id="review-progress"></dd>
                        </dl>
                        <h3 class="h6">Estado por bloque</h3>
                        <div id="review-blocks" class="review-blocks"></div>
                        <div class="notice mt-4">Al enviar, las respuestas quedarán registradas y no podrán modificarse desde este formulario. Las observaciones y justificaciones capturadas se conservarán de forma permanente para consulta administrativa. <strong>No incluyas datos personales sensibles innecesarios.</strong></div>
                    </section>
                    <div class="actions"><button class="btn btn-outline-secondary" type="button" id="back" disabled>Anterior</button><span id="step-label" class="text-muted small"></span><button class="btn btn-primary" type="button" id="next">Continuar</button><button class="btn btn-primary d-none" type="submit" id="send" disabled>Enviar encuesta</button></div>
                </form>
            </div>
        </div>
        <section id="done" class="panel d-none text-center mx-auto" style="max-width:680px">
            <div class="success-mark" aria-hidden="true">✓</div>
            <h2>¡Cuestionario registrado exitosamente!</h2>
            <p>Gracias por participar en el Diagnóstico Municipal de Justicia Cívica.</p>
            <div class="notice mb-4 text-start"><div><strong>Folio:</strong> <span id="folio"></span></div><div><strong>Entidad federativa:</strong> <span id="done-estado"></span></div><div><strong>Municipio:</strong> <span id="done-municipio"></span></div><div><strong>Fecha de registro (UTC):</strong> <span id="done-fecha"></span></div></div>
            <div class="d-flex justify-content-center flex-wrap gap-2"><form method="post" action="<?= esc(site_url('diagnostico/salir'), 'attr') ?>"><?= csrf_field() ?><button class="btn btn-outline-secondary" type="submit">Finalizar y cerrar sesión</button></form><a id="new-survey" class="btn btn-primary" href="<?= esc(site_url('diagnostico/formulario'), 'attr') ?>">Registrar otra encuesta</a></div>
        </section>
    </main>
    <footer class="container-xl py-4 small text-muted">Instrumento <?= esc(strtolower($tipoEtiqueta)) ?> · Versión <?= esc((string) ($versionRow['version'] ?? $config['version'] ?? '')) ?> · Hash <?= esc(substr((string) ($versionRow['hash_configuracion'] ?? ''), 0, 12)) ?></footer>
    <script src="<?= esc(base_url('assets/vendor/jquery/jquery.min.js'), 'attr') ?>"></script>
    <script src="<?= esc(base_url('assets/diagnostico/formulario.js'), 'attr') ?>"></script>
</body>

</html>
