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
    $routes->post('validar/(:num)', 'DiagnosticoAdmin::validar/$1', ['filter'=>'csrf']);
    $routes->get('territorio', 'DiagnosticoAdmin::territorio');
    $routes->post('salir', 'DiagnosticoAdmin::salir', ['filter'=>'csrf']);
});
