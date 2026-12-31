<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Diagnóstico Municipal de Justicia Cívica</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/vendor/bootstrap/css/bootstrap.min.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(base_url('assets/diagnostico/estilo.css'), 'attr') ?>">
</head>

<body>
    <header class="topbar">
        <div class="container-xl d-flex justify-content-between align-items-center gap-3">
            <div>
                <div class="eyebrow">DIAGNÓSTICO MUNICIPAL</div>
                <div class="brand-title">Justicia Cívica</div>
            </div>
            <form method="post" action="<?= esc(site_url('diagnostico/salir'), 'attr') ?>"><?= csrf_field() ?><button class="btn btn-outline-light btn-sm">Cerrar sesión</button></form>
        </div>
    </header>
    <?= view('diagnostico/_logos') ?>
    <main class="container-xl py-5">
        <section class="panel mx-auto text-center" style="max-width:720px" role="status">
            <div class="eyebrow text-muted">INSTRUMENTO NO DISPONIBLE</div>
            <h1 class="page-title">Cuestionario temporalmente no disponible</h1>
            <p class="text-muted mb-4"><?= esc((string) ($mensaje ?? 'El instrumento se encuentra temporalmente no disponible. Contacta a la institución responsable.')) ?></p>
            <div class="notice text-start">
                <strong>Aviso institucional</strong>
                <p class="mb-0 mt-1">El cuestionario estará disponible nuevamente cuando la institución publique una versión vigente. No se perdió información de registros previos.</p>
            </div>
        </section>
    </main>
</body>

</html>
