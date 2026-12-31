<?php
declare(strict_types=1);

$path = $argv[1] ?? '';
if ($path === '' || file_exists($path)) {
    fwrite(STDERR, "La base de pruebas debe tener una ruta nueva.\n");
    exit(1);
}
$db = new SQLite3($path);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('CREATE TABLE diagnostico_versiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, version TEXT UNIQUE,
    descripcion TEXT, tipo TEXT NOT NULL, estado TEXT NOT NULL, configuracion TEXT NOT NULL,
    hash_configuracion TEXT NOT NULL, version_origen_id INTEGER,
    fecha_publicacion TEXT, fecha_archivado TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
    FOREIGN KEY (version_origen_id) REFERENCES diagnostico_versiones(id)
)');
$db->exec("CREATE UNIQUE INDEX unica_publicada ON diagnostico_versiones(estado) WHERE estado = 'publicado'");
$db->exec('CREATE TABLE diagnostico_encuestas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    token TEXT NOT NULL UNIQUE,
    version TEXT NOT NULL,
    version_id INTEGER REFERENCES diagnostico_versiones(id),
    cve_estado TEXT NOT NULL, estado TEXT NOT NULL,
    cve_municipio TEXT NOT NULL, municipio TEXT NOT NULL,
    puntos INTEGER NOT NULL, maximo_aplicable INTEGER NOT NULL,
    fortalezas TEXT, areas_mejora TEXT,
    responsable_validacion TEXT, fecha_validacion TEXT,
    fecha_registro TEXT NOT NULL,
    poblacion_total INTEGER, presidente_municipal TEXT,
    dependencia_responsable TEXT, titular_area TEXT,
    numero_juzgados INTEGER, numero_jueces INTEGER,
    horario_funcionamiento TEXT, infracciones_mensuales TEXT,
    conflictos_mensuales TEXT, fecha_aplicacion TEXT, nombre_cargo TEXT,
    estado_validacion TEXT NOT NULL DEFAULT "pendiente",
    observaciones_administrativas TEXT,
    modulo_justificaciones INTEGER NOT NULL DEFAULT 0
)');
$db->exec('CREATE TABLE diagnostico_capturas (
    id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT NOT NULL UNIQUE,
    version_id INTEGER NOT NULL REFERENCES diagnostico_versiones(id), version TEXT NOT NULL,
    hash_configuracion TEXT NOT NULL, emitida_en TEXT NOT NULL, expira_en TEXT NOT NULL,
    encuesta_id INTEGER REFERENCES diagnostico_encuestas(id)
)');
$db->exec('CREATE TABLE diagnostico_resultados (
    encuesta_id INTEGER NOT NULL, componente TEXT NOT NULL,
    nombre_componente TEXT NOT NULL, puntos INTEGER NOT NULL,
    maximo_aplicable INTEGER NOT NULL, preguntas_total INTEGER,
    PRIMARY KEY (encuesta_id, componente),
    FOREIGN KEY (encuesta_id) REFERENCES diagnostico_encuestas(id) ON DELETE CASCADE
)');
$db->exec('CREATE TABLE diagnostico_justificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    encuesta_id INTEGER NOT NULL,
    componente TEXT NOT NULL,
    nombre_componente TEXT NOT NULL,
    pregunta_id TEXT NOT NULL,
    pregunta TEXT NOT NULL,
    respuesta TEXT NOT NULL,
    justificacion TEXT NOT NULL,
    created_at TEXT NOT NULL,
    UNIQUE (encuesta_id, componente, pregunta_id),
    FOREIGN KEY (encuesta_id) REFERENCES diagnostico_encuestas(id) ON DELETE CASCADE
)');
$db->exec('CREATE INDEX idx_justificaciones_encuesta ON diagnostico_justificaciones (encuesta_id)');
$db->exec('CREATE INDEX idx_justificaciones_respuesta ON diagnostico_justificaciones (respuesta)');
$db->exec('CREATE INDEX idx_justificaciones_componente ON diagnostico_justificaciones (componente)');
require dirname(__DIR__, 2) . '/app/Config/DiagnosticoCriterios.php';
require dirname(__DIR__, 2) . '/app/Libraries/DiagnosticoConfig.php';
$raw = file_get_contents(dirname(__DIR__, 2) . '/app/Config/diagnostico_preguntas.json');
$original = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
$config = \App\Libraries\DiagnosticoConfig::normalizar(
    ['bloques' => $original['bloques'], 'identificadores' => $original['identificadores'] ?? []],
    \App\Libraries\DiagnosticoConfig::criteriosActuales(),
    null,
    [
        'version' => ($original['version'] ?? 'cuestionario') . '-' . substr(hash('sha256', $raw), 0, 12),
        'nombre' => $original['nombre'] ?? 'Diagnóstico Municipal de Justicia Cívica',
        'descripcion' => $original['descripcion'] ?? 'Cuestionario base importado desde la configuración JSON histórica.',
        'tipo' => $original['tipo'] ?? 'provisional',
    ]
);
$statement = $db->prepare('INSERT INTO diagnostico_versiones
    (nombre, version, descripcion, tipo, estado, configuracion, hash_configuracion, fecha_publicacion, created_at, updated_at)
    VALUES (:nombre, :version, :descripcion, :tipo, :estado, :configuracion, :hash, :fecha, :fecha, :fecha)');
foreach (['nombre', 'version', 'descripcion', 'tipo'] as $key) $statement->bindValue(':' . $key, $config[$key], SQLITE3_TEXT);
$statement->bindValue(':estado', 'publicado', SQLITE3_TEXT);
$statement->bindValue(':configuracion', json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), SQLITE3_TEXT);
$statement->bindValue(':hash', \App\Libraries\DiagnosticoConfig::hash($config), SQLITE3_TEXT);
$statement->bindValue(':fecha', date('Y-m-d H:i:s'), SQLITE3_TEXT);
$statement->execute();
$db->close();
