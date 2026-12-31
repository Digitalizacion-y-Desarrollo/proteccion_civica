<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DatabaseGuard.php';
require_once __DIR__ . '/../_support/DiagnosticoTestSeed.php';

final class DiagnosticoRegistroTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testGuardaConcentradoSinExponerResultadosYEvitaDuplicados(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $originalPrefix = $db->getPrefix();
        $db->setPrefix('');
        DiagnosticoTestSeed::crearEsquemaFormulario($db);
        try {
            $config = DiagnosticoTestSeed::configuracion();
            $versionRow = DiagnosticoTestSeed::versionPublicada($db);
            $answers = [];
            foreach ($config['bloques'] as $bloque) {
                foreach ($bloque['preguntas'] as $pregunta) $answers[$pregunta['id']] = 'si';
            }
            $token = str_repeat('a', 64);
            DiagnosticoTestSeed::captura($db, $token, $versionRow);
            $payload = [
                'token'=>$token,'estado'=>'01','municipio'=>'01001','r'=>$answers,'j'=>[],
                'presidente_municipal'=>'Persona de prueba','poblacion_total'=>'100',
                csrf_token()=>csrf_hash(),
            ];
            $this->withSession(['diagnostico_auth'=>true,'diagnostico_tokens'=>[$token=>['version'=>$config['version']]]]);
            $first = $this->post('diagnostico/guardar', $payload);
            $first->assertStatus(200);
            $body = json_decode($first->getJSON(), true);
            $this->assertTrue($body['ok']);
            $this->assertArrayNotHasKey('puntos', $body);
            $this->assertArrayNotHasKey('nivel', $body);
            $this->assertSame(1, $db->table('diagnostico_encuestas')->countAllResults());
            $encuesta = $db->table('diagnostico_encuestas')->get()->getRowArray();
            $this->assertSame((int) $versionRow['id'], (int) $encuesta['version_id']);
            $this->assertCount(count($config['bloques']), $db->table('diagnostico_resultados')->get()->getResultArray());

            $payload[csrf_token()] = csrf_hash();
            $second = $this->post('diagnostico/guardar', $payload);
            $second->assertStatus(200);
            $this->assertSame($body['folio'], json_decode($second->getJSON(), true)['folio']);
            $this->assertSame(1, $db->table('diagnostico_encuestas')->countAllResults());
        } finally {
            DiagnosticoTestSeed::borrarEsquemaFormulario($db);
            $db->setPrefix($originalPrefix);
        }
    }
}
