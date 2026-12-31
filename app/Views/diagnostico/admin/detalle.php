<?php
$v = static fn ($value) => esc((string) ($value ?? ''));
$etiquetasRespuesta = ['si' => 'Sí', 'parcial' => 'Parcialmente', 'no' => 'No', 'na' => 'No aplica'];
$grupos = [];
foreach ($justificaciones as $justificacion) {
    $clave = (string) $justificacion['componente'];
    if (!isset($grupos[$clave])) {
        $grupos[$clave] = [
            'nombre' => (string) $justificacion['nombre_componente'],
            'items' => [],
        ];
    }
    $grupos[$clave]['items'][] = $justificacion;
}
$totalJustificaciones = count($justificaciones);
$totalNoAplica = count(array_filter(
    $justificaciones,
    static fn ($item) => $item['respuesta'] === 'na'
));
$cantidadTexto = static fn (int $cantidad, string $singular, string $plural): string =>
    $cantidad === 1 ? '1 ' . $singular : $cantidad . ' ' . $plural;
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Folio <?= $v($encuesta['id']) ?> | Concentrado</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/vendor/bootstrap/css/bootstrap.min.css'), 'attr') ?>">
    <?= view('diagnostico/_estilo') ?>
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
        <a class="btn btn-link px-0 mb-3" href="<?= esc(site_url('diagnostico/admin'), 'attr') ?>">← Volver al concentrado</a>
        <?= view('diagnostico/admin/_nav', ['activo' => 'concentrado']) ?>
        <div class="mb-4">
            <div class="eyebrow text-muted">HOJA DE CONCENTRACIÓN DE RESULTADOS · CRITERIOS PROVISIONALES</div>
            <h1 class="page-title">Folio <?= $v($encuesta['id']) ?></h1>
            <p class="text-muted">Consulta de datos generales, resultados concentrados, observaciones documentales y validación administrativa.</p>
        </div>
        <?php if (session()->getFlashdata('ok')): ?><div class="alert alert-success" role="status"><?= esc(session()->getFlashdata('ok')) ?></div><?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?><div class="alert alert-danger" role="alert"><?= esc(session()->getFlashdata('error')) ?></div><?php endif; ?>

        <nav class="detail-nav panel mb-4" aria-label="Secciones del detalle">
            <a href="#datos-generales">1. Datos generales</a>
            <a href="#concentrado-resultados">2. Concentrado de resultados</a>
            <a href="#justificaciones-observaciones">3. Justificaciones y observaciones</a>
            <a href="#validacion-administrativa">4. Validación administrativa</a>
        </nav>

        <section id="datos-generales" class="panel mb-4">
            <h2>Datos generales</h2>
            <dl class="row review-summary mb-0">
                <dt class="col-md-4">Entidad</dt><dd class="col-md-8"><?= $v($encuesta['estado']) ?></dd>
                <dt class="col-md-4">Municipio</dt><dd class="col-md-8"><?= $v($encuesta['municipio']) ?></dd>
                <dt class="col-md-4">Presidente municipal</dt><dd class="col-md-8"><?= $v($encuesta['presidente_municipal']) ?></dd>
                <dt class="col-md-4">Población total</dt><dd class="col-md-8"><?= $v($encuesta['poblacion_total']) ?></dd>
                <dt class="col-md-4">Dependencia responsable</dt><dd class="col-md-8"><?= $v($encuesta['dependencia_responsable']) ?></dd>
                <dt class="col-md-4">Titular del área</dt><dd class="col-md-8"><?= $v($encuesta['titular_area']) ?></dd>
                <dt class="col-md-4">Juzgados / jueces</dt><dd class="col-md-8"><?= $v($encuesta['numero_juzgados']) ?> / <?= $v($encuesta['numero_jueces']) ?></dd>
                <dt class="col-md-4">Horario</dt><dd class="col-md-8"><?= $v($encuesta['horario_funcionamiento']) ?></dd>
                <dt class="col-md-4">Infracciones mensuales promedio</dt><dd class="col-md-8"><?= $v($encuesta['infracciones_mensuales']) ?></dd>
                <dt class="col-md-4">Conflictos mensuales promedio</dt><dd class="col-md-8"><?= $v($encuesta['conflictos_mensuales']) ?></dd>
                <dt class="col-md-4">Fecha de aplicación</dt><dd class="col-md-8"><?= $v($encuesta['fecha_aplicacion']) ?></dd>
                <dt class="col-md-4">Quien respondió</dt><dd class="col-md-8"><?= $v($encuesta['nombre_cargo']) ?></dd>
                <dt class="col-md-4">Correo electrónico de contacto</dt><dd class="col-md-8"><?= $v($encuesta['correo_contacto'] ?? null) ?></dd>
                <dt class="col-md-4">Número de contacto</dt><dd class="col-md-8"><?= $v($encuesta['telefono_contacto'] ?? null) ?></dd>
                <dt class="col-md-4">Versión</dt><dd class="col-md-8"><?= $v($encuesta['version']) ?></dd>
                <dt class="col-md-4">Fecha de registro (UTC)</dt><dd class="col-md-8"><?= $v($encuesta['fecha_registro']) ?></dd>
                <dt class="col-md-4">Encuestas consideradas</dt><dd class="col-md-8"><?= $v($cantidad) ?> en este folio</dd>
            </dl>
        </section>

        <section id="concentrado-resultados" class="panel mb-4">
            <h2>Concentrado de resultados</h2>
            <h3 class="h5">Resultados por componente</h3>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Componente</th><th>Preguntas</th><th>Aplicables</th><th>Puntos</th><th>Máximo</th><th>Porcentaje</th></tr></thead>
                    <tbody>
                        <?php foreach ($resultados as $r): $pct = \App\Libraries\DiagnosticoCalculo::porcentaje((int) $r['puntos'], (int) $r['maximo_aplicable']); ?>
                            <tr>
                                <td><?= $v($r['nombre_componente']) ?></td>
                                <td><?= $r['preguntas_total'] === null ? '—' : $v($r['preguntas_total']) ?></td>
                                <td><?= (int) $r['maximo_aplicable'] / 2 ?></td>
                                <td><?= $v($r['puntos']) ?></td>
                                <td><?= $v($r['maximo_aplicable']) ?></td>
                                <td class="min-w-140">
                                    <?php if ($pct === null): ?>Sin evaluación aplicable<?php else: ?><?= number_format($pct, 2) ?>%
                                        <div class="progress mt-1" role="progressbar" aria-label="Cumplimiento de <?= esc($r['nombre_componente'], 'attr') ?>" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th>Global</th><th></th><th></th><th><?= $v($encuesta['puntos']) ?></th><th><?= $v($encuesta['maximo_aplicable']) ?></th><th><?= $porcentaje === null ? 'Sin evaluación aplicable' : number_format($porcentaje, 2) . '%' ?></th></tr></tfoot>
                </table>
            </div>
            <p class="mb-0"><strong>Nivel provisional:</strong> <?= $v($nivel) ?></p>

            <h3 class="h5 mt-4">Sugerencias automáticas sujetas a validación</h3>
            <div class="row g-4">
                <div class="col-md-6">
                    <h4 class="h6">Principales fortalezas sugeridas</h4>
                    <?php if ($sugerencias['fortalezas']): ?>
                        <ul><?php foreach ($sugerencias['fortalezas'] as $nombre): ?><li><?= $v($nombre) ?></li><?php endforeach; ?></ul>
                    <?php else: ?>
                        <p class="text-muted">No hay componentes que superen el umbral de fortaleza.</p>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <h4 class="h6">Áreas prioritarias sugeridas</h4>
                    <?php if ($sugerencias['areas_mejora']): ?>
                        <ul><?php foreach ($sugerencias['areas_mejora'] as $nombre): ?><li><?= $v($nombre) ?></li><?php endforeach; ?></ul>
                    <?php else: ?>
                        <p class="text-muted">No hay componentes en el rango de mejora.</p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section id="justificaciones-observaciones" class="panel mb-4">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
                <div>
                    <h2>Justificaciones y observaciones</h2>
                    <p class="text-muted mb-0">Contenido original proporcionado por el aplicante. Es de solo lectura: no puede editarse ni eliminarse y no modifica las puntuaciones ni implica validación de evidencia.</p>
                </div>
                <a class="btn btn-outline-secondary btn-sm" href="<?= esc(site_url('diagnostico/admin/justificaciones?folio=' . (int) $encuesta['id']), 'attr') ?>">Consultar en el módulo administrativo</a>
            </div>
            <?php if (!$justificaciones): ?>
                <div class="empty-state" role="status">
                    <?php if ($moduloJustificaciones): ?>
                        <strong>Esta encuesta no tiene observaciones ni justificaciones registradas.</strong>
                        <p class="mb-0">Fue capturada con el módulo de observaciones habilitado y no se proporcionaron textos opcionales ni justificaciones de No aplica.</p>
                    <?php else: ?>
                        <strong>Encuesta histórica sin información documental disponible.</strong>
                        <p class="mb-0">Fue registrada antes de implementar el módulo de justificaciones y observaciones; no existen textos documentales históricos conservados.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="small text-muted"><?= count($grupos) ?> componentes con registros · <?= $cantidadTexto($totalJustificaciones, 'observación o justificación', 'observaciones o justificaciones') ?> · <?= $cantidadTexto($totalNoAplica, 'justificación de No aplica', 'justificaciones de No aplica') ?>.</p>
                <?php foreach ($grupos as $grupo): $justNoAplica = count(array_filter(
                    $grupo['items'],
                    static fn ($item) => $item['respuesta'] === 'na'
                )); ?>
                    <article class="component-observations mb-3">
                        <header class="component-observations-header">
                            <h3 class="h6 mb-0"><?= $v($grupo['nombre']) ?></h3>
                            <span class="small text-muted"><?= $cantidadTexto(count($grupo['items']), 'observación', 'observaciones') ?> · <?= $cantidadTexto($justNoAplica, 'justificación de No aplica', 'justificaciones de No aplica') ?></span>
                        </header>
                        <?php foreach ($grupo['items'] as $item): $claseRespuesta = in_array($item['respuesta'], ['si', 'parcial', 'no', 'na'], true) ? $item['respuesta'] : 'otro'; ?>
                            <div class="observation-item">
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <span class="response-badge response-<?= esc($claseRespuesta, 'attr') ?>"><?= $v($etiquetasRespuesta[$item['respuesta']] ?? $item['respuesta']) ?></span>
                                    <span class="small text-muted"><?= $v($item['pregunta_id']) ?></span>
                                </div>
                                <p class="observation-question mb-1"><?= $v($item['pregunta']) ?></p>
                                <div class="observation-text"><?= $v($item['justificacion']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section id="validacion-administrativa" class="panel">
            <h2>Validación administrativa</h2>
            <p class="small text-muted">La validación administrativa se conserva de forma independiente de las observaciones originales del aplicante. Revisar una justificación no modifica automáticamente puntos, máximos aplicables ni porcentajes, y su existencia no equivale a evidencia comprobada.</p>
            <p><strong>Estado:</strong> <?= $encuesta['estado_validacion'] === 'validado' ? 'Validado' : 'Pendiente de validación' ?><?php if ($encuesta['fecha_validacion']): ?> · <?= $v($encuesta['fecha_validacion']) ?><?php endif; ?></p>
            <form method="post" action="<?= esc(site_url('diagnostico/admin/validar/' . $encuesta['id']), 'attr') ?>">
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-12"><label class="form-label" for="fortalezas">Fortalezas validadas u observaciones</label><textarea class="form-control" name="fortalezas" id="fortalezas" maxlength="4000" rows="3"><?= $v($encuesta['fortalezas']) ?></textarea></div>
                    <div class="col-12"><label class="form-label" for="areas_mejora">Áreas de mejora validadas u observaciones</label><textarea class="form-control" name="areas_mejora" id="areas_mejora" maxlength="4000" rows="3"><?= $v($encuesta['areas_mejora']) ?></textarea></div>
                    <div class="col-12"><label class="form-label" for="observaciones_administrativas">Observaciones administrativas</label><textarea class="form-control" name="observaciones_administrativas" id="observaciones_administrativas" maxlength="4000" rows="3"><?= $v($encuesta['observaciones_administrativas']) ?></textarea></div>
                    <div class="col-md-7"><label class="form-label" for="responsable_validacion">Responsable de validación</label><input class="form-control" name="responsable_validacion" id="responsable_validacion" maxlength="200" value="<?= esc((string) ($encuesta['responsable_validacion'] ?? ''), 'attr') ?>"></div>
                </div>
                <div class="d-flex gap-2 flex-wrap mt-4">
                    <button class="btn btn-outline-secondary" type="submit" name="accion" value="guardar">Guardar observaciones</button>
                    <button class="btn btn-primary" type="submit" name="accion" value="validar" onclick="return confirm('¿Confirmas la validación de este concentrado?')">Confirmar validación</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
