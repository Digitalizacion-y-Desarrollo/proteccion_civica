<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DatabaseGuard.php';
require_once __DIR__ . '/../_support/DiagnosticoTestSeed.php';

final class DiagnosticoJustificacionesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private \CodeIgniter\Database\BaseConnection $testDb;
    private string $prefix;
    private array $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDb = db_connect();
        DatabaseGuard::assertIsolated($this->testDb);
        $this->prefix = $this->testDb->getPrefix();
        $this->testDb->setPrefix('');
        DiagnosticoTestSeed::crearTablas($this->testDb);
        $this->testDb->query('CREATE TABLE diagnostico_encuestas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            token TEXT NOT NULL UNIQUE,
            version TEXT NOT NULL,
            version_id INTEGER,
            cve_estado TEXT NOT NULL, estado TEXT NOT NULL,
            cve_municipio TEXT NOT NULL, municipio TEXT NOT NULL,
            puntos INTEGER NOT NULL, maximo_aplicable INTEGER NOT NULL,
            fortalezas TEXT, areas_mejora TEXT,
            responsable_validacion TEXT, fecha_validacion TEXT,
            fecha_registro TEXT NOT NULL,
            poblacion_total INTEGER, presidente_municipal TEXT,
            dependencia_responsable TEXT, titular_area TEXT,
            numero_juzgados INTEGER, numero_jueces INTEGER,
            horario_funcionamiento TEXT, infracciones_mensuales TEXT,
            conflictos_mensuales TEXT, fecha_aplicacion TEXT, nombre_cargo TEXT,
            estado_validacion TEXT NOT NULL DEFAULT "pendiente",
            observaciones_administrativas TEXT,
            modulo_justificaciones INTEGER NOT NULL DEFAULT 0
        )');
        $this->testDb->query('CREATE TABLE diagnostico_resultados (
            encuesta_id INTEGER NOT NULL, componente TEXT NOT NULL,
            nombre_componente TEXT NOT NULL, puntos INTEGER NOT NULL,
            maximo_aplicable INTEGER NOT NULL, preguntas_total INTEGER,
            PRIMARY KEY (encuesta_id, componente)
        )');
        $this->testDb->query('CREATE TABLE diagnostico_justificaciones (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            encuesta_id INTEGER NOT NULL,
            componente TEXT NOT NULL,
            nombre_componente TEXT NOT NULL,
            pregunta_id TEXT NOT NULL,
            pregunta TEXT NOT NULL,
            respuesta TEXT NOT NULL,
            justificacion TEXT NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE (encuesta_id, componente, pregunta_id)
        )');

        $raw = file_get_contents(APPPATH . 'Config/diagnostico_preguntas.json');
        $this->config = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->config['version'] .= '-' . substr(hash('sha256', $raw), 0, 12);
    }

    protected function tearDown(): void
    {
        $this->testDb->resetTransStatus();
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_justificaciones');
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_resultados');
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_capturas');
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_encuestas');
        $this->testDb->query('DROP TABLE IF EXISTS diagnostico_versiones');
        $this->testDb->setPrefix($this->prefix);
        parent::tearDown();
    }

    private function respuestas(string $valor = 'si'): array
    {
        $answers = [];
        foreach ($this->config['bloques'] as $bloque) {
            foreach ($bloque['preguntas'] as $pregunta) {
                $answers[$pregunta['id']] = $valor;
            }
        }
        return $answers;
    }

    private function enviar(string $token, array $answers, array $notes)
    {
        $versionRow = DiagnosticoTestSeed::versionPublicada($this->testDb);
        DiagnosticoTestSeed::captura($this->testDb, $token, $versionRow);

        return $this->withSession([
            'diagnostico_auth' => true,
            'diagnostico_tokens' => [$token => ['version' => $this->config['version']]],
        ])->post('diagnostico/guardar', [
            'token' => $token,
            'estado' => '01',
            'municipio' => '01001',
            'r' => $answers,
            'j' => $notes,
            csrf_token() => csrf_hash(),
        ]);
    }

    private function insertarEncuesta(array $overrides = []): int
    {
        $data = array_merge([
            'token' => bin2hex(random_bytes(32)),
            'version' => 'v1',
            'cve_estado' => '01',
            'estado' => 'Aguascalientes',
            'cve_municipio' => '01001',
            'municipio' => 'Aguascalientes',
            'puntos' => 4,
            'maximo_aplicable' => 4,
            'fecha_registro' => '2026-12-31 10:00:00',
            'modulo_justificaciones' => 1,
        ], $overrides);
        $this->testDb->table('diagnostico_encuestas')->insert($data);
        return (int) $this->testDb->insertID();
    }

    private function insertarJustificacion(int $encuestaId, array $overrides = []): void
    {
        $this->testDb->table('diagnostico_justificaciones')->insert(array_merge([
            'encuesta_id' => $encuestaId,
            'componente' => 'marco_normativo',
            'nombre_componente' => 'Marco normativo',
            'pregunta_id' => 'p001',
            'pregunta' => '¿Cuenta con Bando Municipal vigente?',
            'respuesta' => 'si',
            'justificacion' => 'Evidencia de prueba.',
            'created_at' => '2026-12-31 10:00:00',
        ], $overrides));
    }

    public function testGuardaTodasLasRespuestasYObligatoriedadSinExponerlas(): void
    {
        $bloque = $this->config['bloques'][0];
        $q = $bloque['preguntas'];
        $answers = $this->respuestas();
        $answers[$q[0]['id']] = 'si';
        $answers[$q[1]['id']] = 'parcial';
        $answers[$q[2]['id']] = 'no';
        $answers[$q[3]['id']] = 'na';
        $notes = [
            $q[0]['id'] => 'Evidencia de Sí.',
            $q[1]['id'] => 'Observación de Parcialmente.',
            $q[2]['id'] => 'Observación de No.',
            $q[3]['id'] => '  Justificación de No aplica.  ',
            $q[4]['id'] => " \t\n ",
        ];
        $token = hash('sha256', 'sqlite-todas-las-respuestas');

        $response = $this->enviar($token, $answers, $notes);
        $response->assertStatus(200);
        $body = json_decode($response->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['ok']);
        foreach (['justificaciones', 'observaciones', 'justificacion', 'puntos', 'porcentaje', 'nivel'] as $key) {
            $this->assertArrayNotHasKey($key, $body);
        }

        $encuesta = $this->testDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $this->assertNotNull($encuesta);
        $this->assertSame(1, (int) $encuesta['modulo_justificaciones']);
        $this->assertSame(
            count($this->config['bloques']),
            $this->testDb->table('diagnostico_resultados')->where('encuesta_id', (int) $encuesta['id'])->countAllResults()
        );
        $rows = $this->testDb->table('diagnostico_justificaciones')->where('encuesta_id', (int) $encuesta['id'])->orderBy('id')->get()->getResultArray();
        $this->assertCount(4, $rows);
        $porPregunta = [];
        foreach ($rows as $row) {
            $porPregunta[$row['pregunta_id']] = $row;
            $this->assertSame($bloque['clave'], $row['componente']);
            $this->assertSame($bloque['titulo'], $row['nombre_componente']);
            $this->assertSame($encuesta['fecha_registro'], $row['created_at']);
        }
        $this->assertSame('si', $porPregunta[$q[0]['id']]['respuesta']);
        $this->assertSame('Evidencia de Sí.', $porPregunta[$q[0]['id']]['justificacion']);
        $this->assertSame('parcial', $porPregunta[$q[1]['id']]['respuesta']);
        $this->assertSame('no', $porPregunta[$q[2]['id']]['respuesta']);
        $this->assertSame('na', $porPregunta[$q[3]['id']]['respuesta']);
        $this->assertSame('Justificación de No aplica.', $porPregunta[$q[3]['id']]['justificacion']);
        $this->assertSame($q[3]['texto'], $porPregunta[$q[3]['id']]['pregunta']);
        $this->assertArrayNotHasKey($q[4]['id'], $porPregunta);

        $retry = $this->enviar($token, $this->respuestas('no'), [$q[0]['id'] => 'Texto distinto en reintento.']);
        $retry->assertStatus(200);
        $retryBody = json_decode($retry->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($body['folio'], $retryBody['folio']);
        $this->assertSame(1, $this->testDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(4, $this->testDb->table('diagnostico_justificaciones')->countAllResults());
        $this->assertSame(
            'Evidencia de Sí.',
            $this->testDb->table('diagnostico_justificaciones')->where('pregunta_id', $q[0]['id'])->get()->getRow('justificacion')
        );

        $envio = $this->withSession(['diagnostico_auth' => true])->get('diagnostico/envio/' . $token);
        $envio->assertStatus(200);
        $envioBody = json_decode($envio->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('justificaciones', $envioBody);
        $this->assertArrayNotHasKey('justificacion', $envioBody);
    }

    public function testRechazaNoAplicaYJustificacionesInvalidas(): void
    {
        $primera = $this->config['bloques'][0]['preguntas'][0]['id'];
        $answersNa = $this->respuestas();
        $answersNa[$primera] = 'na';
        $casos = [
            'na_sin_justificacion' => [$answersNa, []],
            'na_solo_espacios' => [$answersNa, [$primera => "  \t\n "]],
            'pregunta_inexistente' => [$this->respuestas(), ['p999' => 'Texto no válido']],
            'longitud_excedida' => [$this->respuestas(), [$primera => str_repeat('x', 2001)]],
            'justificacion_no_texto' => [$this->respuestas(), [$primera => ['texto']]],
        ];
        foreach ($casos as $nombre => [$answers, $notes]) {
            $response = $this->enviar(hash('sha256', 'sqlite-invalido-' . $nombre), $answers, $notes);
            $response->assertStatus(422);
            $this->assertSame(0, $this->testDb->table('diagnostico_encuestas')->countAllResults(), $nombre);
            $this->assertSame(0, $this->testDb->table('diagnostico_resultados')->countAllResults(), $nombre);
            $this->assertSame(0, $this->testDb->table('diagnostico_justificaciones')->countAllResults(), $nombre);
        }
    }

    public function testRevierteEncuestaYResultadosSiFallaJustificacion(): void
    {
        $this->testDb->query('DROP TABLE diagnostico_justificaciones');
        $primera = $this->config['bloques'][0]['preguntas'][0]['id'];
        $response = $this->enviar(hash('sha256', 'sqlite-rollback-justificacion'), $this->respuestas(), [$primera => 'Nota que fuerza inserción.']);
        $response->assertStatus(500);
        $this->assertSame(0, $this->testDb->table('diagnostico_encuestas')->countAllResults());
        $this->assertSame(0, $this->testDb->table('diagnostico_resultados')->countAllResults());
    }

    public function testRutasAdministrativasRequierenSesionAdmin(): void
    {
        $this->get('diagnostico/admin/justificaciones')->assertRedirect();
        $this->withSession(['diagnostico_auth' => true])->get('diagnostico/admin/justificaciones')->assertRedirect();
        $this->withHeaders(['Accept' => 'application/json'])->get('diagnostico/admin/justificaciones/datos')->assertStatus(401);
        $this->withHeaders(['Accept' => 'application/json'])
            ->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/admin/justificaciones/datos')
            ->assertStatus(401);
    }

    public function testConsultaAdministrativaConFiltrosIndicadoresYPaginacion(): void
    {
        $a = $this->insertarEncuesta([
            'token' => hash('sha256', 'sqlite-consulta-a'),
            'version' => 'v1',
            'cve_estado' => '09',
            'estado' => 'Ciudad de México',
            'cve_municipio' => '09003',
            'municipio' => 'Coyoacán',
            'presidente_municipal' => 'Persona A',
            'fecha_registro' => '2026-12-30 10:00:00',
        ]);
        $b = $this->insertarEncuesta([
            'token' => hash('sha256', 'sqlite-consulta-b'),
            'version' => 'v2',
            'cve_estado' => '04',
            'estado' => 'Campeche',
            'cve_municipio' => '04002',
            'municipio' => 'Campeche',
            'presidente_municipal' => 'Persona B',
            'fecha_registro' => '2026-12-31 11:00:00',
        ]);
        $this->insertarJustificacion($a, ['respuesta' => 'si', 'justificacion' => 'Bando publicado.']);
        $this->insertarJustificacion($a, [
            'componente' => 'organizacion_personal', 'nombre_componente' => 'Organización y personal',
            'pregunta_id' => 'p013', 'pregunta' => '¿Existe un área coordinadora?',
            'respuesta' => 'parcial', 'justificacion' => 'Área con personal insuficiente.',
        ]);
        $this->insertarJustificacion($a, [
            'componente' => 'infraestructura', 'nombre_componente' => 'Infraestructura',
            'pregunta_id' => 'p028', 'pregunta' => '¿Existen instalaciones específicas?',
            'respuesta' => 'no', 'justificacion' => 'Sin espacios exclusivos.',
        ]);
        $this->insertarJustificacion($b, [
            'pregunta_id' => 'p001', 'respuesta' => 'na',
            'justificacion' => 'No existe el área en este municipio.',
            'pregunta' => '¿Existe normativa?',
        ]);

        $get = function (string $query = '') {
            return $this->withSession(['diagnostico_admin_auth' => true])
                ->get('diagnostico/admin/justificaciones/datos' . ($query !== '' ? '?' . $query : ''));
        };

        $all = $get();
        $all->assertStatus(200);
        $data = json_decode($all->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(4, $data['total']);
        $this->assertSame([
            'total_observaciones' => 4,
            'total_na' => 1,
            'total_si' => 1,
            'total_parcial' => 1,
            'total_no' => 1,
        ], $data['indicadores']);

        $filtered = $get('estado=09&respuesta=parcial&componente=organizacion_personal&version=v1&desde=2026-12-30&hasta=2026-12-30');
        $filtered->assertStatus(200);
        $filteredData = json_decode($filtered->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $filteredData['total']);
        $this->assertSame($a, $filteredData['rows'][0]['folio']);
        $this->assertSame('Área con personal insuficiente.', $filteredData['rows'][0]['justificacion']);
        $this->assertSame(1, $filteredData['indicadores']['total_observaciones']);
        $this->assertSame(0, $filteredData['indicadores']['total_si']);

        $byText = json_decode($get('q=' . rawurlencode('exclusivos'))->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $byText['total']);
        $this->assertSame('Sin espacios exclusivos.', $byText['rows'][0]['justificacion']);

        $byFolio = json_decode($get('folio=' . $b)->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $byFolio['total']);
        $this->assertSame($b, $byFolio['rows'][0]['folio']);

        $html = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/justificaciones?estado=09&respuesta=si');
        $html->assertStatus(200);
        $body = html_entity_decode($html->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Justificaciones y observaciones', $body);
        $this->assertStringContainsString('id="justificaciones-filters"', $body);
        $this->assertStringContainsString('value="09" selected', $body);
        $this->assertStringContainsString('value="si" selected', $body);
        $this->assertStringContainsString('Coyoacán', $body);

        $xss = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/justificaciones?q=' . rawurlencode('<script>alert(1)</script>'));
        $xss->assertStatus(200);
        $xssHtml = $xss->getBody();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $xssHtml);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $xssHtml);

        $jsonAlias = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/justificaciones?formato=json&respuesta=na');
        $jsonAlias->assertStatus(200);
        $aliasData = json_decode($jsonAlias->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $aliasData['total']);
        $this->assertSame('na', $aliasData['rows'][0]['respuesta']);
    }

    public function testPaginaVeinteRegistrosPorPaginaEnSQLite(): void
    {
        $encuesta = $this->insertarEncuesta(['token' => hash('sha256', 'sqlite-paginacion')]);
        for ($i = 1; $i <= 23; $i++) {
            $this->insertarJustificacion($encuesta, [
                'componente' => sprintf('componente_%02d', $i),
                'nombre_componente' => 'Componente ' . $i,
                'pregunta_id' => sprintf('p%03d', $i),
                'pregunta' => 'Pregunta ' . $i,
                'respuesta' => $i % 3 === 0 ? 'na' : ($i % 2 === 0 ? 'parcial' : 'si'),
                'justificacion' => 'Observación ' . $i,
            ]);
        }
        $page1 = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/justificaciones/datos?page=1');
        $page1->assertStatus(200);
        $first = json_decode($page1->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $page2 = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/justificaciones/datos?page=2');
        $page2->assertStatus(200);
        $second = json_decode($page2->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(23, $first['total']);
        $this->assertSame(2, $first['pages']);
        $this->assertSame(20, $first['per_page']);
        $this->assertSame(1, $first['page']);
        $this->assertCount(20, $first['rows']);
        $this->assertSame(2, $second['page']);
        $this->assertCount(3, $second['rows']);
        $ids = array_merge(array_column($first['rows'], 'id'), array_column($second['rows'], 'id'));
        $this->assertCount(23, array_unique($ids));
    }

    public function testDetalleAgrupaEscapaXssYDescribeHistoricas(): void
    {
        $config = $this->config;
        $primera = $config['bloques'][0]['preguntas'][0];
        $segunda = $config['bloques'][0]['preguntas'][1];
        $tercera = $config['bloques'][1]['preguntas'][0];
        $respuestas = $this->respuestas();
        $respuestas[$primera['id']] = 'si';
        $respuestas[$segunda['id']] = 'na';
        $respuestas[$tercera['id']] = 'parcial';
        $notas = [
            $primera['id'] => 'Evidencia <script>alert("xss")</script> con ñandú.',
            $segunda['id'] => 'No aplica <img src=x onerror=alert(1)> & revisión.',
            $tercera['id'] => 'Observación parcial.',
        ];
        $token = hash('sha256', 'sqlite-detalle');
        $this->enviar($token, $respuestas, $notas)->assertStatus(200);
        $encuesta = $this->testDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $id = (int) $encuesta['id'];

        $index = $this->withSession(['diagnostico_admin_auth' => true])->get('diagnostico/admin');
        $index->assertStatus(200);
        $this->assertStringContainsString('Justificaciones y observaciones', $index->getBody());
        $this->assertStringContainsString('diagnostico/admin/justificaciones', $index->getBody());

        $detalle = $this->withSession(['diagnostico_admin_auth' => true])->get('diagnostico/admin/detalle/' . $id);
        $detalle->assertStatus(200);
        $body = $detalle->getBody();
        $decoded = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Datos generales', $decoded);
        $this->assertStringContainsString('Concentrado de resultados', $decoded);
        $this->assertStringContainsString('Justificaciones y observaciones', $decoded);
        $this->assertStringContainsString('Validación administrativa', $decoded);
        $this->assertStringContainsString('2 componentes con registros', $decoded);
        $this->assertStringContainsString('2 observaciones · 1 justificación de No aplica', $decoded);
        $this->assertStringContainsString('1 observación · 0 justificaciones de No aplica', $decoded);
        $this->assertStringContainsString('diagnostico/admin/justificaciones?folio=' . $id, $body);
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $body);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $body);
        $this->assertStringContainsString('Evidencia <script>alert("xss")</script> con ñandú.', $decoded);
        $this->assertStringContainsString('No aplica <img src=x onerror=alert(1)> & revisión.', $decoded);

        $inicio = strpos($body, 'id="justificaciones-observaciones"');
        $fin = strpos($body, 'id="validacion-administrativa"');
        $this->assertNotFalse($inicio);
        $this->assertNotFalse($fin);
        $seccion = substr($body, $inicio, $fin - $inicio);
        $this->assertStringNotContainsString('<form', $seccion);
        $this->assertStringNotContainsString('<textarea', $seccion);
        $this->assertStringNotContainsString('Eliminar', $seccion);

        $historica = $this->insertarEncuesta([
            'token' => hash('sha256', 'sqlite-historica'),
            'fecha_registro' => '2026-12-01 09:00:00',
            'modulo_justificaciones' => 0,
        ]);
        $historicaResponse = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/detalle/' . $historica);
        $historicaResponse->assertStatus(200);
        $historicaBody = html_entity_decode($historicaResponse->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Encuesta histórica sin información documental disponible', $historicaBody);
        $this->assertStringNotContainsString('Esta encuesta no tiene observaciones ni justificaciones registradas', $historicaBody);

        $vacia = $this->insertarEncuesta([
            'token' => hash('sha256', 'sqlite-vacia'),
            'modulo_justificaciones' => 1,
        ]);
        $vaciaResponse = $this->withSession(['diagnostico_admin_auth' => true])
            ->get('diagnostico/admin/detalle/' . $vacia);
        $vaciaResponse->assertStatus(200);
        $vaciaBody = html_entity_decode($vaciaResponse->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Esta encuesta no tiene observaciones ni justificaciones registradas', $vaciaBody);
        $this->assertStringNotContainsString('Encuesta histórica sin información documental disponible', $vaciaBody);
    }

    public function testValidacionAdministrativaNoModificaJustificacionesNiPuntos(): void
    {
        $primera = $this->config['bloques'][0]['preguntas'][0]['id'];
        $token = hash('sha256', 'sqlite-validacion');
        $this->enviar($token, $this->respuestas(), [$primera => 'Observación original inmutable.'])->assertStatus(200);
        $encuesta = $this->testDb->table('diagnostico_encuestas')->where('token', $token)->get()->getRowArray();
        $id = (int) $encuesta['id'];
        $antes = $this->testDb->table('diagnostico_justificaciones')->where('encuesta_id', $id)->get()->getResultArray();

        $validar = $this->withSession(['diagnostico_admin_auth' => true])->post('diagnostico/admin/validar/' . $id, [
            'accion' => 'validar',
            'responsable_validacion' => 'Persona administradora',
            'observaciones_administrativas' => 'Comentario administrativo separado.',
            csrf_token() => csrf_hash(),
        ]);
        $validar->assertRedirect();
        $despuesEncuesta = $this->testDb->table('diagnostico_encuestas')->where('id', $id)->get()->getRowArray();
        $despues = $this->testDb->table('diagnostico_justificaciones')->where('encuesta_id', $id)->get()->getResultArray();
        $this->assertSame('validado', $despuesEncuesta['estado_validacion']);
        $this->assertSame('Comentario administrativo separado.', $despuesEncuesta['observaciones_administrativas']);
        $this->assertSame((int) $encuesta['puntos'], (int) $despuesEncuesta['puntos']);
        $this->assertSame((int) $encuesta['maximo_aplicable'], (int) $despuesEncuesta['maximo_aplicable']);
        $this->assertSame($antes, $despues);
    }
}
