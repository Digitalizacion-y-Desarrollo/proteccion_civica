<?php

namespace App\Libraries;

use App\Models\DiagnosticoEstadisticasModel;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;

final class DiagnosticoEstadisticas
{
    public function __construct(private BaseConnection $db) {}

    public function consultar(array $entrada): array
    {
        $id = filter_var($entrada['version_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new InvalidArgumentException('Selecciona una versión válida.');
        $version = (new DiagnosticoVersiones($this->db))->obtener($id);
        if (!$version || !in_array($version['estado'], ['publicado', 'archivado'], true)
            || !hash_equals((string) $version['hash_configuracion'], DiagnosticoConfig::hash($version['configuracion']))) {
            throw new InvalidArgumentException('La versión no está disponible o no supera la verificación de integridad.');
        }
        $territorio = new DiagnosticoTerritorio();
        $estados = DiagnosticoTerritorio::estados();
        $f = ['version_id' => $id];
        foreach (['estado', 'municipio', 'desde', 'hasta', 'validacion'] as $key) {
            $value = $entrada[$key] ?? '';
            if (!is_string($value)) throw new InvalidArgumentException('Filtro no válido.');
            $f[$key] = trim($value);
        }
        if ($f['estado'] !== '' && !isset($estados[$f['estado']])) throw new InvalidArgumentException('Entidad no válida.');
        if ($f['municipio'] !== '' && ($f['estado'] === '' || !isset($territorio->municipios($f['estado'])[$f['municipio']]))) {
            throw new InvalidArgumentException('Municipio no válido para la entidad.');
        }
        foreach (['desde', 'hasta'] as $key) {
            if ($f[$key] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $f[$key])
                || !checkdate((int) substr($f[$key], 5, 2), (int) substr($f[$key], 8, 2), (int) substr($f[$key], 0, 4)))) {
                throw new InvalidArgumentException('Fecha no válida.');
            }
        }
        if ($f['desde'] !== '' && $f['hasta'] !== '' && $f['desde'] > $f['hasta']) throw new InvalidArgumentException('La fecha inicial es posterior a la fecha final.');
        if (!in_array($f['validacion'], ['', 'validado', 'pendiente'], true)) throw new InvalidArgumentException('Estado de validación no válido.');

        $model = new DiagnosticoEstadisticasModel($this->db);
        $resumen = array_map('intval', $model->resumen($f));
        $municipios = $model->municipios($f);
        $criterios = $version['configuracion']['criterios'];
        $catalogo = [];
        foreach ($estados as $clave => $nombre) {
            $clave = (string) $clave;
            if ($f['estado'] === '' || $f['estado'] === $clave) $catalogo[$clave] = $territorio->municipios($clave);
        }
        $denominadorMunicipal = $f['municipio'] !== '' ? 1 : array_sum(array_map('count', $catalogo));
        $denominadorEstatal = $f['estado'] !== '' ? 1 : count($estados);
        $resumen['cobertura_estatal'] = $this->porcentaje($resumen['entidades'], $denominadorEstatal);
        $resumen['cobertura_municipal'] = $this->porcentaje($resumen['municipios'], $denominadorMunicipal);
        $resumen['catalogo_estados'] = $denominadorEstatal;
        $resumen['catalogo_municipios'] = $denominadorMunicipal;
        $resumen['encuestas_por_municipio'] = $resumen['municipios'] ? round($resumen['encuestas'] / $resumen['municipios'], 2) : null;
        $resumen['cumplimiento'] = $this->porcentaje($resumen['puntos'], $resumen['maximo']);
        $resumen['nivel'] = $resumen['encuestas'] ? DiagnosticoCalculo::nivel($resumen['puntos'], $resumen['maximo'], $criterios) : 'Sin datos';
        $resumen['porcentaje_validadas'] = $this->porcentaje($resumen['validadas'], $resumen['encuestas']);
        $resumen['porcentaje_pendientes'] = $this->porcentaje($resumen['pendientes'], $resumen['encuestas']);
        $municipalSum = 0;
        $municipalCount = 0;
        $nivelesMunicipio = [];
        foreach ($municipios as &$m) {
            foreach (['encuestas', 'puntos', 'maximo', 'validadas'] as $key) $m[$key] = (int) $m[$key];
            $m['nombre'] = $catalogo[$m['cve_estado']][$m['cve_municipio']] ?? $m['cve_municipio'];
            $m['estado'] = $estados[$m['cve_estado']] ?? $m['cve_estado'];
            $m['porcentaje'] = $this->porcentaje($m['puntos'], $m['maximo']);
            $m['nivel'] = DiagnosticoCalculo::nivel($m['puntos'], $m['maximo'], $criterios);
            $nivelesMunicipio[$m['nivel']] = ($nivelesMunicipio[$m['nivel']] ?? 0) + 1;
            if ($m['maximo'] > 0) { $municipalSum += 100 * $m['puntos'] / $m['maximo']; $municipalCount++; }
        }
        unset($m);
        $resumen['promedio_municipal'] = $municipalCount ? round($municipalSum / $municipalCount, 2) : null;
        $nivelesEncuesta = [];
        foreach ($model->nivelesEncuestas($f) as $row) {
            $nivel = DiagnosticoCalculo::nivel((int) $row['puntos'], (int) $row['maximo_aplicable'], $criterios);
            $nivelesEncuesta[$nivel] = ($nivelesEncuesta[$nivel] ?? 0) + (int) $row['cantidad'];
        }
        $acumulados = array_column($model->componentes($f), null, 'componente');
        $componentes = [];
        foreach ($version['configuracion']['bloques'] as $bloque) {
            $row = $acumulados[$bloque['clave']] ?? [];
            $puntos = (int) ($row['puntos'] ?? 0);
            $maximo = (int) ($row['maximo'] ?? 0);
            $componentes[] = [
                'componente' => $bloque['clave'], 'nombre_componente' => $bloque['titulo'],
                'puntos' => $puntos, 'maximo_aplicable' => $maximo,
                'encuestas' => (int) ($row['encuestas'] ?? 0), 'aplicables' => (int) ($row['aplicables'] ?? 0),
                'porcentaje' => $this->porcentaje($puntos, $maximo),
                'nivel' => $row === [] ? 'Sin datos' : DiagnosticoCalculo::nivel($puntos, $maximo, $criterios),
            ];
        }
        $observaciones = ['total' => 0, 'respuestas' => [], 'componentes' => [], 'encuestas' => $model->encuestasConObservaciones($f)];
        foreach ($model->observaciones($f) as $row) {
            $n = (int) $row['cantidad'];
            $observaciones['total'] += $n;
            $observaciones['respuestas'][$row['respuesta']] = ($observaciones['respuestas'][$row['respuesta']] ?? 0) + $n;
            $observaciones['componentes'][$row['componente']] = ($observaciones['componentes'][$row['componente']] ?? 0) + $n;
        }
        $indicadores = array_column($model->indicadores($f), null, 'indicador');
        $metricas = [];
        foreach (\App\Config\DiagnosticoIndicadores::CAMPOS as $clave => [$etiqueta, $unidad]) {
            $row = $indicadores[$clave] ?? [];
            $metricas[] = ['etiqueta' => $etiqueta, 'unidad' => $unidad, 'cantidad' => (int) ($row['cantidad'] ?? 0),
                'total' => $row['total'] ?? null, 'promedio' => $row['promedio'] ?? null,
                'minimo' => $row['minimo'] ?? null, 'maximo' => $row['maximo'] ?? null];
        }
        return [
            'filtros' => $f, 'version' => ['id' => $id, 'version' => $version['version'], 'nombre' => $version['nombre']],
            'resumen' => $resumen, 'componentes' => $componentes,
            'niveles' => ['encuesta' => $nivelesEncuesta, 'municipio' => $nivelesMunicipio],
            'sugerencias' => DiagnosticoCalculo::sugerencias($componentes, $criterios),
            'observaciones' => $observaciones, 'no_vinculadas' => $model->noVinculadas(), 'indicadores' => $metricas,
        ];
    }

    private function porcentaje(int $puntos, int $maximo): ?float
    {
        return $maximo > 0 ? round(100 * $puntos / $maximo, 2) : null;
    }
}
