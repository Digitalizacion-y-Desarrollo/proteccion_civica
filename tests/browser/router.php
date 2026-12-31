<?php
declare(strict_types=1);

$public = dirname(__DIR__, 2) . '/public';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/' && is_file($public . $path)) return false;

$database = getenv('BROWSER_TEST_DB');
$origin = getenv('BROWSER_TEST_ORIGIN');
if ($database === false || $origin === false || !is_file($database)) {
    http_response_code(503);
    exit('Entorno de pruebas de navegador no configurado.');
}

$_SERVER['CI_ENVIRONMENT'] = 'development';
$_ENV['CI_ENVIRONMENT'] = 'development';
$_ENV['app.baseURL'] = $origin . '/';
$_ENV['database.default.DBDriver'] = 'SQLite3';
$_ENV['database.default.database'] = $database;
$_ENV['database.default.DBPrefix'] = '';
$_ENV['diagnostico.usuario'] = 'aplicante_navegador';
$_ENV['diagnostico.passwordHash'] = password_hash((string) getenv('BROWSER_TEST_APP_PASSWORD'), PASSWORD_DEFAULT);
$_ENV['diagnostico.adminUsuario'] = 'admin_navegador';
$_ENV['diagnostico.adminPasswordHash'] = password_hash((string) getenv('BROWSER_TEST_ADMIN_PASSWORD'), PASSWORD_DEFAULT);
$_ENV['session.cookieName'] = 'ci_browser_test_session';
$_ENV['session.savePath'] = dirname($database);

require $public . '/index.php';
