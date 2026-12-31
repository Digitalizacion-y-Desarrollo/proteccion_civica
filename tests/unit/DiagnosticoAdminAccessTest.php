<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DatabaseGuard.php';

final class DiagnosticoAdminAccessTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testAplicanteNoAccedeAlModuloAdministrativo(): void
    {
        $response = $this->withHeaders(['Accept'=>'application/json'])
            ->withSession(['diagnostico_auth'=>true])
            ->get('diagnostico/admin/datos');
        $response->assertStatus(401);
        $response = $this->withSession(['diagnostico_auth'=>true])
            ->get('diagnostico/admin/detalle/1');
        $response->assertStatus(401);
    }

    public function testConfirmacionNoExponeResultados(): void
    {
        $controller = new \App\Controllers\Diagnostico();
        $controller->initController(service('request'), service('response'), service('logger'));
        $method = new ReflectionMethod($controller, 'confirmacion');
        $response = $method->invoke($controller, [
            'id'=>7,'estado'=>'Campeche','municipio'=>'Campeche','fecha_registro'=>'2026-12-31 10:00:00',
            'puntos'=>220,'maximo_aplicable'=>220,
        ]);
        $data = json_decode($response->getJSON(), true);
        $this->assertSame(7, $data['folio']);
        $this->assertArrayNotHasKey('puntos', $data);
        $this->assertArrayNotHasKey('porcentaje', $data);
        $this->assertArrayNotHasKey('nivel', $data);
    }

    public function testConsultasAdministrativasRespondenConSesionIndependiente(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $originalPrefix = $db->getPrefix();
        $db->setPrefix('');
        $encuestas = $db->prefixTable('diagnostico_encuestas');
        $resultados = $db->prefixTable('diagnostico_resultados');
        $db->query("CREATE TABLE $encuestas (id INTEGER PRIMARY KEY, version TEXT, version_id INTEGER, cve_estado TEXT, estado TEXT, cve_municipio TEXT, municipio TEXT, presidente_municipal TEXT, fecha_registro TEXT, puntos INTEGER, maximo_aplicable INTEGER, estado_validacion TEXT)");
        $db->query("CREATE TABLE $resultados (encuesta_id INTEGER, componente TEXT, nombre_componente TEXT, puntos INTEGER, maximo_aplicable INTEGER)");
        try {
            $db->table('diagnostico_encuestas')->insertBatch([
                ['id'=>1,'version'=>'v1','cve_estado'=>'04','estado'=>'Campeche','cve_municipio'=>'04002','municipio'=>'Campeche','presidente_municipal'=>'Persona ficticia','fecha_registro'=>'2026-12-31 10:00:00','puntos'=>4,'maximo_aplicable'=>4,'estado_validacion'=>'pendiente'],
                ['id'=>2,'version'=>'v2','cve_estado'=>'04','estado'=>'Campeche','cve_municipio'=>'04002','municipio'=>'Campeche','presidente_municipal'=>'Persona ficticia','fecha_registro'=>'2026-12-31 10:00:00','puntos'=>0,'maximo_aplicable'=>4,'estado_validacion'=>'validado'],
                ['id'=>3,'version'=>'v1','cve_estado'=>'04','estado'=>'Campeche','cve_municipio'=>'04002','municipio'=>'Campeche','presidente_municipal'=>'Persona ficticia','fecha_registro'=>'2026-12-31 11:00:00','puntos'=>0,'maximo_aplicable'=>4,'estado_validacion'=>'pendiente'],
            ]);
            $db->table('diagnostico_resultados')->insertBatch([
                ['encuesta_id'=>1,'componente'=>'marco','nombre_componente'=>'Marco','puntos'=>4,'maximo_aplicable'=>4],
                ['encuesta_id'=>2,'componente'=>'marco','nombre_componente'=>'Marco','puntos'=>0,'maximo_aplicable'=>4],
                ['encuesta_id'=>3,'componente'=>'marco','nombre_componente'=>'Marco','puntos'=>0,'maximo_aplicable'=>4],
            ]);
            $this->withHeaders(['Accept'=>'application/json'])->withSession(['diagnostico_admin_auth'=>true]);
            $list = $this->get('diagnostico/admin/datos?estado=04&nivel=Consolidado&page=1');
            $list->assertStatus(200);
            $data = json_decode($list->getJSON(), true);
            $this->assertSame(1, $data['total']);
            $this->assertSame('Consolidado', $data['rows'][0]['nivel']);

            $territory = $this->get('diagnostico/admin/territorio?formato=json&agrupar=componente&estado=04');
            $territory->assertStatus(200);
            $data = json_decode($territory->getJSON(), true);
            $this->assertSame('componente', $data['agrupacion']);
            $this->assertCount(2, $data['rows']);
            $this->assertNotSame($data['rows'][0]['version'], $data['rows'][1]['version']);
            $v1 = array_values(array_filter($data['rows'], static fn ($row) => $row['version'] === 'v1'))[0];
            $this->assertSame(2, (int)$v1['encuestas_contestadas']);
            $this->assertSame(4, (int)$v1['puntos']);
            $this->assertSame(8, (int)$v1['maximo_aplicable']);
            $this->assertSame(50.0, (float)$v1['porcentaje']);

            foreach (['estado','municipio','version'] as $group) {
                $response = $this->get('diagnostico/admin/territorio?formato=json&agrupar='.$group.'&estado=04');
                $response->assertStatus(200);
                $grouped = json_decode($response->getJSON(), true);
                $this->assertSame(2, $grouped['total']);
            }
            $filtered = $this->get('diagnostico/admin/datos?estado=04&municipio=04002&version=v1&validacion=pendiente&desde=2026-12-31&hasta=2026-12-31');
            $filtered->assertStatus(200);
            $this->assertSame(2, json_decode($filtered->getJSON(), true)['total']);
        } finally {
            $db->query("DROP TABLE $resultados");
            $db->query("DROP TABLE $encuestas");
            $db->setPrefix($originalPrefix);
        }
    }

    public function testValidacionAdministrativaNoModificaPuntos(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $originalPrefix = $db->getPrefix();
        $db->setPrefix('');
        $db->query('CREATE TABLE diagnostico_encuestas (id INTEGER PRIMARY KEY, puntos INTEGER, maximo_aplicable INTEGER, estado_validacion TEXT, fortalezas TEXT, areas_mejora TEXT, observaciones_administrativas TEXT, responsable_validacion TEXT, fecha_validacion TEXT)');
        try {
            $db->table('diagnostico_encuestas')->insert(['id'=>7,'puntos'=>3,'maximo_aplicable'=>4,'estado_validacion'=>'pendiente']);
            $this->withSession(['diagnostico_admin_auth'=>true]);
            $invalid = $this->post('diagnostico/admin/validar/7', [
                'accion'=>'validar', 'responsable_validacion'=>'', csrf_token()=>csrf_hash(),
            ]);
            $invalid->assertRedirect();
            $this->assertSame('pendiente', $db->table('diagnostico_encuestas')->where('id',7)->get()->getRow('estado_validacion'));
            $response = $this->post('diagnostico/admin/validar/7', [
                'accion'=>'validar',
                'responsable_validacion'=>'Persona administradora ficticia',
                'observaciones_administrativas'=>'Revisión de prueba',
                csrf_token()=>csrf_hash(),
            ]);
            $response->assertRedirect();
            $row = $db->table('diagnostico_encuestas')->where('id', 7)->get()->getRowArray();
            $this->assertSame('validado', $row['estado_validacion']);
            $this->assertSame(3, (int)$row['puntos']);
            $this->assertSame(4, (int)$row['maximo_aplicable']);
            $this->assertNotEmpty($row['fecha_validacion']);
        } finally {
            $db->query('DROP TABLE diagnostico_encuestas');
            $db->setPrefix($originalPrefix);
        }
    }
}
