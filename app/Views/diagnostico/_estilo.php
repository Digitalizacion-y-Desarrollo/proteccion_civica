<?php
$rutaEstilo = FCPATH . 'assets/diagnostico/estilo.css';
$versionEstilo = is_file($rutaEstilo) ? (string) filemtime($rutaEstilo) : '1';
?>
<link rel="stylesheet" href="<?= esc(base_url('assets/diagnostico/estilo.css') . '?v=' . rawurlencode($versionEstilo), 'attr') ?>">
