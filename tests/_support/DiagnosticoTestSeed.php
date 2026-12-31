<?php

use App\Libraries\DiagnosticoConfig;
use CodeIgniter\Database\BaseConnection;

/**
 * Siembra versiones y referencias de captura para las pruebas funcionales.
 * Sólo debe usarse con las bases aisladas de pruebas (SQLite :memory: o MySQL testing).
 */
final class DiagnosticoTestSeed
{
    /**
     * Configuración JSON base con el identificador de versión histórica usado por las pruebas.
     *
     * @return array<string, mixed>
     */
    public static function configuracion(): array
    {
        $raw = (string) file_get_contents(APPPATH . 'Config/diagnostico_preguntas.json');
        $config = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $config['version'] = ($config['version'] ?? 'cuestionario') . '-' . substr(hash('sha256', $raw), 0, 12);

        return $config;
    }

    /**
     * Configuración normalizada equivalente a la importación inicial.
     *
     * @return array<string, mixed>
     */
    public static function normalizada(?string $version = null, ?string $nombre = null, ?string $tipo = null): array
    {
        $config = self::configuracion();

        return DiagnosticoConfig::normalizar(
            ['bloques' => $config['bloques'] ?? []],
            DiagnosticoConfig::criteriosActuales(),
            null,
            [
                'version' => $version ?? (string) $config['version'],
                'nombre' => $nombre ?? 'Diagnóstico Municipal de Justicia Cívica',
                'descripcion' => 'Cuestionario de prueba.',
                'tipo' => $tipo ?? 'provisional',
            ]
        );
    }

    /**
     * Crea las tablas mínimas de versiones y capturas en SQLite de pruebas.
     */
    public static function crearTablas(BaseConnection $db): void
    {
        if ($db->DBDriver !== 'SQLite3') {
            return;
        }
        $versiones = $db->prefixTable('diagnostico_versiones');
        $capturas = $db->prefixTable('diagnostico_capturas');
        $db->query("CREATE TABLE IF NOT EXISTS {$versiones} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nombre TEXT NOT NULL,
            version TEXT UNIQUE,
            descripcion TEXT,
            tipo TEXT NOT NULL DEFAULT 'provisional',
            estado TEXT NOT NULL DEFAULT 'borrador',
            configuracion TEXT NOT NULL,
            hash_configuracion TEXT NOT NULL,
            version_origen_id INTEGER,
            fecha_publicacion TEXT,
            fecha_archivado TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )");
        $db->query("CREATE TABLE IF NOT EXISTS {$capturas} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            token TEXT NOT NULL UNIQUE,
            version_id INTEGER NOT NULL,
            version TEXT NOT NULL,
            hash_configuracion TEXT NOT NULL,
            emitida_en TEXT NOT NULL,
            expira_en TEXT NOT NULL,
            encuesta_id INTEGER
        )");
    }

    /**
     * Inserta (si falta) una versión publicada con la configuración base.
     *
     * @return array<string, mixed> fila de la versión
     */
    public static function versionPublicada(BaseConnection $db, ?string $version = null, ?string $estado = 'publicado'): array
    {
        self::crearTablas($db);
        $config = self::normalizada($version);
        $hash = DiagnosticoConfig::hash($config);
        $existente = $db->table('diagnostico_versiones')->where('hash_configuracion', $hash)->get()->getRowArray();
        if ($existente) {
            return $existente;
        }
        $ahora = date('Y-m-d H:i:s');
        $db->table('diagnostico_versiones')->insert([
            'nombre' => (string) $config['nombre'],
            'version' => (string) $config['version'],
            'descripcion' => (string) $config['descripcion'],
            'tipo' => (string) $config['tipo'],
            'estado' => (string) $estado,
            'configuracion' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'hash_configuracion' => $hash,
            'version_origen_id' => null,
            'fecha_publicacion' => $estado === 'publicado' ? $ahora : null,
            'fecha_archivado' => null,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
        $id = (int) $db->insertID();

        return $db->table('diagnostico_versiones')->where('id', $id)->get()->getRowArray() ?? [];
    }

    /**
     * Registra una referencia de captura vigente para el token indicado.
     *
     * @return array<string, mixed>
     */
    public static function captura(BaseConnection $db, string $token, ?array $versionRow = null): array
    {
        $versionRow ??= self::versionPublicada($db);
        $existente = $db->table('diagnostico_capturas')->where('token', $token)->get()->getRowArray();
        $ahora = date('Y-m-d H:i:s');
        $expira = date('Y-m-d H:i:s', time() + 3600);
        if ($existente) {
            $db->table('diagnostico_capturas')->where('token', $token)->update([
                'version_id' => (int) $versionRow['id'],
                'version' => (string) $versionRow['version'],
                'hash_configuracion' => (string) $versionRow['hash_configuracion'],
                'emitida_en' => $ahora,
                'expira_en' => $expira,
                'encuesta_id' => null,
            ]);
        } else {
            $db->table('diagnostico_capturas')->insert([
                'token' => $token,
                'version_id' => (int) $versionRow['id'],
                'version' => (string) $versionRow['version'],
                'hash_configuracion' => (string) $versionRow['hash_configuracion'],
                'emitida_en' => $ahora,
                'expira_en' => $expira,
                'encuesta_id' => null,
            ]);
        }

        return $db->table('diagnostico_capturas')->where('token', $token)->get()->getRowArray() ?? [];
    }

    /**
     * Crea las tablas mínimas del formulario público en SQLite para pruebas de vista.
     */
    public static function crearEsquemaFormulario(BaseConnection $db): void
    {
        if ($db->DBDriver !== 'SQLite3') {
            return;
        }
        self::crearTablas($db);
        $encuestas = $db->prefixTable('diagnostico_encuestas');
        $resultados = $db->prefixTable('diagnostico_resultados');
        $justificaciones = $db->prefixTable('diagnostico_justificaciones');
        $db->query("CREATE TABLE IF NOT EXISTS {$encuestas} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            token TEXT NOT NULL UNIQUE,
            version TEXT NOT NULL,
            version_id INTEGER,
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
            estado_validacion TEXT NOT NULL DEFAULT 'pendiente',
            observaciones_administrativas TEXT,
            modulo_justificaciones INTEGER NOT NULL DEFAULT 0
        )");
        $db->query("CREATE TABLE IF NOT EXISTS {$resultados} (
            encuesta_id INTEGER NOT NULL, componente TEXT NOT NULL,
            nombre_componente TEXT NOT NULL, puntos INTEGER NOT NULL,
            maximo_aplicable INTEGER NOT NULL, preguntas_total INTEGER,
            PRIMARY KEY (encuesta_id, componente)
        )");
        $db->query("CREATE TABLE IF NOT EXISTS {$justificaciones} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            encuesta_id INTEGER NOT NULL,
            componente TEXT NOT NULL,
            nombre_componente TEXT NOT NULL,
            pregunta_id TEXT NOT NULL,
            pregunta TEXT NOT NULL,
            respuesta TEXT NOT NULL,
            justificacion TEXT NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE (encuesta_id, componente, pregunta_id)
        )");
    }

    public static function borrarEsquemaFormulario(BaseConnection $db): void
    {
        if ($db->DBDriver !== 'SQLite3') {
            return;
        }
        foreach ([
            'diagnostico_justificaciones',
            'diagnostico_resultados',
            'diagnostico_capturas',
            'diagnostico_encuestas',
            'diagnostico_versiones',
        ] as $tabla) {
            $db->query('DROP TABLE IF EXISTS ' . $db->prefixTable($tabla));
        }
    }
}
