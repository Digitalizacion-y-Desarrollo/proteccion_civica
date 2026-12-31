<?php

use App\Libraries\DiagnosticoTerritorio;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/MysqlDatabaseTestCase.php';

final class MysqlDiagnosticoPersistenciaTest extends MysqlDatabaseTestCase
{
    use FeatureTestTrait;

    public function testRegistroCompletoGuardaDatosGeneralesYResultadosPorComponente(): void
    {
        $token   = str_repeat('1', 64);
        $config  = $this->cuestionario();
        $extra   = [
            'poblacion_total'         => '123456',
            'presidente_municipal'    => 'María José Peña Ñúñez',
            'dependencia_responsable' => 'Secretaría de Justicia Cívica',
            'titular_area'            => 'José Ángel Muñoz',
            'numero_juzgados'         => '3',
            'numero_jueces'           => '7',
            'horario_funcionamiento'  => 'Lunes a viernes 08:00 a 20:00',
            'infracciones_mensuales'  => '1234.56',
            'conflictos_mensuales'    => '98.70',
            'fecha_aplicacion'        => '2026-12-31',
            'nombre_cargo'            => 'Directora de Justicia Cívica',
        ];

        $response = $this->enviarEncuesta($token, null, [], $extra);
        $response->assertStatus(200);
        $body = json_decode($response->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['ok']);
        $this->assertIsInt($body['folio']);
        $this->assertArrayNotHasKey('puntos', $body);
        $this->assertArrayNotHasKey('maximo_aplicable', $body);
        $this->assertArrayNotHasKey('porcentaje', $body);
        $this->assertArrayNotHasKey('nivel', $body);

        $row = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $this->assertNotNull($row);
        $this->assertSame((string) $body['folio'], (string) $row['id']);
        $this->assertSame($config['version'], $row['version']);
        $this->assertSame('01', $row['cve_estado']);
        $this->assertSame(DiagnosticoTerritorio::estados()['01'], $row['estado']);
        $this->assertSame('01001', $row['cve_municipio']);
        $this->assertSame((new DiagnosticoTerritorio())->municipios('01')['01001'], $row['municipio']);
        $this->assertSame('pendiente', $row['estado_validacion']);
        $this->assertSame(123456, (int) $row['poblacion_total']);
        $this->assertSame('María José Peña Ñúñez', $row['presidente_municipal']);
        $this->assertSame('Secretaría de Justicia Cívica', $row['dependencia_responsable']);
        $this->assertSame('José Ángel Muñoz', $row['titular_area']);
        $this->assertSame(3, (int) $row['numero_juzgados']);
        $this->assertSame(7, (int) $row['numero_jueces']);
        $this->assertSame('Lunes a viernes 08:00 a 20:00', $row['horario_funcionamiento']);
        $this->assertSame('1234.56', (string) $row['infracciones_mensuales']);
        $this->assertSame('98.70', (string) $row['conflictos_mensuales']);
        $this->assertSame('2026-12-31', $row['fecha_aplicacion']);
        $this->assertSame('Directora de Justicia Cívica', $row['nombre_cargo']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row['fecha_registro']);

        $totalPreguntas = 0;
        $expected       = [];
        foreach ($config['bloques'] as $bloque) {
            $n = count($bloque['preguntas']);
            $totalPreguntas += $n;
            $expected[$bloque['clave']] = [
                'componente'        => $bloque['clave'],
                'nombre_componente' => $bloque['titulo'],
                'preguntas_total'   => $n,
                'puntos'            => $n * 2,
                'maximo_aplicable'  => $n * 2,
            ];
        }
        $this->assertSame($totalPreguntas * 2, (int) $row['puntos']);
        $this->assertSame($totalPreguntas * 2, (int) $row['maximo_aplicable']);

        $resultados = $this->mysqlDb->table('diagnostico_resultados')
            ->where('encuesta_id', (int) $row['id'])
            ->orderBy('componente')
            ->get()
            ->getResultArray();
        $this->assertCount(count($config['bloques']), $resultados);
        ksort($expected);

        foreach ($resultados as $resultado) {
            $this->assertSame((int) $row['id'], (int) $resultado['encuesta_id']);
            $esperado = $expected[$resultado['componente']] ?? null;
            $this->assertNotNull($esperado, 'Componente inesperado: ' . $resultado['componente']);
            $this->assertSame($esperado['nombre_componente'], $resultado['nombre_componente']);
            $this->assertSame($esperado['preguntas_total'], (int) $resultado['preguntas_total']);
            $this->assertSame($esperado['puntos'], (int) $resultado['puntos']);
            $this->assertSame($esperado['maximo_aplicable'], (int) $resultado['maximo_aplicable']);
        }
    }

    public function testExcluyeRespuestasNoAplicaYGuardaPorcentajesNulos(): void
    {
        $config = $this->cuestionario();
        $firstBlock = $config['bloques'][0];
        $firstQuestionId = $firstBlock['preguntas'][0]['id'];
        $secondQuestionId = $firstBlock['preguntas'][1]['id'];

        // Encuesta completamente No aplica en otra entidad para aislar el caso maximo_aplicable = 0.
        $tokenNulo = str_repeat('2', 64);
        $responseNulo = $this->enviarEncuesta(
            $tokenNulo,
            $this->respuestas('na'),
            $this->justificaciones('No aplica en este municipio.'),
            ['estado' => '02', 'municipio' => '02001']
        );
        $responseNulo->assertStatus(200);

        $rowNulo = $this->mysqlDb->table('diagnostico_encuestas')
            ->where('token', $tokenNulo)->get()->getRowArray();
        $this->assertSame(0, (int) $rowNulo['puntos']);
        $this->assertSame(0, (int) $rowNulo['maximo_aplicable']);
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_resultados')
            ->where('encuesta_id', (int) $rowNulo['id'])
            ->where('maximo_aplicable >', 0)->countAllResults());

        $vistaNulo = $this->mysqlDb->query(
            "SELECT * FROM diagnostico_concentrado WHERE cve_estado = '02' AND cve_municipio = '02001' LIMIT 1"
        )->getRowArray();
        $this->assertNotNull($vistaNulo);
        $this->assertSame(1, (int) $vistaNulo['encuestas_contestadas']);
        $this->assertSame(0, (int) $vistaNulo['encuestas_aplicables']);
        $this->assertSame(0, (int) $vistaNulo['puntos']);
        $this->assertSame(0, (int) $vistaNulo['maximo_aplicable']);
        $this->assertNull($vistaNulo['porcentaje']);

        $globalNulo = $this->mysqlDb->query(
            "SELECT * FROM diagnostico_concentrado_global WHERE cve_estado = '02' AND cve_municipio = '02001' LIMIT 1"
        )->getRowArray();
        $this->assertNotNull($globalNulo);
        $this->assertSame(0, (int) $globalNulo['puntos']);
        $this->assertSame(0, (int) $globalNulo['maximo_aplicable']);
        $this->assertNull($globalNulo['porcentaje']);
        $this->assertSame('Sin evaluación aplicable', $globalNulo['nivel']);

        // Encuesta mixta: dos preguntas No aplica se excluyen de puntos y máximo.
        $tokenMixto = str_repeat('3', 64);
        $answers = $this->respuestas();
        $answers[$firstQuestionId]  = 'na';
        $answers[$secondQuestionId] = 'na';
        $justifications = [
            $firstQuestionId  => 'No corresponde a este municipio.',
            $secondQuestionId => 'No existe la figura en el bando municipal.',
        ];
        $responseMixto = $this->enviarEncuesta($tokenMixto, $answers, $justifications);
        $responseMixto->assertStatus(200);

        $rowMixto = $this->mysqlDb->table('diagnostico_encuestas')
            ->where('token', $tokenMixto)->get()->getRowArray();
        $bloques = $config['bloques'];
        $totalPreguntas = 0;
        foreach ($bloques as $bloque) {
            $totalPreguntas += count($bloque['preguntas']);
        }
        $this->assertSame(($totalPreguntas - 2) * 2, (int) $rowMixto['puntos']);
        $this->assertSame(($totalPreguntas - 2) * 2, (int) $rowMixto['maximo_aplicable']);

        $resultados = $this->mysqlDb->table('diagnostico_resultados')
            ->where('encuesta_id', (int) $rowMixto['id'])
            ->orderBy('componente')
            ->get()
            ->getResultArray();
        $porComponente = [];
        foreach ($resultados as $resultado) {
            $porComponente[$resultado['componente']] = $resultado;
        }
        $clavePrimera = $bloques[0]['clave'];
        $this->assertSame($bloques[0]['preguntas'] !== [] ? count($bloques[0]['preguntas']) : 0, (int) $porComponente[$clavePrimera]['preguntas_total']);
        $this->assertSame((count($bloques[0]['preguntas']) - 2) * 2, (int) $porComponente[$clavePrimera]['maximo_aplicable']);
        $this->assertSame((count($bloques[0]['preguntas']) - 2) * 2, (int) $porComponente[$clavePrimera]['puntos']);
        foreach (array_slice($bloques, 1) as $bloque) {
            $this->assertSame(count($bloque['preguntas']) * 2, (int) $porComponente[$bloque['clave']]['maximo_aplicable']);
        }

        $vistaMixto = $this->mysqlDb->query(
            "SELECT * FROM diagnostico_concentrado WHERE cve_estado = '01' AND cve_municipio = '01001' AND componente = ? LIMIT 1",
            [$clavePrimera]
        )->getRowArray();
        $this->assertNotNull($vistaMixto);
        $this->assertSame(1, (int) $vistaMixto['encuestas_contestadas']);
        $this->assertSame(1, (int) $vistaMixto['encuestas_aplicables']);
        $this->assertSame(100.0, (float) $vistaMixto['porcentaje']);
    }

    public function testPrevieneRegistrosDuplicadosPorTokenEnAplicacionYBaseDeDatos(): void
    {
        $token = str_repeat('4', 64);
        $first = $this->enviarEncuesta($token);
        $first->assertStatus(200);
        $firstBody = json_decode($first->getJSON(), true, 512, JSON_THROW_ON_ERROR);

        $second = $this->enviarEncuesta($token, $this->respuestas('no'));
        $second->assertStatus(200);
        $secondBody = json_decode($second->getJSON(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($firstBody['folio'], $secondBody['folio']);
        $this->assertSame(1, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(
            count($this->cuestionario()['bloques']),
            $this->mysqlDb->table('diagnostico_resultados')->countAllResults()
        );

        $row = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $totalPreguntas = array_sum(array_map(
            static fn ($bloque) => count($bloque['preguntas']),
            $this->cuestionario()['bloques']
        ));
        $this->assertSame($totalPreguntas * 2, (int) $row['puntos']);

        $duplicada = $row;
        unset($duplicada['id']);
        $duplicada['version'] = 'otra-version';

        try {
            $this->mysqlDb->table('diagnostico_encuestas')->insert($duplicada);
            $this->fail('MySQL permitió insertar un token duplicado.');
        } catch (Throwable $e) {
            $this->assertStringContainsStringIgnoringCase('duplicate', $e->getMessage());
        }

        $this->assertSame(1, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
    }

    public function testRevierteTransaccionSiFallaElAlmacenamientoDeResultados(): void
    {
        $token = str_repeat('5', 64);
        $this->mysqlDb->query('DROP VIEW IF EXISTS diagnostico_concentrado');
        $this->mysqlDb->query('DROP VIEW IF EXISTS diagnostico_concentrado_global');
        $this->mysqlDb->query('DROP TABLE diagnostico_resultados');
        $this->mysqlDb->resetDataCache();

        $response = $this->enviarEncuesta($token);
        $response->assertStatus(500);
        $body = json_decode($response->getJSON(), true);
        $this->assertArrayHasKey('error', $body);
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
    }

    public function testIntegridadReferencialYClavesCompuestasEnResultados(): void
    {
        $id = $this->insertarEncuesta();
        $this->insertarResultado($id, [
            'componente'        => 'componente_a',
            'nombre_componente' => 'Componente A',
            'puntos'            => 2,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
        $this->insertarResultado($id, [
            'componente'        => 'componente_b',
            'nombre_componente' => 'Componente B',
            'puntos'            => 0,
            'maximo_aplicable'  => 2,
            'preguntas_total'   => 1,
        ]);
        $this->assertSame(2, $this->mysqlDb->table('diagnostico_resultados')->countAllResults());

        try {
            $this->insertarResultado(999999999, [
                'componente'        => 'huerfano',
                'nombre_componente' => 'Huérfano',
                'puntos'            => 0,
                'maximo_aplicable'  => 0,
                'preguntas_total'   => 0,
            ]);
            $this->fail('MySQL permitió un resultado sin encuesta padre.');
        } catch (Throwable $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            $this->insertarResultado($id, [
                'componente'        => 'componente_a',
                'nombre_componente' => 'Duplicado',
                'puntos'            => 1,
                'maximo_aplicable'  => 1,
                'preguntas_total'   => 1,
            ]);
            $this->fail('MySQL permitió duplicar la clave primaria compuesta.');
        } catch (Throwable $e) {
            $this->assertStringContainsStringIgnoringCase('duplicate', $e->getMessage());
        }

        $this->assertSame(2, $this->mysqlDb->table('diagnostico_resultados')->countAllResults());
        $this->mysqlDb->table('diagnostico_encuestas')->where('id', $id)->delete();
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_resultados')->countAllResults());
    }

    public function testValidacionAdministrativaConservaPuntosYGuardaTextoUtf8(): void
    {
        $id = $this->insertarEncuesta([
            'version'          => $this->versionCuestionario(),
            'token'            => str_repeat('6', 64),
            'puntos'           => 3,
            'maximo_aplicable' => 4,
        ]);

        $invalid = $this->withSession(['diagnostico_admin_auth' => true])
            ->post("diagnostico/admin/validar/$id", [
                'accion'                  => 'validar',
                'responsable_validacion'  => '',
                csrf_token()              => csrf_hash(),
            ]);
        $invalid->assertRedirect();

        $afterInvalid = $this->mysqlDb->table('diagnostico_encuestas')->where('id', $id)->get()->getRowArray();
        $this->assertSame('pendiente', $afterInvalid['estado_validacion']);
        $this->assertNull($afterInvalid['responsable_validacion']);

        $valid = $this->withSession(['diagnostico_admin_auth' => true])
            ->post("diagnostico/admin/validar/$id", [
                'accion'                        => 'validar',
                'responsable_validacion'        => 'María de la Peña Ñúñez',
                'observaciones_administrativas' => 'Revisión técnica: información completa.',
                'fortalezas'                    => 'Marco normativo sólido; participación ciudadana.',
                'areas_mejora'                  => 'Capacitación y difusión de derechos.',
                csrf_token()                    => csrf_hash(),
            ]);
        $valid->assertRedirect();

        $row = $this->mysqlDb->table('diagnostico_encuestas')->where('id', $id)->get()->getRowArray();
        $this->assertSame('validado', $row['estado_validacion']);
        $this->assertSame('María de la Peña Ñúñez', $row['responsable_validacion']);
        $this->assertSame('Revisión técnica: información completa.', $row['observaciones_administrativas']);
        $this->assertSame('Marco normativo sólido; participación ciudadana.', $row['fortalezas']);
        $this->assertSame('Capacitación y difusión de derechos.', $row['areas_mejora']);
        $this->assertSame(date('Y-m-d'), $row['fecha_validacion']);
        $this->assertSame(3, (int) $row['puntos']);
        $this->assertSame(4, (int) $row['maximo_aplicable']);

        $detalle = $this->withSession(['diagnostico_admin_auth' => true])
            ->get("diagnostico/admin/detalle/$id");
        $detalle->assertStatus(200);
        $decoded = html_entity_decode($detalle->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('María de la Peña Ñúñez', $decoded);
    }

    public function testConservaAcentosEnyesYCaracteresEspecialesUtf8(): void
    {
        $charset = $this->mysqlDb->query(
            'SELECT @@character_set_client AS c, @@character_set_connection AS cc, @@character_set_results AS r'
        )->getRowArray();
        $this->assertSame('utf8mb4', strtolower((string) $charset['c']));
        $this->assertSame('utf8mb4', strtolower((string) $charset['cc']));
        $this->assertSame('utf8mb4', strtolower((string) $charset['r']));

        $token = str_repeat('7', 64);
        $config = $this->cuestionario();
        $firstId = $config['bloques'][0]['preguntas'][0]['id'];
        $answers = $this->respuestas();
        $answers[$firstId] = 'na';
        $justifications = [
            $firstId => 'No aplica: evaluación técnica ñandú, áéíóúüñ.',
        ];
        $especial = 'José María Ñúñez — Justicia Cívica “Acción Pública” ñandú 🏛️';

        $response = $this->enviarEncuesta($token, $answers, $justifications, [
            'estado'                  => '09',
            'municipio'               => '09003',
            'presidente_municipal'    => $especial,
            'dependencia_responsable' => 'Secretaría de Gobierno — Área de Ñúñez',
            'titular_area'            => 'Dirección de Justicia Cívica y Mediación',
            'horario_funcionamiento'  => 'Lunes a viernes de 08:00 a 20:00 hrs.',
            'nombre_cargo'            => 'Titular de la Dirección de Justicia Cívica',
        ]);
        $response->assertStatus(200);

        $row = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $this->assertSame('09', $row['cve_estado']);
        $this->assertSame(DiagnosticoTerritorio::estados()['09'], $row['estado']);
        $this->assertSame('Ciudad de México', $row['estado']);
        $this->assertSame('09003', $row['cve_municipio']);
        $this->assertSame('Coyoacán', $row['municipio']);
        $this->assertSame($especial, $row['presidente_municipal']);
        $this->assertSame('Secretaría de Gobierno — Área de Ñúñez', $row['dependencia_responsable']);
        $this->assertSame('Dirección de Justicia Cívica y Mediación', $row['titular_area']);
        $this->assertSame('Titular de la Dirección de Justicia Cívica', $row['nombre_cargo']);

        $valid = $this->withSession(['diagnostico_admin_auth' => true])
            ->post("diagnostico/admin/validar/$row[id]", [
                'accion'                 => 'validar',
                'responsable_validacion' => 'María Ñúñez — Revisión',
                'fortalezas'             => 'Participación ciudadana y evaluación técnica.',
                'areas_mejora'           => 'Difusión en comunidades indígenas y ñahñú.',
                csrf_token()             => csrf_hash(),
            ]);
        $valid->assertRedirect();

        $updated = $this->mysqlDb->table('diagnostico_encuestas')->where('id', $row['id'])->get()->getRowArray();
        $this->assertSame('María Ñúñez — Revisión', $updated['responsable_validacion']);
        $this->assertSame('Difusión en comunidades indígenas y ñahñú.', $updated['areas_mejora']);

        $search = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/datos?q=' . rawurlencode('Coyoacán'));
        $search->assertStatus(200);
        $found = json_decode($search->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $found['total']);
        $this->assertSame('Coyoacán', $found['rows'][0]['municipio']);
    }
}
