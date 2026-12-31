<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DatabaseGuard.php';

final class DiagnosticoRegistroTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testGuardaConcentradoSinExponerResultadosYEvitaDuplicados(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $originalPrefix = $db->getPrefix();
        $db->setPrefix('');
        $db->query('CREATE TABLE diagnostico_encuestas (id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT UNIQUE, version TEXT, cve_estado TEXT, estado TEXT, cve_municipio TEXT, municipio TEXT, puntos INTEGER, maximo_aplicable INTEGER, fecha_registro TEXT, poblacion_total INTEGER, presidente_municipal TEXT, dependencia_responsable TEXT, titular_area TEXT, numero_juzgados INTEGER, numero_jueces INTEGER, horario_funcionamiento TEXT, infracciones_mensuales TEXT, conflictos_mensuales TEXT, fecha_aplicacion TEXT, nombre_cargo TEXT)');
        $db->query('CREATE TABLE diagnostico_resultados (encuesta_id INTEGER, componente TEXT, nombre_componente TEXT, preguntas_total INTEGER, puntos INTEGER, maximo_aplicable INTEGER)');
        try {
            $raw = file_get_contents(APPPATH . 'Config/diagnostico_preguntas.json');
            $config = json_decode($raw, true);
            $version = $config['version'] . '-' . substr(hash('sha256', $raw), 0, 12);
            $answers = [];
            foreach ($config['bloques'] as $bloque) {
                foreach ($bloque['preguntas'] as $pregunta) $answers[$pregunta['id']] = 'si';
            }
            $token = str_repeat('a', 64);
            $payload = [
                'token'=>$token,'estado'=>'01','municipio'=>'01001','r'=>$answers,'j'=>[],
                'presidente_municipal'=>'Persona de prueba','poblacion_total'=>'100',
                csrf_token()=>csrf_hash(),
            ];
            $this->withSession(['diagnostico_auth'=>true,'diagnostico_tokens'=>[$token=>$version]]);
            $first = $this->post('diagnostico/guardar', $payload);
            $first->assertStatus(200);
            $body = json_decode($first->getJSON(), true);
            $this->assertTrue($body['ok']);
            $this->assertArrayNotHasKey('puntos', $body);
            $this->assertArrayNotHasKey('nivel', $body);
            $this->assertSame(1, $db->table('diagnostico_encuestas')->countAllResults());
            $this->assertCount(count($config['bloques']), $db->table('diagnostico_resultados')->get()->getResultArray());

            $payload[csrf_token()] = csrf_hash();
            $second = $this->post('diagnostico/guardar', $payload);
            $second->assertStatus(200);
            $this->assertSame($body['folio'], json_decode($second->getJSON(), true)['folio']);
            $this->assertSame(1, $db->table('diagnostico_encuestas')->countAllResults());
        } finally {
            $db->query('DROP TABLE diagnostico_resultados');
            $db->query('DROP TABLE diagnostico_encuestas');
            $db->setPrefix($originalPrefix);
        }
    }
}
