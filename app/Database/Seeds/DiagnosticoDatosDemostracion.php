<?php

namespace App\Database\Seeds;

use App\Libraries\DiagnosticoCalculo;
use App\Libraries\DiagnosticoConfig;
use App\Libraries\DiagnosticoTerritorio;
use App\Libraries\DiagnosticoVersiones;
use CodeIgniter\Database\Seeder;
use RuntimeException;
use Throwable;

/**
 * Datos visiblemente ficticios para la base local de desarrollo.
 * Sin confirmación explícita únicamente inspecciona; nunca modifica esquemas.
 */
final class DiagnosticoDatosDemostracion extends Seeder
{
    private const MARCA = 'DATOS FICTICIOS - DEMOSTRACION ESTADISTICAS';

    public function run()
    {
        $db = $this->db;
        if (ENVIRONMENT !== 'development' || $db->DBDriver !== 'MySQLi'
            || !in_array(strtolower((string) $db->hostname), ['localhost', '127.0.0.1', '::1'], true)
            || $db->database !== 'formulario_proteccion') {
            throw new RuntimeException('Operación limitada a MySQL local y la base de desarrollo formulario_proteccion.');
        }
        foreach (['diagnostico_versiones', 'diagnostico_encuestas', 'diagnostico_resultados', 'diagnostico_justificaciones'] as $table) {
            if (!$db->tableExists($table)) throw new RuntimeException('Falta la tabla requerida: ' . $table . '. No se modificaron datos.');
        }
        foreach (['version_id', 'modulo_justificaciones', 'nombre_cargo', 'estado_validacion'] as $field) {
            if (!$db->fieldExists($field, 'diagnostico_encuestas')) throw new RuntimeException('Falta la columna requerida: ' . $field . '. No se modificaron datos.');
        }
        $version = (new DiagnosticoVersiones($db))->activa();
        if (!$version) {
            $rows = $db->table('diagnostico_versiones')->select('id,version,estado')->get()->getResultArray();
            foreach ($rows as $row) echo 'Versión #' . $row['id'] . ': ' . ($row['version'] ?? '(sin identificador)') . ' [' . $row['estado'] . ']' . PHP_EOL;
            throw new RuntimeException('No hay una versión publicada. No se modificaron datos.');
        }
        if (!hash_equals((string) $version['hash_configuracion'], DiagnosticoConfig::hash($version['configuracion']))) {
            throw new RuntimeException('La versión publicada no supera la comprobación de integridad. No se modificaron datos.');
        }
        $existentes = (int) $db->table('diagnostico_encuestas')->where('version_id', $version['id'])
            ->where('nombre_cargo', self::MARCA)->countAllResults();
        echo 'Base: ' . $db->database . PHP_EOL;
        echo 'Versión publicada: ' . $version['version'] . PHP_EOL;
        echo 'Encuestas de demostración existentes para esta versión: ' . $existentes . PHP_EOL;
        if (getenv('DIAGNOSTICO_CONFIRMAR_DEMO') !== 'SI') {
            echo "Inspección únicamente: no se modificaron datos.\n";
            return;
        }
        if ($existentes > 0) {
            echo "Ya existe un lote de demostración para esta versión; no se insertaron duplicados.\n";
            return;
        }
        $territorio = new DiagnosticoTerritorio();
        $estados = array_slice(DiagnosticoTerritorio::estados(), 0, 8, true);
        $lugares = [];
        foreach ($estados as $clave => $nombre) {
            foreach (array_slice($territorio->municipios((string) $clave), 0, 4, true) as $codigo => $municipio) {
                $lugares[] = ['estado_id' => (string) $clave, 'estado' => $nombre, 'municipio_id' => (string) $codigo, 'municipio' => $municipio];
            }
        }
        if (count($lugares) < 8) throw new RuntimeException('Catálogo territorial insuficiente; no se modificaron datos.');

        $db->transBegin();
        try {
            $totalObservaciones = 0;
            for ($i = 0; $i < 48; $i++) {
                $lugar = $lugares[$i % count($lugares)];
                $fecha = date('Y-m-d H:i:s', strtotime('-' . (47 - $i) . ' days'));
                $respuestas = [];
                $observaciones = [];
                $n = 0;
                foreach ($version['configuracion']['bloques'] as $bloque) {
                    foreach ($bloque['preguntas'] as $pregunta) {
                        $n++;
                        $patron = ($n * 7 + $i * 13) % 100;
                        $umbral = [15, 35, 55, 75, 95][$i % 5];
                        $respuesta = $i === 0 || $patron % 19 === 0 ? 'na'
                            : ($patron < $umbral ? 'si' : ($patron < $umbral + 18 ? 'parcial' : 'no'));
                        $respuestas[$pregunta['id']] = $respuesta;
                        if ($respuesta === 'na' || ($n + $i) % 27 === 0) {
                            $observaciones[$pregunta['id']] = 'DATOS FICTICIOS: observación de demostración, sin evidencia real.';
                        }
                    }
                }
                $calc = DiagnosticoCalculo::calcular($version['configuracion']['bloques'], $respuestas, $observaciones, $version['configuracion']['criterios']);
                $validada = $i % 3 === 0;
                $db->table('diagnostico_encuestas')->insert([
                    'token' => bin2hex(random_bytes(32)), 'version_id' => (int) $version['id'], 'version' => $version['version'],
                    'cve_estado' => $lugar['estado_id'], 'estado' => $lugar['estado'],
                    'cve_municipio' => $lugar['municipio_id'], 'municipio' => $lugar['municipio'],
                    'puntos' => $calc['puntos'], 'maximo_aplicable' => $calc['maximo_aplicable'],
                    'fecha_registro' => $fecha, 'presidente_municipal' => 'DATOS FICTICIOS - sin titular real',
                    'nombre_cargo' => self::MARCA, 'modulo_justificaciones' => 1,
                    'estado_validacion' => $validada ? 'validado' : 'pendiente',
                    'responsable_validacion' => $validada ? 'DATOS FICTICIOS' : null,
                    'fecha_validacion' => $validada ? substr($fecha, 0, 10) : null,
                ]);
                $id = (int) $db->insertID();
                foreach ($calc['resultados'] as $resultado) {
                    $db->table('diagnostico_resultados')->insert(['encuesta_id' => $id] + $resultado);
                }
                foreach ($version['configuracion']['bloques'] as $bloque) {
                    foreach ($bloque['preguntas'] as $pregunta) {
                        if (!isset($observaciones[$pregunta['id']])) continue;
                        $db->table('diagnostico_justificaciones')->insert([
                            'encuesta_id' => $id, 'componente' => $bloque['clave'], 'nombre_componente' => $bloque['titulo'],
                            'pregunta_id' => $pregunta['id'], 'pregunta' => $pregunta['texto'],
                            'respuesta' => $respuestas[$pregunta['id']], 'justificacion' => $observaciones[$pregunta['id']],
                            'created_at' => $fecha,
                        ]);
                        $totalObservaciones++;
                    }
                }
            }
            if (!$db->transStatus() || !$db->transCommit()) throw new RuntimeException('No se pudo completar la transacción.');
            echo 'Insertadas 48 encuestas ficticias y ' . $totalObservaciones . " observaciones ficticias.\n";
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
