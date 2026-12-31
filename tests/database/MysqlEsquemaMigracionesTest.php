<?php

require_once __DIR__ . '/../_support/MysqlDatabaseTestCase.php';

final class MysqlEsquemaMigracionesTest extends MysqlDatabaseTestCase
{
    public function testEjecutaLasMigracionesEnLaBaseDePruebas(): void
    {
        $version = (string) $this->mysqlDb->query('SELECT VERSION() AS v')->getRow('v');
        $this->assertMatchesRegularExpression('/^8\.\d+\.\d+/', $version);

        $current = $this->mysqlDb->query('SELECT DATABASE() AS db')->getRow('db');
        $this->assertSame(MysqlTestDatabase::DATABASE, $current);

        $rows = $this->mysqlDb->query(
            'SELECT version, class, `group`, namespace, batch FROM migrations ORDER BY id'
        )->getResultArray();

        $this->assertCount(6, $rows);
        $this->assertSame(
            [
                '2026-12-30-000001',
                '2026-12-31-074509',
                '2026-12-31-082813',
                '2026-12-31-090000',
                '2026-12-31-100000',
                '2026-12-31-110000',
            ],
            array_column($rows, 'version')
        );
        $this->assertSame(
            [
                'App\\Database\\Migrations\\CrearDiagnostico',
                'App\\Database\\Migrations\\AgregarDatosGenerales',
                'App\\Database\\Migrations\\AgregarValidacionAdministrativa',
                'App\\Database\\Migrations\\FortalecerEstadoValidacion',
                'App\\Database\\Migrations\\CrearJustificaciones',
                'App\\Database\\Migrations\\CrearVersionesCuestionario',
            ],
            array_column($rows, 'class')
        );
        $this->assertSame(
            ['testsMysql', 'testsMysql', 'testsMysql', 'testsMysql', 'testsMysql', 'testsMysql'],
            array_column($rows, 'group')
        );
        $this->assertSame(['App', 'App', 'App', 'App', 'App', 'App'], array_column($rows, 'namespace'));
    }

    public function testCreaTablasColumnasTiposYRestriccionesEsperadas(): void
    {
        $expected = [
            'diagnostico_encuestas' => [
                'id'                         => ['bigint unsigned', 'NO', null, 'auto_increment'],
                'token'                      => ['char(64)', 'NO', null, ''],
                'version'                    => ['varchar(100)', 'NO', null, ''],
                'cve_estado'                 => ['char(2)', 'NO', null, ''],
                'estado'                     => ['varchar(100)', 'NO', null, ''],
                'cve_municipio'              => ['char(5)', 'NO', null, ''],
                'municipio'                  => ['varchar(150)', 'NO', null, ''],
                'puntos'                     => ['int unsigned', 'NO', null, ''],
                'maximo_aplicable'           => ['int unsigned', 'NO', null, ''],
                'fortalezas'                 => ['text', 'YES', null, ''],
                'areas_mejora'               => ['text', 'YES', null, ''],
                'responsable_validacion'     => ['varchar(200)', 'YES', null, ''],
                'fecha_validacion'           => ['date', 'YES', null, ''],
                'fecha_registro'             => ['datetime', 'NO', null, ''],
                'poblacion_total'            => ['int unsigned', 'YES', null, ''],
                'presidente_municipal'       => ['varchar(200)', 'YES', null, ''],
                'dependencia_responsable'    => ['varchar(250)', 'YES', null, ''],
                'titular_area'               => ['varchar(200)', 'YES', null, ''],
                'numero_juzgados'            => ['int unsigned', 'YES', null, ''],
                'numero_jueces'              => ['int unsigned', 'YES', null, ''],
                'horario_funcionamiento'     => ['varchar(250)', 'YES', null, ''],
                'infracciones_mensuales'     => ['decimal(11,2) unsigned', 'YES', null, ''],
                'conflictos_mensuales'       => ['decimal(11,2) unsigned', 'YES', null, ''],
                'fecha_aplicacion'           => ['date', 'YES', null, ''],
                'nombre_cargo'               => ['varchar(300)', 'YES', null, ''],
                'estado_validacion'          => ['varchar(24)', 'NO', 'pendiente', ''],
                'observaciones_administrativas' => ['text', 'YES', null, ''],
                'modulo_justificaciones'     => ['tinyint unsigned', 'NO', '0', ''],
                'version_id'                 => ['bigint unsigned', 'YES', null, ''],
            ],
            'diagnostico_resultados' => [
                'encuesta_id'        => ['bigint unsigned', 'NO', null, ''],
                'componente'         => ['varchar(80)', 'NO', null, ''],
                'nombre_componente'  => ['varchar(150)', 'NO', null, ''],
                'puntos'             => ['int unsigned', 'NO', null, ''],
                'maximo_aplicable'   => ['int unsigned', 'NO', null, ''],
                'preguntas_total'    => ['int unsigned', 'YES', null, ''],
            ],
            'diagnostico_justificaciones' => [
                'id'                 => ['bigint unsigned', 'NO', null, 'auto_increment'],
                'encuesta_id'        => ['bigint unsigned', 'NO', null, ''],
                'componente'         => ['varchar(80)', 'NO', null, ''],
                'nombre_componente'  => ['varchar(150)', 'NO', null, ''],
                'pregunta_id'        => ['varchar(50)', 'NO', null, ''],
                'pregunta'           => ['text', 'NO', null, ''],
                'respuesta'          => ['varchar(20)', 'NO', null, ''],
                'justificacion'      => ['text', 'NO', null, ''],
                'created_at'         => ['datetime', 'NO', null, ''],
            ],
            'diagnostico_versiones' => [
                'id'                  => ['bigint unsigned', 'NO', null, 'auto_increment'],
                'nombre'              => ['varchar(150)', 'NO', null, ''],
                'version'             => ['varchar(100)', 'YES', null, ''],
                'descripcion'         => ['text', 'YES', null, ''],
                'tipo'                => ['varchar(20)', 'NO', 'provisional', ''],
                'estado'              => ['varchar(20)', 'NO', 'borrador', ''],
                'configuracion'       => ['json', 'NO', null, ''],
                'hash_configuracion'  => ['char(64)', 'NO', null, ''],
                'version_origen_id'   => ['bigint unsigned', 'YES', null, ''],
                'fecha_publicacion'   => ['datetime', 'YES', null, ''],
                'fecha_archivado'     => ['datetime', 'YES', null, ''],
                'publicada_unica'     => null,
                'created_at'          => ['datetime', 'NO', null, ''],
                'updated_at'          => ['datetime', 'NO', null, ''],
            ],
            'diagnostico_capturas' => [
                'id'                 => ['bigint unsigned', 'NO', null, 'auto_increment'],
                'token'              => ['char(64)', 'NO', null, ''],
                'version_id'         => ['bigint unsigned', 'NO', null, ''],
                'version'            => ['varchar(100)', 'NO', null, ''],
                'hash_configuracion' => ['char(64)', 'NO', null, ''],
                'emitida_en'         => ['datetime', 'NO', null, ''],
                'expira_en'          => ['datetime', 'NO', null, ''],
                'encuesta_id'        => ['bigint unsigned', 'YES', null, ''],
            ],
        ];

        $columns = $this->mysqlDb->query(
            "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, CHARACTER_SET_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('diagnostico_encuestas','diagnostico_resultados','diagnostico_justificaciones','diagnostico_versiones','diagnostico_capturas')
             ORDER BY TABLE_NAME, ORDINAL_POSITION"
        )->getResultArray();

        $actual = [];
        $charsets = [];
        foreach ($columns as $column) {
            $actual[$column['TABLE_NAME']][$column['COLUMN_NAME']] = [
                $column['COLUMN_TYPE'],
                $column['IS_NULLABLE'],
                $column['COLUMN_DEFAULT'],
                $column['EXTRA'],
            ];
            if ($column['CHARACTER_SET_NAME'] !== null) {
                $charsets[$column['TABLE_NAME'] . '.' . $column['COLUMN_NAME']] = $column['CHARACTER_SET_NAME'];
            }
        }

        foreach ($expected as $table => $tableColumns) {
            $this->assertSame(array_keys($tableColumns), array_keys($actual[$table] ?? []), "Columnas de $table");
            foreach ($tableColumns as $column => $definition) {
                if ($definition === null) {
                    $this->assertArrayHasKey($column, $actual[$table], "$table.$column");
                    $this->assertSame('tinyint', $actual[$table][$column][0], "$table.$column");
                    $this->assertStringContainsString('STORED GENERATED', strtoupper((string) $actual[$table][$column][3]), "$table.$column");
                    continue;
                }
                $this->assertSame($definition, $actual[$table][$column], "$table.$column");
            }
        }

        $this->assertNotEmpty($charsets);
        $this->assertSame(['utf8mb4'], array_values(array_unique($charsets)));

        $engines = $this->mysqlDb->query(
            "SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('diagnostico_encuestas','diagnostico_resultados','diagnostico_justificaciones','diagnostico_versiones','diagnostico_capturas')
             ORDER BY TABLE_NAME"
        )->getResultArray();
        $this->assertCount(5, $engines);
        foreach ($engines as $engine) {
            $this->assertSame('InnoDB', $engine['ENGINE']);
            $this->assertStringStartsWith('utf8mb4_', $engine['TABLE_COLLATION']);
        }

        $this->assertSame(
            [
                'PRIMARY'              => ['id'],
                'idx_encuestas_version_id' => ['version_id'],
                'idx_territorio'       => ['version', 'cve_estado', 'cve_municipio'],
                'token'                => ['token'],
            ],
            $this->indexesFor('diagnostico_encuestas')
        );
        $this->assertSame(
            [
                'PRIMARY'                 => ['id'],
                'idx_versiones_estado'    => ['estado'],
                'idx_versiones_origen'    => ['version_origen_id'],
                'idx_versiones_tipo'      => ['tipo'],
                'uq_versiones_publicada'  => ['publicada_unica'],
                'uq_versiones_version'    => ['version'],
            ],
            $this->indexesFor('diagnostico_versiones')
        );
        $this->assertSame(
            [
                'PRIMARY'                 => ['id'],
                'idx_capturas_encuesta'   => ['encuesta_id'],
                'idx_capturas_expira'     => ['expira_en'],
                'idx_capturas_version'    => ['version_id'],
                'uq_capturas_token'       => ['token'],
            ],
            $this->indexesFor('diagnostico_capturas')
        );
        $this->assertSame(
            [
                'PRIMARY' => ['encuesta_id', 'componente'],
            ],
            $this->indexesFor('diagnostico_resultados')
        );
        $this->assertSame(
            [
                'PRIMARY'                               => ['id'],
                'idx_justificaciones_componente'        => ['componente'],
                'idx_justificaciones_encuesta'          => ['encuesta_id'],
                'idx_justificaciones_respuesta'         => ['respuesta'],
                'uq_justificaciones_encuesta_pregunta'  => ['encuesta_id', 'componente', 'pregunta_id'],
            ],
            $this->indexesFor('diagnostico_justificaciones')
        );

        $this->assertSame(
            [
                [
                    'REFERENCED_TABLE_NAME' => 'diagnostico_encuestas',
                    'TABLE_NAME'            => 'diagnostico_capturas',
                    'DELETE_RULE'           => 'SET NULL',
                    'UPDATE_RULE'           => 'NO ACTION',
                ],
                [
                    'REFERENCED_TABLE_NAME' => 'diagnostico_versiones',
                    'TABLE_NAME'            => 'diagnostico_capturas',
                    'DELETE_RULE'           => 'RESTRICT',
                    'UPDATE_RULE'           => 'NO ACTION',
                ],
                [
                    'REFERENCED_TABLE_NAME' => 'diagnostico_versiones',
                    'TABLE_NAME'            => 'diagnostico_encuestas',
                    'DELETE_RULE'           => 'RESTRICT',
                    'UPDATE_RULE'           => 'NO ACTION',
                ],
                [
                    'REFERENCED_TABLE_NAME' => 'diagnostico_encuestas',
                    'TABLE_NAME'            => 'diagnostico_justificaciones',
                    'DELETE_RULE'           => 'CASCADE',
                    'UPDATE_RULE'           => 'NO ACTION',
                ],
                [
                    'REFERENCED_TABLE_NAME' => 'diagnostico_encuestas',
                    'TABLE_NAME'            => 'diagnostico_resultados',
                    'DELETE_RULE'           => 'CASCADE',
                    'UPDATE_RULE'           => 'NO ACTION',
                ],
                [
                    'REFERENCED_TABLE_NAME' => 'diagnostico_versiones',
                    'TABLE_NAME'            => 'diagnostico_versiones',
                    'DELETE_RULE'           => 'SET NULL',
                    'UPDATE_RULE'           => 'NO ACTION',
                ],
            ],
            $this->mysqlDb->query(
                "SELECT k.REFERENCED_TABLE_NAME, k.TABLE_NAME, r.DELETE_RULE, r.UPDATE_RULE
                 FROM information_schema.REFERENTIAL_CONSTRAINTS r
                 JOIN information_schema.KEY_COLUMN_USAGE k
                   ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA
                  AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME
                 WHERE r.CONSTRAINT_SCHEMA = DATABASE()
                   AND k.TABLE_NAME IN ('diagnostico_resultados','diagnostico_justificaciones','diagnostico_versiones','diagnostico_capturas','diagnostico_encuestas')
                 ORDER BY k.TABLE_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE"
            )->getResultArray()
        );
    }

    public function testCreaVistasValidasConSusColumnasEsperadas(): void
    {
        $tables = $this->mysqlDb->query(
            "SELECT TABLE_NAME, TABLE_TYPE, ENGINE
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('diagnostico_concentrado','diagnostico_concentrado_global')
             ORDER BY TABLE_NAME"
        )->getResultArray();

        $this->assertSame(
            [
                ['TABLE_NAME' => 'diagnostico_concentrado', 'TABLE_TYPE' => 'VIEW', 'ENGINE' => null],
                ['TABLE_NAME' => 'diagnostico_concentrado_global', 'TABLE_TYPE' => 'VIEW', 'ENGINE' => null],
            ],
            $tables
        );

        $this->assertSame(
            [
                'version', 'cve_estado', 'estado', 'cve_municipio', 'municipio',
                'componente', 'nombre_componente', 'encuestas_contestadas',
                'encuestas_aplicables', 'puntos', 'maximo_aplicable', 'porcentaje',
            ],
            $this->viewColumns('diagnostico_concentrado')
        );
        $this->assertSame(
            [
                'version', 'cve_estado', 'estado', 'cve_municipio', 'municipio',
                'encuestas_contestadas', 'puntos', 'maximo_aplicable', 'porcentaje', 'nivel',
            ],
            $this->viewColumns('diagnostico_concentrado_global')
        );

        $this->assertSame([], $this->mysqlDb->query('SELECT * FROM diagnostico_concentrado')->getResultArray());
        $this->assertSame([], $this->mysqlDb->query('SELECT * FROM diagnostico_concentrado_global')->getResultArray());
    }

    /** @return array<string, list<string>> */
    private function indexesFor(string $table): array
    {
        $rows = $this->mysqlDb->query(
            "SELECT INDEX_NAME, COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX",
            [$table]
        )->getResultArray();

        $indexes = [];
        foreach ($rows as $row) {
            $indexes[$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
        }
        ksort($indexes);

        return $indexes;
    }

    /** @return list<string> */
    private function viewColumns(string $view): array
    {
        $rows = $this->mysqlDb->query(
            "SELECT COLUMN_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
             ORDER BY ORDINAL_POSITION",
            [$view]
        )->getResultArray();

        return array_column($rows, 'COLUMN_NAME');
    }
}
