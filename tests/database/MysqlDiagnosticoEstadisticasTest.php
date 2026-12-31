<?php

use App\Libraries\DiagnosticoEstadisticas;

require_once __DIR__ . '/../_support/MysqlDatabaseTestCase.php';

final class MysqlDiagnosticoEstadisticasTest extends MysqlDatabaseTestCase
{
    use \CodeIgniter\Test\FeatureTestTrait;

    public function testConsultaAgrupadaSobreMysqlAislado(): void
    {
        $version = $this->mysqlDb->table('diagnostico_versiones')->where('estado', 'publicado')->get()->getRowArray();
        $this->enviarEncuesta(str_repeat('d', 64))->assertStatus(200);
        $data = (new DiagnosticoEstadisticas($this->mysqlDb))->consultar(['version_id' => (string) $version['id']]);
        $this->assertSame(1, $data['resumen']['encuestas']);
        $this->assertSame(1, $data['resumen']['municipios']);
        $this->assertSame(100.0, $data['resumen']['cumplimiento']);
        $this->assertNotEmpty($data['componentes']);
        $this->assertSame(1, $data['componentes'][0]['encuestas']);
    }

    public function testGuardarYPublicarConClavesJsonReordenadas(): void
    {
        $service = new \App\Libraries\DiagnosticoVersiones($this->mysqlDb);
        $active = $service->activa();
        $draft = $service->duplicar((int) $active['id'], 'version-orden-json');
        $config = $draft['configuracion'];
        $config['criterios']['escala'] = ['na' => 0, 'no' => 0, 'si' => 2, 'parcial' => 1];
        $config['criterios']['niveles'] = ['Avanzado' => 90, 'Intermedio' => 75, 'Bajo' => 50, 'Crítico' => 25];
        $this->assertSame($draft['hash_configuracion'], \App\Libraries\DiagnosticoConfig::hash($config));
        $this->mysqlDb->table('diagnostico_versiones')->where('id', $draft['id'])
            ->update(['configuracion' => json_encode($config, JSON_UNESCAPED_UNICODE)]);
        $config['nombre'] = 'Cuestionario actualizado';
        $saved = $service->actualizarBorrador((int) $draft['id'], $config, $draft['hash_configuracion']);
        $this->assertSame('Cuestionario actualizado', $saved['nombre']);
        $published = $service->publicar((int) $draft['id']);
        $this->assertSame('publicado', $published['estado']);
    }
}
