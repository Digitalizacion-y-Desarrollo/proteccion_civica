<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DatabaseGuard.php';

final class DiagnosticoGuardarValidationTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private \CodeIgniter\Database\BaseConnection $testDb;
    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDb = db_connect();
        DatabaseGuard::assertIsolated($this->testDb);
        $this->prefix = $this->testDb->getPrefix();
        $this->testDb->setPrefix('');
        $this->testDb->query('CREATE TABLE diagnostico_encuestas (id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT UNIQUE, version TEXT, cve_estado TEXT, estado TEXT, cve_municipio TEXT, municipio TEXT, puntos INTEGER, maximo_aplicable INTEGER, fecha_registro TEXT, poblacion_total INTEGER, presidente_municipal TEXT, dependencia_responsable TEXT, titular_area TEXT, numero_juzgados INTEGER, numero_jueces INTEGER, horario_funcionamiento TEXT, infracciones_mensuales TEXT, conflictos_mensuales TEXT, fecha_aplicacion TEXT, nombre_cargo TEXT)');
        $this->testDb->query('CREATE TABLE diagnostico_resultados (encuesta_id INTEGER, componente TEXT, nombre_componente TEXT, preguntas_total INTEGER, puntos INTEGER, maximo_aplicable INTEGER)');
    }

    protected function tearDown(): void
    {
        $this->testDb->resetTransStatus();
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_resultados');
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_encuestas');
        $this->testDb->setPrefix($this->prefix);
        parent::tearDown();
    }

    private function payload(): array
    {
        $raw = file_get_contents(APPPATH . 'Config/diagnostico_preguntas.json');
        $config = json_decode($raw, true);
        $version = $config['version'] . '-' . substr(hash('sha256', $raw), 0, 12);
        $answers = [];
        foreach ($config['bloques'] as $bloque) {
            foreach ($bloque['preguntas'] as $pregunta) $answers[$pregunta['id']] = 'si';
        }
        $token = str_repeat('b', 64);
        $this->withSession(['diagnostico_auth'=>true,'diagnostico_tokens'=>[$token=>$version]]);
        return ['token'=>$token,'estado'=>'01','municipio'=>'01001','r'=>$answers,'j'=>[],csrf_token()=>csrf_hash()];
    }

    public function testRechazaCapturasManipuladasSinGuardarFilas(): void
    {
        $cases = [
            static function (&$p) { unset($p['r']['p001']); },
            static function (&$p) { $p['r']['p001'] = 'tres'; },
            static function (&$p) { $p['r']['pregunta_inventada'] = 'si'; },
            static function (&$p) { $p['r']['p001'] = 'na'; },
            static function (&$p) { $p['j']['pregunta_inventada'] = 'dato'; },
            static function (&$p) { $p['estado'] = '99'; },
            static function (&$p) { $p['municipio'] = '02001'; },
            static function (&$p) { $p['poblacion_total'] = '-1'; },
        ];
        foreach ($cases as $change) {
            $payload = $this->payload();
            $change($payload);
            $response = $this->post('diagnostico/guardar', $payload);
            $response->assertStatus(422);
            $this->assertSame(0, $this->testDb->table('diagnostico_encuestas')->countAllResults());
            $this->assertSame(0, $this->testDb->table('diagnostico_resultados')->countAllResults());
        }
    }

    public function testRevierteEncuestaCuandoFallaInsercionDeComponentes(): void
    {
        $payload = $this->payload();
        $this->testDb->query('DROP TABLE diagnostico_resultados');
        $response = $this->post('diagnostico/guardar', $payload);
        $response->assertStatus(500);
        $this->assertSame(0, $this->testDb->table('diagnostico_encuestas')->countAllResults());
    }
}
