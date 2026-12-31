<?php
declare(strict_types=1);

$path = $argv[1] ?? '';
if ($path === '' || file_exists($path)) {
    fwrite(STDERR, "La base de pruebas debe tener una ruta nueva.\n");
    exit(1);
}
$db = new SQLite3($path);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('CREATE TABLE diagnostico_encuestas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    token TEXT NOT NULL UNIQUE,
    version TEXT NOT NULL,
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
    observaciones_administrativas TEXT
)');
$db->exec('CREATE TABLE diagnostico_resultados (
    encuesta_id INTEGER NOT NULL, componente TEXT NOT NULL,
    nombre_componente TEXT NOT NULL, puntos INTEGER NOT NULL,
    maximo_aplicable INTEGER NOT NULL, preguntas_total INTEGER,
    PRIMARY KEY (encuesta_id, componente),
    FOREIGN KEY (encuesta_id) REFERENCES diagnostico_encuestas(id) ON DELETE CASCADE
)');
$db->close();
