<?php

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/DiagnosticoTestSeed.php';

abstract class MysqlDatabaseTestCase extends CIUnitTestCase
{
    protected BaseConnection $mysqlDb;

    /** @var array<string, mixed> */
    private array $previousTestsConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        MysqlTestDatabase::migrateFresh();
        $this->previousTestsConfig = MysqlTestDatabase::swapTestsConnectionToMysql();

        $db = db_connect();
        MysqlTestDatabase::assertIsolatedMysql($db);
        $this->mysqlDb = $db;
        // Publica la versión base derivada del JSON histórico para que el
        // formulario público y las emisiones de captura estén disponibles.
        DiagnosticoTestSeed::versionPublicada($this->mysqlDb);
    }

    protected function tearDown(): void
    {
        MysqlTestDatabase::restoreTestsConnection($this->previousTestsConfig);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    protected function cuestionario(): array
    {
        $raw    = file_get_contents(APPPATH . 'Config/diagnostico_preguntas.json');
        $config = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $config['version'] .= '-' . substr(hash('sha256', $raw), 0, 12);

        return $config;
    }

    /** @return array<string, string> */
    protected function respuestas(string $respuesta = 'si'): array
    {
        $answers = [];
        foreach ($this->cuestionario()['bloques'] as $bloque) {
            foreach ($bloque['preguntas'] as $pregunta) {
                $answers[$pregunta['id']] = $respuesta;
            }
        }

        return $answers;
    }

    /** @return array<string, string> */
    protected function justificaciones(string $texto = 'No corresponde al municipio de prueba.'): array
    {
        $notes = [];
        foreach ($this->cuestionario()['bloques'] as $bloque) {
            foreach ($bloque['preguntas'] as $pregunta) {
                $notes[$pregunta['id']] = $texto;
            }
        }

        return $notes;
    }

    /**
     * @param array<string, string> $answers
     * @param array<string, string> $justifications
     * @param array<string, mixed>  $extra
     *
     * @return array<string, mixed>
     */
    protected function payload(
        string $token,
        ?array $answers = null,
        array $justifications = [],
        array $extra = []
    ): array {
        return array_merge([
            'token'        => $token,
            'estado'       => '01',
            'municipio'    => '01001',
            'r'            => $answers ?? $this->respuestas(),
            'j'            => $justifications,
            csrf_token()   => csrf_hash(),
        ], $extra);
    }

    /**
     * @param array<string, string> $answers
     * @param array<string, string> $justifications
     * @param array<string, mixed>  $extra
     */
    protected function enviarEncuesta(
        string $token,
        ?array $answers = null,
        array $justifications = [],
        array $extra = []
    ) {
        $config = $this->cuestionario();
        $captura = $this->mysqlDb->table('diagnostico_capturas')->where('token', $token)->get()->getRowArray();
        if (! $captura) {
            $version = DiagnosticoTestSeed::versionPublicada($this->mysqlDb);
            DiagnosticoTestSeed::captura($this->mysqlDb, $token, $version);
        }

        return $this->withSession([
            'diagnostico_auth'   => true,
            'diagnostico_tokens' => [$token => ['version' => $config['version']]],
        ])->post('diagnostico/guardar', $this->payload($token, $answers, $justifications, $extra));
    }

    protected function versionCuestionario(): string
    {
        return $this->cuestionario()['version'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function insertarEncuesta(array $overrides = []): int
    {
        $data = array_merge([
            'token'             => bin2hex(random_bytes(32)),
            'version'           => 'v1',
            'cve_estado'        => '01',
            'estado'            => 'Aguascalientes',
            'cve_municipio'     => '01001',
            'municipio'         => 'Aguascalientes',
            'puntos'            => 4,
            'maximo_aplicable'  => 4,
            'fecha_registro'    => '2026-12-31 10:00:00',
        ], $overrides);

        $this->mysqlDb->table('diagnostico_encuestas')->insert($data);

        return (int) $this->mysqlDb->insertID();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function insertarResultado(int $encuestaId, array $overrides = []): void
    {
        $data = array_merge([
            'encuesta_id'       => $encuestaId,
            'componente'        => 'marco_normativo',
            'nombre_componente' => 'Marco normativo',
            'puntos'            => 2,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ], $overrides);

        $this->mysqlDb->table('diagnostico_resultados')->insert($data);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function insertarJustificacion(int $encuestaId, array $overrides = []): int
    {
        $data = array_merge([
            'encuesta_id'       => $encuestaId,
            'componente'        => 'marco_normativo',
            'nombre_componente' => 'Marco normativo',
            'pregunta_id'       => 'p001',
            'pregunta'          => '¿Cuenta con Bando Municipal vigente?',
            'respuesta'         => 'si',
            'justificacion'     => 'Bando municipal publicado en la gaceta oficial.',
            'created_at'        => '2026-12-31 10:00:00',
        ], $overrides);

        $this->mysqlDb->table('diagnostico_justificaciones')->insert($data);

        return (int) $this->mysqlDb->insertID();
    }
}
