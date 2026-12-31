<?php

use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/MysqlDatabaseTestCase.php';

final class MysqlJustificacionesTest extends MysqlDatabaseTestCase
{
    use FeatureTestTrait;

    /** @return array<string, mixed> */
    private function adminDatos(string $query = ''): array
    {
        $url = 'diagnostico/admin/justificaciones/datos' . ($query !== '' ? '?' . $query : '');
        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->withSession(['diagnostico_admin_auth' => true])
            ->get($url);
        $response->assertStatus(200);

        return json_decode($response->getJSON(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testGuardaObservacionesYJustificacionesDeTodasLasRespuestasSinExponerlas(): void
    {
        $config = $this->cuestionario();
        $bloque = $config['bloques'][0];
        $q = $bloque['preguntas'];
        $answers = $this->respuestas();
        $answers[$q[0]['id']] = 'si';
        $answers[$q[1]['id']] = 'parcial';
        $answers[$q[2]['id']] = 'no';
        $answers[$q[3]['id']] = 'na';
        $notes = [
            $q[0]['id'] => 'Evidencia de Sí con ñandú y acentos áéíóú.',
            $q[1]['id'] => 'Evidencia de cumplimiento parcial.',
            $q[2]['id'] => 'Evidencia de ausencia de la práctica.',
            $q[3]['id'] => '  Justificación obligatoria de No aplica.  ',
            $q[4]['id'] => '   ',
        ];
        $token = hash('sha256', 'todas-las-respuestas');

        $response = $this->enviarEncuesta($token, $answers, $notes);
        $response->assertStatus(200);
        $body = json_decode($response->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['ok']);
        $this->assertArrayNotHasKey('justificaciones', $body);
        $this->assertArrayNotHasKey('observaciones', $body);
        $this->assertArrayNotHasKey('justificacion', $body);

        $encuesta = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $this->assertNotNull($encuesta);
        $this->assertSame(1, (int) $encuesta['modulo_justificaciones']);

        $totalPreguntas = array_sum(array_map(
            static fn ($b) => count($b['preguntas']),
            $config['bloques']
        ));
        $this->assertSame(2 * ($totalPreguntas - 3) + 1, (int) $encuesta['puntos']);
        $this->assertSame(2 * ($totalPreguntas - 1), (int) $encuesta['maximo_aplicable']);
        $this->assertSame(
            count($config['bloques']),
            $this->mysqlDb->table('diagnostico_resultados')->where('encuesta_id', (int) $encuesta['id'])->countAllResults()
        );

        $rows = $this->mysqlDb->table('diagnostico_justificaciones')
            ->where('encuesta_id', (int) $encuesta['id'])
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        $this->assertCount(4, $rows);

        $textosPreguntas = [];
        foreach ($config['bloques'] as $b) {
            foreach ($b['preguntas'] as $p) {
                $textosPreguntas[$p['id']] = $p['texto'];
            }
        }
        $porPregunta = [];
        foreach ($rows as $row) {
            $porPregunta[$row['pregunta_id']] = $row;
            $this->assertSame((int) $encuesta['id'], (int) $row['encuesta_id']);
            $this->assertSame($bloque['clave'], $row['componente']);
            $this->assertSame($bloque['titulo'], $row['nombre_componente']);
            $this->assertSame($textosPreguntas[$row['pregunta_id']], $row['pregunta']);
            $this->assertSame($encuesta['fecha_registro'], $row['created_at']);
        }
        $this->assertSame('si', $porPregunta[$q[0]['id']]['respuesta']);
        $this->assertSame('Evidencia de Sí con ñandú y acentos áéíóú.', $porPregunta[$q[0]['id']]['justificacion']);
        $this->assertSame('parcial', $porPregunta[$q[1]['id']]['respuesta']);
        $this->assertSame('no', $porPregunta[$q[2]['id']]['respuesta']);
        $this->assertSame('na', $porPregunta[$q[3]['id']]['respuesta']);
        $this->assertSame('Justificación obligatoria de No aplica.', $porPregunta[$q[3]['id']]['justificacion']);
        $this->assertArrayNotHasKey($q[4]['id'], $porPregunta);

        $envio = $this->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/envio/' . $token);
        $envio->assertStatus(200);
        $envioBody = json_decode($envio->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($envioBody['registrado']);
        $this->assertArrayNotHasKey('justificaciones', $envioBody);
        $this->assertArrayNotHasKey('justificacion', $envioBody);
        $this->assertArrayNotHasKey('observaciones', $envioBody);
    }

    public function testRechazaJustificacionesInvalidasSinGuardarFilas(): void
    {
        $config = $this->cuestionario();
        $primera = $config['bloques'][0]['preguntas'][0]['id'];
        $answersNa = $this->respuestas();
        $answersNa[$primera] = 'na';

        $casos = [
            'na_sin_justificacion' => [$answersNa, []],
            'na_espacios' => [$answersNa, [$primera => "  \t\n "]],
            'pregunta_inexistente' => [$this->respuestas(), ['p999' => 'Observación no válida']],
            'longitud_excedida' => [$this->respuestas(), [$primera => str_repeat('x', 2001)]],
            'justificacion_no_texto' => [$this->respuestas(), [$primera => ['texto']]],
        ];

        foreach ($casos as $nombre => [$answers, $notes]) {
            $token = hash('sha256', 'invalido-' . $nombre);
            $response = $this->enviarEncuesta($token, $answers, $notes);
            $response->assertStatus(422);
            $body = json_decode($response->getJSON(), true);
            $this->assertArrayHasKey('error', $body, $nombre);
            $this->assertSame(0, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults(), $nombre);
            $this->assertSame(0, $this->mysqlDb->table('diagnostico_resultados')->countAllResults(), $nombre);
            $this->assertSame(0, $this->mysqlDb->table('diagnostico_justificaciones')->countAllResults(), $nombre);
        }
    }

    public function testReintentoDuplicadoYRestriccionUnicaEvitanDuplicarJustificaciones(): void
    {
        $config = $this->cuestionario();
        $q = $config['bloques'][0]['preguntas'];
        $token = hash('sha256', 'duplicado-justificaciones');
        $notes = [
            $q[0]['id'] => 'Observación original uno.',
            $q[1]['id'] => 'Observación original dos.',
        ];

        $first = $this->enviarEncuesta($token, $this->respuestas(), $notes);
        $first->assertStatus(200);
        $firstBody = json_decode($first->getJSON(), true, 512, JSON_THROW_ON_ERROR);

        $answersSegundo = $this->respuestas('no');
        $answersSegundo[$q[0]['id']] = 'na';
        $second = $this->enviarEncuesta($token, $answersSegundo, [
            $q[0]['id'] => 'Justificación distinta en reintento.',
            $q[1]['id'] => 'Observación modificada en reintento.',
        ]);
        $second->assertStatus(200);
        $secondBody = json_decode($second->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($firstBody['folio'], $secondBody['folio']);

        $this->assertSame(1, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(
            count($config['bloques']),
            $this->mysqlDb->table('diagnostico_resultados')->countAllResults()
        );
        $justificaciones = $this->mysqlDb->table('diagnostico_justificaciones')->orderBy('pregunta_id')->get()->getResultArray();
        $this->assertCount(2, $justificaciones);
        $this->assertSame('Observación original uno.', $justificaciones[0]['justificacion']);
        $this->assertSame('Observación original dos.', $justificaciones[1]['justificacion']);

        $encuesta = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $duplicada = [
            'encuesta_id' => (int) $encuesta['id'],
            'componente' => $config['bloques'][0]['clave'],
            'nombre_componente' => $config['bloques'][0]['titulo'],
            'pregunta_id' => $q[0]['id'],
            'pregunta' => $q[0]['texto'],
            'respuesta' => 'si',
            'justificacion' => 'Intento duplicado.',
            'created_at' => '2026-12-31 10:00:00',
        ];
        try {
            $this->mysqlDb->table('diagnostico_justificaciones')->insert($duplicada);
            $this->fail('MySQL permitió duplicar una justificación de la misma encuesta, componente y pregunta.');
        } catch (Throwable $e) {
            $this->assertStringContainsStringIgnoringCase('duplicate', $e->getMessage());
        }
        $this->assertSame(2, $this->mysqlDb->table('diagnostico_justificaciones')->countAllResults());
    }

    public function testRevierteTransaccionCompletaSiFallaElAlmacenamientoDeUnaJustificacion(): void
    {
        $this->mysqlDb->query('DROP TABLE diagnostico_justificaciones');
        $this->mysqlDb->resetDataCache();

        $config = $this->cuestionario();
        $pregunta = $config['bloques'][0]['preguntas'][0]['id'];
        $token = hash('sha256', 'rollback-justificacion');
        $response = $this->enviarEncuesta($token, $this->respuestas(), [$pregunta => 'Observación que fuerza la inserción.']);
        $response->assertStatus(500);
        $body = json_decode($response->getJSON(), true);
        $this->assertArrayHasKey('error', $body);
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_resultados')->countAllResults());
    }

    public function testIntegridadReferencialCascadaYConservacionUtf8(): void
    {
        $config = $this->cuestionario();
        $pregunta = $config['bloques'][0]['preguntas'][0];
        $token = hash('sha256', 'utf8-justificacion');
        $texto = 'Justificación con ñandú, áéíóúüñ y emoji 🏛️ — “comillas”.';
        $answers = $this->respuestas();
        $answers[$pregunta['id']] = 'si';

        $response = $this->enviarEncuesta($token, $answers, [$pregunta['id'] => $texto]);
        $response->assertStatus(200);
        $encuesta = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $id = (int) $encuesta['id'];

        $row = $this->mysqlDb->table('diagnostico_justificaciones')->where('encuesta_id', $id)->get()->getRowArray();
        $this->assertNotNull($row);
        $this->assertSame($texto, $row['justificacion']);
        $this->assertSame($pregunta['texto'], $row['pregunta']);

        try {
            $this->insertarJustificacion(999999999, [
                'componente' => 'huerfano',
                'pregunta_id' => 'p001',
            ]);
            $this->fail('MySQL permitió una justificación sin encuesta padre.');
        } catch (Throwable $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $detalle = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/detalle/' . $id);
        $detalle->assertStatus(200);
        $decoded = html_entity_decode($detalle->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString($texto, $decoded);

        $this->mysqlDb->table('diagnostico_encuestas')->where('id', $id)->delete();
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_resultados')->countAllResults());
        $this->assertSame(0, $this->mysqlDb->table('diagnostico_justificaciones')->countAllResults());
    }

    public function testConsultaAdministrativaConFiltrosEIndicadoresActualizados(): void
    {
        $surveyA = $this->insertarEncuesta([
            'token' => hash('sha256', 'consulta-a'),
            'version' => 'v1',
            'cve_estado' => '09',
            'estado' => 'Ciudad de México',
            'cve_municipio' => '09003',
            'municipio' => 'Coyoacán',
            'presidente_municipal' => 'Persona A',
            'fecha_registro' => '2026-12-30 10:00:00',
            'modulo_justificaciones' => 1,
        ]);
        $surveyB = $this->insertarEncuesta([
            'token' => hash('sha256', 'consulta-b'),
            'version' => 'v2',
            'cve_estado' => '04',
            'estado' => 'Campeche',
            'cve_municipio' => '04002',
            'municipio' => 'Campeche',
            'presidente_municipal' => 'Persona B',
            'fecha_registro' => '2026-12-31 11:00:00',
            'modulo_justificaciones' => 1,
        ]);

        $this->insertarJustificacion($surveyA, [
            'componente' => 'marco_normativo',
            'nombre_componente' => 'Marco normativo',
            'pregunta_id' => 'p001',
            'pregunta' => '¿Cuenta con Bando Municipal vigente?',
            'respuesta' => 'si',
            'justificacion' => 'Bando municipal publicado en la gaceta oficial.',
        ]);
        $this->insertarJustificacion($surveyA, [
            'componente' => 'organizacion_personal',
            'nombre_componente' => 'Organización y personal',
            'pregunta_id' => 'p013',
            'pregunta' => '¿Existe un área coordinadora de Justicia Cívica?',
            'respuesta' => 'parcial',
            'justificacion' => 'El área existe con personal insuficiente.',
        ]);
        $this->insertarJustificacion($surveyA, [
            'componente' => 'infraestructura',
            'nombre_componente' => 'Infraestructura',
            'pregunta_id' => 'p028',
            'pregunta' => '¿Existen instalaciones específicas para Justicia Cívica?',
            'respuesta' => 'no',
            'justificacion' => 'Sin espacios exclusivos para el área.',
        ]);
        $this->insertarJustificacion($surveyB, [
            'componente' => 'marco_normativo',
            'nombre_componente' => 'Marco normativo',
            'pregunta_id' => 'p001',
            'pregunta' => '¿Cuenta con Bando Municipal vigente?',
            'respuesta' => 'no',
            'justificacion' => 'Normativa municipal desactualizada.',
        ]);
        $this->insertarJustificacion($surveyB, [
            'componente' => 'organizacion_personal',
            'nombre_componente' => 'Organización y personal',
            'pregunta_id' => 'p013',
            'pregunta' => '¿Existe un área coordinadora de Justicia Cívica?',
            'respuesta' => 'na',
            'justificacion' => 'No existe el área en este municipio.',
        ]);

        $todos = $this->adminDatos();
        $this->assertSame(5, $todos['total']);
        $this->assertSame(1, $todos['pages']);
        $this->assertSame(20, $todos['per_page']);
        $this->assertCount(5, $todos['rows']);
        $this->assertSame([
            'total_observaciones' => 5,
            'total_na' => 1,
            'total_si' => 1,
            'total_parcial' => 1,
            'total_no' => 2,
        ], $todos['indicadores']);
        $this->assertSame(
            ['id', 'folio', 'estado', 'municipio', 'presidente_municipal', 'version', 'fecha_registro', 'componente', 'nombre_componente', 'pregunta_id', 'pregunta', 'respuesta', 'justificacion', 'created_at'],
            array_keys($todos['rows'][0])
        );

        $porEstado = $this->adminDatos('estado=09');
        $this->assertSame(3, $porEstado['total']);
        $this->assertSame(3, $porEstado['indicadores']['total_observaciones']);
        $this->assertSame(1, $porEstado['indicadores']['total_si']);
        $this->assertSame(1, $porEstado['indicadores']['total_parcial']);
        $this->assertSame(1, $porEstado['indicadores']['total_no']);
        $this->assertSame(0, $porEstado['indicadores']['total_na']);

        $porMunicipio = $this->adminDatos('municipio=04002');
        $this->assertSame(2, $porMunicipio['total']);
        $this->assertSame(1, $porMunicipio['indicadores']['total_no']);
        $this->assertSame(1, $porMunicipio['indicadores']['total_na']);

        $porFolio = $this->adminDatos('folio=' . $surveyA);
        $this->assertSame(3, $porFolio['total']);
        foreach ($porFolio['rows'] as $row) {
            $this->assertSame($surveyA, $row['folio']);
        }

        $porVersion = $this->adminDatos('version=v2');
        $this->assertSame(2, $porVersion['total']);
        $this->assertSame('v2', $porVersion['rows'][0]['version']);

        $porComponente = $this->adminDatos('componente=marco_normativo');
        $this->assertSame(2, $porComponente['total']);
        $this->assertSame(1, $porComponente['indicadores']['total_si']);
        $this->assertSame(1, $porComponente['indicadores']['total_no']);

        $porRespuesta = $this->adminDatos('respuesta=na');
        $this->assertSame(1, $porRespuesta['total']);
        $this->assertSame('No existe el área en este municipio.', $porRespuesta['rows'][0]['justificacion']);
        $this->assertSame(1, $porRespuesta['indicadores']['total_na']);
        $this->assertSame(0, $porRespuesta['indicadores']['total_si']);

        $porFechas = $this->adminDatos('desde=2026-12-30&hasta=2026-12-30');
        $this->assertSame(3, $porFechas['total']);

        $porTexto = $this->adminDatos('q=' . rawurlencode('normativa'));
        $this->assertSame(1, $porTexto['total']);
        $this->assertStringContainsString('Normativa municipal', $porTexto['rows'][0]['justificacion']);

        $combinado = $this->adminDatos('estado=09&respuesta=si&componente=marco_normativo&version=v1');
        $this->assertSame(1, $combinado['total']);
        $this->assertSame(1, $combinado['indicadores']['total_observaciones']);
    }

    public function testPaginaResultadosDelLadoDelServidor(): void
    {
        $survey = $this->insertarEncuesta([
            'token' => hash('sha256', 'paginacion'),
            'version' => 'v1',
            'modulo_justificaciones' => 1,
        ]);
        for ($i = 1; $i <= 25; $i++) {
            $this->insertarJustificacion($survey, [
                'componente' => sprintf('componente_%02d', $i),
                'nombre_componente' => 'Componente ' . $i,
                'pregunta_id' => sprintf('p%03d', $i),
                'pregunta' => 'Pregunta ' . $i,
                'respuesta' => $i % 2 === 0 ? 'parcial' : 'si',
                'justificacion' => 'Observación número ' . $i,
            ]);
        }

        $page1 = $this->adminDatos('page=1');
        $page2 = $this->adminDatos('page=2');
        $this->assertSame(25, $page1['total']);
        $this->assertSame(2, $page1['pages']);
        $this->assertSame(1, $page1['page']);
        $this->assertCount(20, $page1['rows']);
        $this->assertSame(2, $page2['page']);
        $this->assertCount(5, $page2['rows']);
        $this->assertSame(25, $page1['indicadores']['total_observaciones']);

        $ids = array_merge(
            array_column($page1['rows'], 'id'),
            array_column($page2['rows'], 'id')
        );
        $this->assertCount(25, array_unique($ids));

        $vista = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/justificaciones?folio=' . $survey);
        $vista->assertStatus(200);
        $html = $vista->getBody();
        $this->assertStringContainsString('Justificaciones y observaciones', $html);
        $this->assertStringContainsString('id="justificaciones-filters"', $html);
        $this->assertStringContainsString('value="' . $survey . '"', $html);
    }

    public function testDetalleAgrupaObservacionesEsSoloLecturaEscapaXssYDistingueHistoricas(): void
    {
        $config = $this->cuestionario();
        $bloque1 = $config['bloques'][0];
        $bloque2 = $config['bloques'][1];
        $a = $bloque1['preguntas'];
        $b = $bloque2['preguntas'];
        $answers = $this->respuestas();
        $answers[$a[0]['id']] = 'si';
        $answers[$a[1]['id']] = 'na';
        $answers[$a[2]['id']] = 'parcial';
        $answers[$b[0]['id']] = 'no';
        $notes = [
            $a[0]['id'] => 'Evidencia <script>alert("xss")</script> con ñandú y áéíóú.',
            $a[1]['id'] => 'No aplica: <img src=x onerror=alert(1)> & revisión.',
            $a[2]['id'] => 'Observación parcial del componente.',
            $b[0]['id'] => 'Observación de No en segundo componente.',
        ];
        $token = hash('sha256', 'detalle-justificaciones');
        $response = $this->enviarEncuesta($token, $answers, $notes);
        $response->assertStatus(200);
        $encuesta = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $id = (int) $encuesta['id'];

        $index = $this->withSession(['diagnostico_admin_auth' => true])->get('diagnostico/admin');
        $index->assertStatus(200);
        $indexBody = $index->getBody();
        $this->assertStringContainsString('Justificaciones y observaciones', $indexBody);
        $this->assertStringContainsString('diagnostico/admin/justificaciones', $indexBody);

        $detalle = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/detalle/' . $id);
        $detalle->assertStatus(200);
        $body = $detalle->getBody();
        $decoded = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach ([
            'Datos generales',
            'Concentrado de resultados',
            'Justificaciones y observaciones',
            'Validación administrativa',
            '3 observaciones · 1 justificación de No aplica',
            '1 observación · 0 justificaciones de No aplica',
            'diagnostico/admin/justificaciones?folio=' . $id,
        ] as $expected) {
            $this->assertStringContainsString($expected, $decoded);
        }
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $body);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
        $this->assertStringContainsString('&lt;img src=x', $body);
        $this->assertStringContainsString('Evidencia <script>alert("xss")</script> con ñandú y áéíóú.', $decoded);
        $this->assertStringContainsString('No aplica: <img src=x onerror=alert(1)> & revisión.', $decoded);

        $inicio = strpos($body, 'id="justificaciones-observaciones"');
        $fin = strpos($body, 'id="validacion-administrativa"');
        $this->assertNotFalse($inicio);
        $this->assertNotFalse($fin);
        $seccion = substr($body, $inicio, $fin - $inicio);
        $this->assertStringNotContainsString('<form', $seccion);
        $this->assertStringNotContainsString('<textarea', $seccion);
        $this->assertStringNotContainsString('Eliminar', $seccion);

        $historicaId = $this->insertarEncuesta([
            'token' => hash('sha256', 'historica'),
            'fecha_registro' => '2026-12-01 09:00:00',
        ]);
        $historica = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/detalle/' . $historicaId);
        $historica->assertStatus(200);
        $historicaBody = html_entity_decode($historica->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Encuesta histórica sin información documental disponible', $historicaBody);
        $this->assertStringNotContainsString('Esta encuesta no tiene observaciones ni justificaciones registradas', $historicaBody);

        $nuevaVaciaId = $this->insertarEncuesta([
            'token' => hash('sha256', 'nueva-vacia'),
            'modulo_justificaciones' => 1,
        ]);
        $nuevaVacia = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/detalle/' . $nuevaVaciaId);
        $nuevaVacia->assertStatus(200);
        $nuevaVaciaBody = html_entity_decode($nuevaVacia->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Esta encuesta no tiene observaciones ni justificaciones registradas', $nuevaVaciaBody);
        $this->assertStringNotContainsString('Encuesta histórica sin información documental disponible', $nuevaVaciaBody);
    }

    public function testValidacionAdministrativaConservaJustificacionesYPuntuaciones(): void
    {
        $config = $this->cuestionario();
        $pregunta = $config['bloques'][0]['preguntas'][0]['id'];
        $token = hash('sha256', 'validacion-justificaciones');
        $response = $this->enviarEncuesta($token, $this->respuestas(), [$pregunta => 'Observación original inmutable.']);
        $response->assertStatus(200);
        $encuesta = $this->mysqlDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $id = (int) $encuesta['id'];
        $justificacionesAntes = $this->mysqlDb->table('diagnostico_justificaciones')
            ->where('encuesta_id', $id)->orderBy('id')->get()->getResultArray();

        $validar = $this->withSession(['diagnostico_admin_auth' => true])
            ->post('diagnostico/admin/validar/' . $id, [
                'accion' => 'validar',
                'responsable_validacion' => 'Persona administradora',
                'observaciones_administrativas' => 'Comentario administrativo separado.',
                csrf_token() => csrf_hash(),
            ]);
        $validar->assertRedirect();

        $actualizada = $this->mysqlDb->table('diagnostico_encuestas')->where('id', $id)->get()->getRowArray();
        $this->assertSame('validado', $actualizada['estado_validacion']);
        $this->assertSame('Comentario administrativo separado.', $actualizada['observaciones_administrativas']);
        $this->assertSame((int) $encuesta['puntos'], (int) $actualizada['puntos']);
        $this->assertSame((int) $encuesta['maximo_aplicable'], (int) $actualizada['maximo_aplicable']);

        $justificacionesDespues = $this->mysqlDb->table('diagnostico_justificaciones')
            ->where('encuesta_id', $id)->orderBy('id')->get()->getResultArray();
        $this->assertSame($justificacionesAntes, $justificacionesDespues);
        $this->assertSame('Observación original inmutable.', $justificacionesDespues[0]['justificacion']);
    }

    public function testRutasAdministrativasDeJustificacionesRequierenAutenticacion(): void
    {
        $vista = $this->get('diagnostico/admin/justificaciones');
        $vista->assertRedirect();

        $vistaAplicante = $this->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/admin/justificaciones');
        $vistaAplicante->assertRedirect();

        $datosSinSesion = $this->withHeaders(['Accept' => 'application/json'])
            ->get('diagnostico/admin/justificaciones/datos');
        $datosSinSesion->assertStatus(401);

        $datosAplicante = $this->withHeaders(['Accept' => 'application/json'])
            ->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/admin/justificaciones/datos');
        $datosAplicante->assertStatus(401);
    }
}
