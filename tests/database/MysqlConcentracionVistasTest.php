<?php

use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/MysqlDatabaseTestCase.php';

final class MysqlConcentracionVistasTest extends MysqlDatabaseTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarDatos();
    }

    private function sembrarDatos(): void
    {
        $e1 = $this->insertarEncuesta([
            'token'                 => str_repeat('a', 64),
            'version'               => 'v1',
            'cve_estado'            => '09',
            'estado'                => 'Ciudad de México',
            'cve_municipio'         => '09003',
            'municipio'             => 'Coyoacán',
            'puntos'                => 3,
            'maximo_aplicable'      => 4,
            'fecha_registro'        => '2026-12-30 10:00:00',
            'estado_validacion'     => 'pendiente',
            'presidente_municipal'  => 'Persona Uno',
        ]);
        $this->insertarResultado($e1, [
            'componente'        => 'marco',
            'nombre_componente' => 'Marco normativo',
            'puntos'            => 2,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
        $this->insertarResultado($e1, [
            'componente'        => 'operacion',
            'nombre_componente' => 'Operación y convivencia',
            'puntos'            => 1,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);

        $e2 = $this->insertarEncuesta([
            'token'                 => str_repeat('b', 64),
            'version'               => 'v1',
            'cve_estado'            => '09',
            'estado'                => 'Ciudad de México',
            'cve_municipio'         => '09003',
            'municipio'             => 'Coyoacán',
            'puntos'                => 1,
            'maximo_aplicable'      => 4,
            'fecha_registro'        => '2026-12-30 11:00:00',
            'estado_validacion'     => 'pendiente',
            'presidente_municipal'  => 'Persona Dos',
        ]);
        $this->insertarResultado($e2, [
            'componente'        => 'marco',
            'nombre_componente' => 'Marco normativo',
            'puntos'            => 1,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
        $this->insertarResultado($e2, [
            'componente'        => 'operacion',
            'nombre_componente' => 'Operación y convivencia',
            'puntos'            => 0,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);

        $e3 = $this->insertarEncuesta([
            'token'                 => str_repeat('c', 64),
            'version'               => 'v1',
            'cve_estado'            => '04',
            'estado'                => 'Campeche',
            'cve_municipio'         => '04002',
            'municipio'             => 'Campeche',
            'puntos'                => 4,
            'maximo_aplicable'      => 4,
            'fecha_registro'        => '2026-12-31 09:00:00',
            'estado_validacion'     => 'validado',
            'fecha_validacion'      => '2026-12-31',
            'responsable_validacion'=> 'Persona Validadora',
            'presidente_municipal'  => 'Persona Tres',
        ]);
        $this->insertarResultado($e3, [
            'componente'        => 'marco',
            'nombre_componente' => 'Marco normativo',
            'puntos'            => 2,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
        $this->insertarResultado($e3, [
            'componente'        => 'operacion',
            'nombre_componente' => 'Operación y convivencia',
            'puntos'            => 2,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);

        $e4 = $this->insertarEncuesta([
            'token'                 => str_repeat('d', 64),
            'version'               => 'v2',
            'cve_estado'            => '09',
            'estado'                => 'Ciudad de México',
            'cve_municipio'         => '09003',
            'municipio'             => 'Coyoacán',
            'puntos'                => 2,
            'maximo_aplicable'      => 4,
            'fecha_registro'        => '2026-12-31 10:00:00',
            'estado_validacion'     => 'validado',
            'fecha_validacion'      => '2026-12-31',
            'presidente_municipal'  => 'Persona Cuatro',
        ]);
        $this->insertarResultado($e4, [
            'componente'        => 'marco',
            'nombre_componente' => 'Marco normativo',
            'puntos'            => 2,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
        $this->insertarResultado($e4, [
            'componente'        => 'operacion',
            'nombre_componente' => 'Operación y convivencia',
            'puntos'            => 0,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
    }

    private function adminGet(string $url): array
    {
        $response = $this->withSession(['diagnostico_admin_auth' => true])->get($url);
        $response->assertStatus(200);

        return json_decode($response->getJSON(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param list<array<string, mixed>> $rows */
    private function indexRows(array $rows, array $fields): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $key = implode('|', array_map(static fn ($field) => (string) $row[$field], $fields));
            $indexed[$key] = $row;
        }

        return $indexed;
    }

    public function testConcentracionAdministrativaPorEntidadMunicipioVersionYComponente(): void
    {
        $municipio = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio');
        $this->assertSame('municipio', $municipio['agrupacion']);
        $this->assertSame(3, (int) $municipio['total']);
        $this->assertCount(3, $municipio['rows']);
        $rows = $this->indexRows($municipio['rows'], ['version', 'cve_estado', 'cve_municipio']);

        $v1Cdmx = $rows['v1|09|09003'];
        $this->assertSame(2, (int) $v1Cdmx['encuestas_contestadas']);
        $this->assertSame(4, (int) $v1Cdmx['puntos']);
        $this->assertSame(8, (int) $v1Cdmx['maximo_aplicable']);
        $this->assertEqualsWithDelta(50.0, (float) $v1Cdmx['porcentaje'], 0.001);
        $this->assertSame('Bajo', $v1Cdmx['nivel']);
        $this->assertSame('Coyoacán', $v1Cdmx['municipio']);
        $this->assertSame('Ciudad de México', $v1Cdmx['estado']);

        $v1Campeche = $rows['v1|04|04002'];
        $this->assertSame(1, (int) $v1Campeche['encuestas_contestadas']);
        $this->assertSame(4, (int) $v1Campeche['puntos']);
        $this->assertSame(4, (int) $v1Campeche['maximo_aplicable']);
        $this->assertEqualsWithDelta(100.0, (float) $v1Campeche['porcentaje'], 0.001);
        $this->assertSame('Consolidado', $v1Campeche['nivel']);

        $v2Cdmx = $rows['v2|09|09003'];
        $this->assertSame(1, (int) $v2Cdmx['encuestas_contestadas']);
        $this->assertSame(2, (int) $v2Cdmx['puntos']);
        $this->assertSame(4, (int) $v2Cdmx['maximo_aplicable']);
        $this->assertEqualsWithDelta(50.0, (float) $v2Cdmx['porcentaje'], 0.001);
        $this->assertSame('Bajo', $v2Cdmx['nivel']);

        $estado = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=estado');
        $this->assertSame(3, (int) $estado['total']);
        $estadoRows = $this->indexRows($estado['rows'], ['version', 'cve_estado']);
        $this->assertArrayHasKey('v1|09', $estadoRows);
        $this->assertArrayHasKey('v1|04', $estadoRows);
        $this->assertArrayHasKey('v2|09', $estadoRows);
        $this->assertSame(2, (int) $estadoRows['v1|09']['encuestas_contestadas']);
        $this->assertSame(4, (int) $estadoRows['v1|09']['puntos']);
        $this->assertSame(8, (int) $estadoRows['v1|09']['maximo_aplicable']);
        $this->assertEqualsWithDelta(50.0, (float) $estadoRows['v1|09']['porcentaje'], 0.001);

        $version = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=version');
        $this->assertSame(2, (int) $version['total']);
        $versionRows = $this->indexRows($version['rows'], ['version']);
        $this->assertSame(3, (int) $versionRows['v1']['encuestas_contestadas']);
        $this->assertSame(8, (int) $versionRows['v1']['puntos']);
        $this->assertSame(12, (int) $versionRows['v1']['maximo_aplicable']);
        $this->assertEqualsWithDelta(66.67, (float) $versionRows['v1']['porcentaje'], 0.001);
        $this->assertSame('Intermedio', $versionRows['v1']['nivel']);
        $this->assertSame(1, (int) $versionRows['v2']['encuestas_contestadas']);
        $this->assertSame(2, (int) $versionRows['v2']['puntos']);
        $this->assertSame(4, (int) $versionRows['v2']['maximo_aplicable']);
        $this->assertSame('Bajo', $versionRows['v2']['nivel']);

        $componente = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=componente');
        $this->assertSame(6, (int) $componente['total']);
        $componenteRows = $this->indexRows($componente['rows'], ['version', 'cve_estado', 'cve_municipio', 'componente']);
        $marco = $componenteRows['v1|09|09003|marco'];
        $this->assertSame('Marco normativo', $marco['nombre_componente']);
        $this->assertSame(2, (int) $marco['encuestas_contestadas']);
        $this->assertSame(3, (int) $marco['puntos']);
        $this->assertSame(4, (int) $marco['maximo_aplicable']);
        $this->assertEqualsWithDelta(75.0, (float) $marco['porcentaje'], 0.001);
        $this->assertSame('Intermedio', $marco['nivel']);
        $operacion = $componenteRows['v1|09|09003|operacion'];
        $this->assertSame('Operación y convivencia', $operacion['nombre_componente']);
        $this->assertSame(1, (int) $operacion['puntos']);
        $this->assertSame(4, (int) $operacion['maximo_aplicable']);
        $this->assertEqualsWithDelta(25.0, (float) $operacion['porcentaje'], 0.001);
        $this->assertSame('Crítico', $operacion['nivel']);
    }

    public function testFiltrosAdministrativosYBusquedaUtf8EnMySql(): void
    {
        $porEstado = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio&estado=09');
        $this->assertSame(2, (int) $porEstado['total']);

        $porMunicipio = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio&municipio=04002');
        $this->assertSame(1, (int) $porMunicipio['total']);
        $this->assertSame('v1', $porMunicipio['rows'][0]['version']);

        $porVersion = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio&version=v2');
        $this->assertSame(1, (int) $porVersion['total']);

        $porComponente = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=componente&estado=04&version=v1');
        $this->assertSame(2, (int) $porComponente['total']);

        $porValidacion = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio&validacion=validado');
        $this->assertSame(2, (int) $porValidacion['total']);

        $porFechas = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio&desde=2026-12-31&hasta=2026-12-31');
        $this->assertSame(2, (int) $porFechas['total']);

        $porNivel = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=municipio&nivel=Bajo');
        $this->assertSame(1, (int) $porNivel['total']);
        $this->assertSame('v2', $porNivel['rows'][0]['version']);

        $datos = $this->adminGet('diagnostico/admin/datos?estado=09');
        $this->assertSame(3, (int) $datos['total']);

        $datosNivel = $this->adminGet('diagnostico/admin/datos?estado=09&nivel=Bajo');
        $this->assertSame(1, (int) $datosNivel['total']);
        $this->assertSame('Bajo', $datosNivel['rows'][0]['nivel']);

        $datosVersion = $this->adminGet('diagnostico/admin/datos?version=v1&validacion=pendiente');
        $this->assertSame(2, (int) $datosVersion['total']);

        $datosFechas = $this->adminGet('diagnostico/admin/datos?desde=2026-12-30&hasta=2026-12-30');
        $this->assertSame(2, (int) $datosFechas['total']);

        $datosMunicipio = $this->adminGet('diagnostico/admin/datos?municipio=04002');
        $this->assertSame(1, (int) $datosMunicipio['total']);

        $datosBusqueda = $this->adminGet('diagnostico/admin/datos?q=' . rawurlencode('Coyoacán'));
        $this->assertSame(3, (int) $datosBusqueda['total']);
        foreach ($datosBusqueda['rows'] as $row) {
            $this->assertSame('Coyoacán', $row['municipio']);
        }
    }

    public function testVistasSqlReflejanDatosYRespetanAgrupaciones(): void
    {
        $concentrado = $this->mysqlDb->query(
            "SELECT * FROM diagnostico_concentrado
             WHERE version = 'v1' AND cve_estado = '09' AND cve_municipio = '09003'
             ORDER BY componente"
        )->getResultArray();
        $this->assertCount(2, $concentrado);
        $byComponente = $this->indexRows($concentrado, ['componente']);

        $marco = $byComponente['marco'];
        $this->assertSame('Marco normativo', $marco['nombre_componente']);
        $this->assertSame('Ciudad de México', $marco['estado']);
        $this->assertSame('Coyoacán', $marco['municipio']);
        $this->assertSame(2, (int) $marco['encuestas_contestadas']);
        $this->assertSame(2, (int) $marco['encuestas_aplicables']);
        $this->assertSame(3, (int) $marco['puntos']);
        $this->assertSame(4, (int) $marco['maximo_aplicable']);
        $this->assertEqualsWithDelta(75.0, (float) $marco['porcentaje'], 0.001);

        $operacion = $byComponente['operacion'];
        $this->assertSame('Operación y convivencia', $operacion['nombre_componente']);
        $this->assertSame(2, (int) $operacion['encuestas_contestadas']);
        $this->assertSame(2, (int) $operacion['encuestas_aplicables']);
        $this->assertSame(1, (int) $operacion['puntos']);
        $this->assertSame(4, (int) $operacion['maximo_aplicable']);
        $this->assertEqualsWithDelta(25.0, (float) $operacion['porcentaje'], 0.001);

        $global = $this->mysqlDb->query(
            "SELECT * FROM diagnostico_concentrado_global
             WHERE version = 'v1' AND cve_estado = '09' AND cve_municipio = '09003'"
        )->getRowArray();
        $this->assertNotNull($global);
        $this->assertSame('Ciudad de México', $global['estado']);
        $this->assertSame('Coyoacán', $global['municipio']);
        $this->assertSame(2, (int) $global['encuestas_contestadas']);
        $this->assertSame(4, (int) $global['puntos']);
        $this->assertSame(8, (int) $global['maximo_aplicable']);
        $this->assertEqualsWithDelta(50.0, (float) $global['porcentaje'], 0.001);
        $this->assertSame('Bajo', $global['nivel']);

        $globalCampeche = $this->mysqlDb->query(
            "SELECT * FROM diagnostico_concentrado_global
             WHERE version = 'v1' AND cve_estado = '04' AND cve_municipio = '04002'"
        )->getRowArray();
        $this->assertNotNull($globalCampeche);
        $this->assertEqualsWithDelta(100.0, (float) $globalCampeche['porcentaje'], 0.001);
        $this->assertSame('Consolidado', $globalCampeche['nivel']);
    }

    public function testVistasFuncionanConOnlyFullGroupByYModoEstricto(): void
    {
        $this->mysqlDb->query(
            "SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'"
        );

        $concentrado = $this->mysqlDb->query(
            "SELECT version, cve_estado, cve_municipio, componente, puntos, maximo_aplicable, porcentaje
             FROM diagnostico_concentrado ORDER BY version, cve_estado, cve_municipio, componente"
        )->getResultArray();
        $this->assertCount(6, $concentrado);

        $global = $this->mysqlDb->query(
            'SELECT version, cve_estado, cve_municipio, encuestas_contestadas, porcentaje, nivel
             FROM diagnostico_concentrado_global ORDER BY version, cve_estado, cve_municipio'
        )->getResultArray();
        $this->assertCount(3, $global);

        $territorio = $this->adminGet('diagnostico/admin/territorio?formato=json&agrupar=componente&estado=09');
        $this->assertSame(4, (int) $territorio['total']);
    }
}
