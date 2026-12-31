<?php

use CodeIgniter\Test\CIUnitTestCase;

require_once __DIR__ . '/../_support/DatabaseGuard.php';
require_once __DIR__ . '/../_support/MysqlTestDatabase.php';

final class MysqlDatabaseGuardTest extends CIUnitTestCase
{
    public function testPhpUnitMantieneSqliteEnMemoriaYConfiguraMySqlDePruebas(): void
    {
        $config = config(\Config\Database::class);

        $this->assertSame('tests', $config->defaultGroup);
        $this->assertSame('SQLite3', $config->tests['DBDriver']);
        $this->assertSame(':memory:', $config->tests['database']);

        $sqlite = db_connect();
        DatabaseGuard::assertIsolated($sqlite);
        $this->assertInstanceOf(\CodeIgniter\Database\SQLite3\Connection::class, $sqlite);

        $mysql = MysqlTestDatabase::settings();
        $this->assertSame('diagnostico_justicia_civica_testing', $mysql['database']);
        $this->assertSame('MySQLi', $mysql['DBDriver']);
        $this->assertSame('utf8mb4', $mysql['charset']);
        $this->assertSame('', $mysql['DBPrefix']);
    }

    public function testGuardRechazaBasesDeDesarrolloProduccionYConfiguracionesInvalidas(): void
    {
        $valid = MysqlTestDatabase::settings();
        MysqlTestDatabase::assertSafeSettings($valid);

        foreach ([
            'formulario_proteccion',
            'diagnostico_justicia_civica',
            'mysql',
            'information_schema',
            'performance_schema',
            'sys',
            'produccion',
            'diagnostico_justicia_civica_testing_dev',
            'diagnostico_justicia_civica_testing ',
            '',
        ] as $database) {
            try {
                MysqlTestDatabase::assertSafeSettings(array_merge($valid, ['database' => $database]));
                $this->fail('Se aceptó una base prohibida o inválida: ' . $database);
            } catch (RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }

        try {
            MysqlTestDatabase::assertSafeSettings(array_merge($valid, ['DBDriver' => 'SQLite3']));
            $this->fail('Se aceptó un driver distinto de MySQLi.');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        try {
            MysqlTestDatabase::assertSafeSettings(array_merge($valid, ['DBPrefix' => 'db_']));
            $this->fail('Se aceptó un prefijo de tablas no permitido.');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $withoutDatabase = $valid;
        unset($withoutDatabase['database']);
        try {
            MysqlTestDatabase::assertSafeSettings($withoutDatabase);
            $this->fail('Se aceptó una configuración sin base de datos.');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }

    public function testGuardSeActivaAntesDeAbrirUnaConexionMySQLNoAislada(): void
    {
        $sqlite = db_connect();
        try {
            MysqlTestDatabase::assertIsolatedMysql($sqlite);
            $this->fail('Se aceptó una conexión SQLite como si fuera MySQL de pruebas.');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $config = config(\Config\Database::class);
        $original = $config->testsMysql;
        $config->testsMysql = array_merge($original, ['database' => 'formulario_proteccion']);

        try {
            MysqlTestDatabase::settings();
            $this->fail('La configuración apuntó a la base de desarrollo.');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        } finally {
            $config->testsMysql = $original;
        }

        $this->assertSame('diagnostico_justicia_civica_testing', MysqlTestDatabase::settings()['database']);
    }
}
