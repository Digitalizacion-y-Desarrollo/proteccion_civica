<?php

use App\Libraries\DiagnosticoEstadisticas;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DatabaseGuard.php';
require_once __DIR__ . '/../_support/DiagnosticoTestSeed.php';

final class DiagnosticoEstadisticasTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testAccesoAdministrativoProtegido(): void
    {
        $this->withHeaders(['Accept' => 'application/json'])->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/admin/estadisticas/datos?version_id=1')->assertStatus(401);
        $this->withSession(['diagnostico_auth' => true])->get('diagnostico/admin/estadisticas')->assertStatus(401);
    }

    public function testAgregacionPonderadaYFiltros(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $prefix = $db->getPrefix();
        $db->setPrefix('');
        DiagnosticoTestSeed::crearEsquemaFormulario($db);
        try {
            $version = DiagnosticoTestSeed::versionPublicada($db);
            $id = (int) $version['id'];
            $base = ['version' => $version['version'], 'version_id' => $id, 'cve_estado' => '01', 'estado' => 'Aguascalientes',
                'municipio' => 'Aguascalientes', 'fecha_registro' => '2026-01-01 12:00:00', 'estado_validacion' => 'pendiente'];
            foreach ([
                ['token' => str_repeat('a', 64), 'cve_municipio' => '01001', 'puntos' => 2, 'maximo_aplicable' => 2],
                ['token' => str_repeat('b', 64), 'cve_municipio' => '01002', 'puntos' => 0, 'maximo_aplicable' => 8],
                ['token' => str_repeat('c', 64), 'cve_municipio' => '01002', 'puntos' => 0, 'maximo_aplicable' => 0],
            ] as $row) $db->table('diagnostico_encuestas')->insert($row + $base);
            $service = new DiagnosticoEstadisticas($db);
            $data = $service->consultar(['version_id' => (string) $id, 'estado' => '01']);
            $this->assertSame(3, $data['resumen']['encuestas']);
            $this->assertSame(2, $data['resumen']['municipios']);
            $this->assertSame(20.0, $data['resumen']['cumplimiento']);
            $this->assertSame(50.0, $data['resumen']['promedio_municipal']);
            $this->assertSame(2, $data['resumen']['aplicables']);
            $this->assertSame(1, $data['resumen']['no_aplicables']);
            $this->assertSame(1, $service->consultar(['version_id' => (string) $id, 'estado' => '01', 'municipio' => '01001'])['resumen']['encuestas']);
            $empty = $service->consultar(['version_id' => (string) $id, 'desde' => '2026-02-01']);
            $this->assertSame('Sin datos', $empty['resumen']['nivel']);
            $this->assertNull($empty['resumen']['cumplimiento']);
        } finally {
            DiagnosticoTestSeed::borrarEsquemaFormulario($db);
            $db->setPrefix($prefix);
        }
    }
}
