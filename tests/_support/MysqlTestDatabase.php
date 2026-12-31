<?php

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Database\MySQLi\Connection as MySQLiConnection;
use Config\Database;
use Config\Migrations;

/**
 * Utilidades y protecciones para la integración real con MySQL.
 *
 * La base de pruebas tiene un nombre fijo y sólo puede abrirse dentro del
 * entorno PHPUnit (testing). Cualquier intento de apuntar a la base de
 * desarrollo/producción se rechaza antes de ejecutar SQL.
 */
final class MysqlTestDatabase
{
    public const GROUP    = 'testsMysql';
    public const DATABASE = 'diagnostico_justicia_civica_testing';

    /** @var list<string> */
    private const FORBIDDEN_DATABASES = [
        'formulario_proteccion',
        'diagnostico_justicia_civica',
        'mysql',
        'information_schema',
        'performance_schema',
        'sys',
    ];

    public static function assertSafeSettings(array $settings): void
    {
        if (ENVIRONMENT !== 'testing') {
            throw new RuntimeException('Las pruebas MySQL sólo pueden ejecutarse en el entorno testing.');
        }

        $database = $settings['database'] ?? null;
        if (! is_string($database) || $database !== self::DATABASE) {
            throw new RuntimeException(
                'La conexión ' . self::GROUP . ' debe apuntar exclusivamente a ' . self::DATABASE . '.'
            );
        }

        if (in_array(strtolower($database), self::FORBIDDEN_DATABASES, true)) {
            throw new RuntimeException('Base de datos prohibida para pruebas: ' . $database);
        }

        if (($settings['DBDriver'] ?? null) !== 'MySQLi') {
            throw new RuntimeException('La conexión ' . self::GROUP . ' debe usar el driver MySQLi.');
        }

        if (($settings['DBPrefix'] ?? '') !== '') {
            throw new RuntimeException('La conexión ' . self::GROUP . ' no debe usar prefijo de tablas.');
        }

        $dbConfig = config(Database::class);
        $defaultDatabase = $dbConfig->default['database'] ?? null;
        if (is_string($defaultDatabase) && $defaultDatabase !== '' && $defaultDatabase === $database) {
            throw new RuntimeException('La base de pruebas no puede ser la misma que la base por defecto.');
        }
    }

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        $dbConfig = config(Database::class);
        $settings = $dbConfig->{self::GROUP} ?? null;

        if (! is_array($settings)) {
            throw new RuntimeException('No existe la conexión de pruebas ' . self::GROUP . '.');
        }

        self::assertSafeSettings($settings);

        return $settings;
    }

    public static function ensureDatabaseExists(): void
    {
        $settings = self::settings();

        try {
            $mysqli = new mysqli(
                (string) $settings['hostname'],
                (string) $settings['username'],
                (string) $settings['password'],
                '',
                (int) ($settings['port'] ?? 3306)
            );
            $mysqli->set_charset('utf8mb4');
            $sql = 'CREATE DATABASE IF NOT EXISTS `' . self::DATABASE . '` '
                . 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
            if (! $mysqli->query($sql)) {
                throw new RuntimeException('No se pudo crear la base de pruebas MySQL: ' . $mysqli->error);
            }
            $mysqli->close();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'No se pudo preparar la base de pruebas MySQL. Verifica database.testsMysql.* en .env.',
                0,
                $e
            );
        }
    }

    public static function connection(bool $shared = true): BaseConnection
    {
        self::ensureDatabaseExists();
        $db = Database::connect(self::GROUP, $shared);
        self::assertIsolatedMysql($db);

        return $db;
    }

    public static function assertIsolatedMysql(BaseConnection $db): void
    {
        if (ENVIRONMENT !== 'testing') {
            throw new RuntimeException('Las pruebas de escritura MySQL requieren ENVIRONMENT=testing.');
        }

        if (! $db instanceof MySQLiConnection) {
            throw new RuntimeException('La prueba requiere una conexión MySQLi.');
        }

        if ($db->getDatabase() !== self::DATABASE) {
            throw new RuntimeException(
                'Conexión MySQL no aislada. Se esperaba ' . self::DATABASE . ' y se obtuvo ' . $db->getDatabase()
            );
        }

        $row = $db->query('SELECT DATABASE() AS db')->getRowArray();
        if (($row['db'] ?? null) !== self::DATABASE) {
            throw new RuntimeException('La sesión MySQL no está conectada a la base de pruebas.');
        }
    }

    public static function dropSchema(BaseConnection $db): void
    {
        self::assertIsolatedMysql($db);

        $db->query('DROP VIEW IF EXISTS diagnostico_concentrado_global');
        $db->query('DROP VIEW IF EXISTS diagnostico_concentrado');
        $db->query('DROP TABLE IF EXISTS diagnostico_justificaciones');
        $db->query('DROP TABLE IF EXISTS diagnostico_capturas');
        $db->query('DROP TABLE IF EXISTS diagnostico_resultados');
        $db->query('DROP TABLE IF EXISTS diagnostico_encuestas');
        $db->query('DROP TABLE IF EXISTS diagnostico_versiones');
        $db->query('DROP TABLE IF EXISTS migrations');
        $db->resetDataCache();
    }

    public static function migrateFresh(): BaseConnection
    {
        $db = self::connection();
        self::dropSchema($db);

        $config          = new Migrations();
        $config->enabled = true;

        $runner = new MigrationRunner($config, self::GROUP);
        $runner->setNamespace('App');
        $runner->setSilent(false);
        $result = $runner->latest(self::GROUP);

        if ($result === false) {
            throw new RuntimeException('Falló la ejecución de migraciones en ' . self::DATABASE);
        }

        self::assertIsolatedMysql($db);

        return $db;
    }

    /**
     * Redirige la conexión 'tests' (usada por db_connect() durante PHPUnit)
     * hacia MySQL sólo mientras dura la prueba actual.
     *
     * @return array<string, mixed> Configuración previa de tests (SQLite)
     */
    public static function swapTestsConnectionToMysql(): array
    {
        $dbConfig = config(Database::class);
        $settings = self::settings();

        $previous = $dbConfig->tests;
        self::clearSharedConnection('tests');
        $dbConfig->tests = $settings;
        self::assertSafeSettings($dbConfig->tests);

        return $previous;
    }

    /** @param array<string, mixed> $previous */
    public static function restoreTestsConnection(array $previous): void
    {
        self::clearSharedConnection('tests');
        $dbConfig = config(Database::class);
        $dbConfig->tests = $previous;
    }

    public static function clearSharedConnection(string $group): void
    {
        $property = new ReflectionProperty(DatabaseConfig::class, 'instances');
        $property->setAccessible(true);
        $instances = $property->getValue();

        if (isset($instances[$group])) {
            try {
                $instances[$group]->close();
            } catch (Throwable) {
                // La conexión pudo haberse cerrado por un fallo previo.
            }
            unset($instances[$group]);
            $property->setValue(null, $instances);
        }
    }
}
