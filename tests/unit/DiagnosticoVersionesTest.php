<?php

use App\Libraries\DiagnosticoConfig;
use App\Libraries\DiagnosticoVersiones;
use App\Libraries\DiagnosticoVersionException;
use CodeIgniter\Test\CIUnitTestCase;

require_once __DIR__ . '/../_support/DatabaseGuard.php';
require_once __DIR__ . '/../_support/DiagnosticoTestSeed.php';

final class DiagnosticoVersionesTest extends CIUnitTestCase
{
    public function testCriteriosAceptanClavesReordenadasSinAlterarLaEscala(): void
    {
        $criterios = DiagnosticoConfig::criteriosActuales();
        $criterios['escala'] = ['na' => 0, 'no' => 0, 'si' => 2, 'parcial' => 1];
        $criterios['niveles'] = ['Avanzado' => 90, 'Intermedio' => 75, 'Bajo' => 50, 'Crítico' => 25];
        $normalizados = DiagnosticoConfig::normalizarCriterios($criterios);
        $this->assertSame(DiagnosticoConfig::criteriosActuales(), $normalizados);
        $this->assertSame('Bajo', \App\Libraries\DiagnosticoCalculo::nivel(4, 10, $criterios));
        $criterios['escala']['si'] = '2';
        $this->expectException(InvalidArgumentException::class);
        DiagnosticoConfig::validarCriteriosEntrada($criterios);
    }

    public function testPublicacionDuplicacionConcurrenciaYExportacion(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $prefix = $db->getPrefix();
        $db->setPrefix('');
        DiagnosticoTestSeed::crearEsquemaFormulario($db);
        try {
            $service = new DiagnosticoVersiones($db);
            $base = $service->importarInicial();
            $this->assertTrue($base['creada']);
            $this->assertFalse($service->importarInicial()['creada']);
            $original = $base['version'];
            $copy = $service->duplicar((int) $original['id'], 'copia-prueba');
            $this->assertSame('borrador', $copy['estado']);
            $this->assertSame($original['configuracion']['bloques'], $copy['configuracion']['bloques']);
            $this->assertSame($original['configuracion']['criterios'], $copy['configuracion']['criterios']);
            $updatedConfig = $copy['configuracion'];
            $updatedConfig['nombre'] = 'Nombre modificado';
            $updated = $service->actualizarBorrador((int) $copy['id'], $updatedConfig, $copy['hash_configuracion']);
            try {
                $service->actualizarBorrador((int) $copy['id'], $updatedConfig, $copy['hash_configuracion']);
                $this->fail('Se aceptó una edición obsoleta.');
            } catch (DiagnosticoVersionException $e) {
                $this->assertSame(409, $e->status);
            }
            $published = $service->publicar((int) $updated['id']);
            $this->assertSame('publicado', $published['estado']);
            $this->assertSame('archivado', $service->obtener((int) $original['id'])['estado']);
            $export = $service->exportar((int) $published['id']);
            $this->assertArrayNotHasKey('encuestas', $export);
            $import = $service->importarJson(json_encode($export), ['nueva_version' => 'reimportada']);
            $this->assertSame('borrador', $import['estado']);
            $this->assertSame($export['bloques'], $import['configuracion']['bloques']);
            $this->assertSame($export['criterios'], $import['configuracion']['criterios']);
            $this->assertSame(DiagnosticoConfig::hash($import['configuracion']), $import['hash_configuracion']);
        } finally {
            DiagnosticoTestSeed::borrarEsquemaFormulario($db);
            $db->setPrefix($prefix);
        }
    }

    public function testPublicacionIncompletaConservaLaVersionActiva(): void
    {
        $db = db_connect();
        DatabaseGuard::assertIsolated($db);
        $prefix = $db->getPrefix();
        $db->setPrefix('');
        DiagnosticoTestSeed::crearEsquemaFormulario($db);
        try {
            $service = new DiagnosticoVersiones($db);
            $active = $service->importarInicial()['version'];
            $draft = $service->crearBorrador(['nombre' => 'Incompleto', 'version' => 'incompleto', 'tipo' => 'provisional', 'bloques' => []]);
            try {
                $service->publicar((int) $draft['id']);
                $this->fail('Se publicó un borrador incompleto.');
            } catch (DiagnosticoVersionException $e) {
                $this->assertSame(422, $e->status);
            }
            $this->assertSame((int) $active['id'], (int) $service->activa()['id']);
            $this->assertSame('borrador', $service->obtener((int) $draft['id'])['estado']);
        } finally {
            DiagnosticoTestSeed::borrarEsquemaFormulario($db);
            $db->setPrefix($prefix);
        }
    }
}
