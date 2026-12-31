<?php
// Agregar require APPPATH . 'Config/DiagnosticoRoutes.php'; al final de app/Config/Routes.php.
$routes->get('diagnostico', 'Diagnostico::index');
$routes->post('diagnostico/login', 'Diagnostico::login', ['filter'=>'csrf']);
$routes->get('diagnostico/formulario', 'Diagnostico::formulario');
$routes->get('diagnostico/municipios/(:segment)', 'Diagnostico::municipios/$1');
$routes->get('diagnostico/envio/(:segment)', 'Diagnostico::estadoEnvio/$1');
$routes->post('diagnostico/guardar', 'Diagnostico::guardar', ['filter'=>'csrf']);
$routes->post('diagnostico/salir', 'Diagnostico::salir', ['filter'=>'csrf']);
$routes->get('diagnostico/admin/login', 'DiagnosticoAdmin::loginForm');
$routes->post('diagnostico/admin/login', 'DiagnosticoAdmin::login', ['filter'=>'csrf']);
$routes->group('diagnostico/admin', ['filter'=>'diagnosticoAdmin'], static function ($routes) {
    $routes->get('', 'DiagnosticoAdmin::index');
    $routes->get('datos', 'DiagnosticoAdmin::datos');
    $routes->get('municipios/(:segment)', 'DiagnosticoAdmin::municipios/$1');
    $routes->get('detalle/(:num)', 'DiagnosticoAdmin::detalle/$1');
    $routes->get('justificaciones', 'DiagnosticoAdmin::justificaciones');
    $routes->get('justificaciones/datos', 'DiagnosticoAdmin::justificacionesDatos');
    $routes->post('validar/(:num)', 'DiagnosticoAdmin::validar/$1', ['filter'=>'csrf']);
    $routes->get('territorio', 'DiagnosticoAdmin::territorio');
    $routes->get('estadisticas', 'DiagnosticoAdminEstadisticas::index');
    $routes->get('estadisticas/datos', 'DiagnosticoAdminEstadisticas::datos');
    $routes->post('salir', 'DiagnosticoAdmin::salir', ['filter'=>'csrf']);

    // Módulo de cuestionarios y control de versiones.
    $routes->get('cuestionarios', 'DiagnosticoAdminCuestionarios::index');
    $routes->get('cuestionarios/datos', 'DiagnosticoAdminCuestionarios::datos');
    $routes->post('cuestionarios/crear', 'DiagnosticoAdminCuestionarios::crear', ['filter'=>'csrf']);
    $routes->get('cuestionarios/editar/(:num)', 'DiagnosticoAdminCuestionarios::editar/$1');
    $routes->post('cuestionarios/guardar/(:num)', 'DiagnosticoAdminCuestionarios::guardar/$1', ['filter'=>'csrf']);
    $routes->post('cuestionarios/duplicar/(:num)', 'DiagnosticoAdminCuestionarios::duplicar/$1', ['filter'=>'csrf']);
    $routes->post('cuestionarios/eliminar/(:num)', 'DiagnosticoAdminCuestionarios::eliminar/$1', ['filter'=>'csrf']);
    $routes->post('cuestionarios/publicar/(:num)', 'DiagnosticoAdminCuestionarios::publicar/$1', ['filter'=>'csrf']);
    $routes->post('cuestionarios/archivar/(:num)', 'DiagnosticoAdminCuestionarios::archivar/$1', ['filter'=>'csrf']);
    $routes->get('cuestionarios/vista-previa/(:num)', 'DiagnosticoAdminCuestionarios::vistaPrevia/$1');
    $routes->get('cuestionarios/exportar/(:num)', 'DiagnosticoAdminCuestionarios::exportar/$1');
    $routes->get('cuestionarios/ejemplo', 'DiagnosticoAdminCuestionarios::ejemplo');
    $routes->post('cuestionarios/importar/previsualizar', 'DiagnosticoAdminCuestionarios::importarPrevisualizar', ['filter'=>'csrf']);
    $routes->post('cuestionarios/importar/inicial', 'DiagnosticoAdminCuestionarios::importarInicial', ['filter'=>'csrf']);
    $routes->post('cuestionarios/importar', 'DiagnosticoAdminCuestionarios::importar', ['filter'=>'csrf']);
    $routes->post('cuestionarios/vincular', 'DiagnosticoAdminCuestionarios::vincular', ['filter'=>'csrf']);
});
