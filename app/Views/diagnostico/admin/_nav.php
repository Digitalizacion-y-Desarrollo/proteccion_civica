<?php $activo = $activo ?? ''; ?>
<nav class="admin-nav mb-4" aria-label="Menú administrativo">
    <a class="admin-nav-link<?= $activo === 'concentrado' ? ' active' : '' ?>" href="<?= esc(site_url('diagnostico/admin'), 'attr') ?>"<?= $activo === 'concentrado' ? ' aria-current="page"' : '' ?>>Concentración de resultados</a>
    <a class="admin-nav-link<?= $activo === 'estadisticas' ? ' active' : '' ?>" href="<?= esc(site_url('diagnostico/admin/estadisticas'), 'attr') ?>"<?= $activo === 'estadisticas' ? ' aria-current="page"' : '' ?>>Estadísticas</a>
    <a class="admin-nav-link<?= $activo === 'justificaciones' ? ' active' : '' ?>" href="<?= esc(site_url('diagnostico/admin/justificaciones'), 'attr') ?>"<?= $activo === 'justificaciones' ? ' aria-current="page"' : '' ?>>Justificaciones y observaciones</a>
    <a class="admin-nav-link<?= $activo === 'cuestionarios' ? ' active' : '' ?>" href="<?= esc(site_url('diagnostico/admin/cuestionarios'), 'attr') ?>"<?= $activo === 'cuestionarios' ? ' aria-current="page"' : '' ?>>Cuestionarios</a>
</nav>
