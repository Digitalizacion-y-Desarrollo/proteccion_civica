<?php

namespace App\Libraries;

use App\Config\DiagnosticoCriterios;
use InvalidArgumentException;

final class DiagnosticoCalculo
{
    public static function calcular(
        array $bloques,
        array $respuestas,
        array $justificaciones,
        ?array $criterios = null
    ): array {
        $valores = ['si' => 2, 'parcial' => 1, 'no' => 0, 'na' => 0];
        $excluirNa = true;
        if (is_array($criterios)) {
            if (isset($criterios['escala']) && is_array($criterios['escala'])) {
                $valores = $criterios['escala'];
            }
            $excluirNa = ($criterios['excluir_na'] ?? true) !== false;
        }
        $resultados = [];
        $total = 0;
        $maximo = 0;
        $ids = [];

        foreach ($bloques as $bloque) {
            $puntos = 0;
            $max = 0;
            foreach ($bloque['preguntas'] as $pregunta) {
                $id = $pregunta['id'];
                if (isset($ids[$id])) {
                    throw new InvalidArgumentException('Identificador de pregunta repetido en la configuración: ' . $id);
                }
                $ids[$id] = true;
                $respuesta = $respuestas[$id] ?? null;
                if (! is_string($respuesta) || ! array_key_exists($respuesta, $valores)) {
                    throw new InvalidArgumentException('Falta una respuesta válida: ' . $id);
                }
                if ($respuesta === 'na') {
                    $justificacion = $justificaciones[$id] ?? null;
                    if ($excluirNa && (! is_string($justificacion) || trim($justificacion) === '')) {
                        throw new InvalidArgumentException('Justifica la respuesta No aplica: ' . $id);
                    }
                    if ($excluirNa) {
                        continue;
                    }
                }
                $puntos += (int) $valores[$respuesta];
                $max += 2;
            }
            $resultados[] = [
                'componente' => $bloque['clave'],
                'nombre_componente' => $bloque['titulo'],
                'preguntas_total' => count($bloque['preguntas']),
                'puntos' => $puntos,
                'maximo_aplicable' => $max,
            ];
            $total += $puntos;
            $maximo += $max;
        }

        $idsLista = array_keys($ids);
        if (count($respuestas) !== count($idsLista) || array_diff(array_keys($respuestas), $idsLista)) {
            throw new InvalidArgumentException('El cuestionario no corresponde a la versión vigente.');
        }
        foreach ($justificaciones as $id => $texto) {
            if (! isset($ids[$id]) || ! is_string($texto) || mb_strlen($texto) > 2000) {
                throw new InvalidArgumentException('Observación no válida: ' . $id);
            }
        }

        return [
            'resultados' => $resultados,
            'puntos' => $total,
            'maximo_aplicable' => $maximo,
            'porcentaje' => self::porcentaje($total, $maximo),
            'nivel' => self::nivel($total, $maximo, $criterios),
        ];
    }

    public static function porcentaje(int $puntos, int $maximo): ?float
    {
        return $maximo === 0 ? null : round(100 * $puntos / $maximo, 2);
    }

    public static function nivel(int $puntos, int $maximo, ?array $criterios = null): string
    {
        if ($maximo === 0) {
            return 'Sin evaluación aplicable';
        }
        $porcentaje = 100 * $puntos / $maximo;
        $niveles = is_array($criterios['niveles'] ?? null)
            ? $criterios['niveles']
            : DiagnosticoCriterios::NIVELES;
        asort($niveles, SORT_NUMERIC);
        foreach ($niveles as $nivel => $limite) {
            if ($porcentaje <= (float) $limite) {
                return (string) $nivel;
            }
        }

        return 'Consolidado';
    }

    /** @return array{fortalezas: list<string>, areas_mejora: list<string>} */
    public static function sugerencias(array $resultados, ?array $criterios = null): array
    {
        $umbral = is_numeric($criterios['umbral_fortaleza'] ?? null)
            ? (int) $criterios['umbral_fortaleza']
            : DiagnosticoCriterios::UMBRAL_FORTALEZA;
        $maximo = is_numeric($criterios['max_sugerencias'] ?? null)
            ? max(0, (int) $criterios['max_sugerencias'])
            : DiagnosticoCriterios::MAX_SUGERENCIAS;

        $evaluados = array_values(array_filter($resultados, static fn ($r) => (int) $r['maximo_aplicable'] > 0));
        usort($evaluados, static function ($a, $b) {
            $comparacion = ((int) $b['puntos'] * (int) $a['maximo_aplicable'])
                <=> ((int) $a['puntos'] * (int) $b['maximo_aplicable']);
            return $comparacion ?: strcmp((string) $a['componente'], (string) $b['componente']);
        });

        $fortalezas = [];
        $mejoras = [];
        foreach ($evaluados as $r) {
            $nombre = (string) $r['nombre_componente'];
            if (100 * $r['puntos'] > $umbral * $r['maximo_aplicable']) {
                $fortalezas[] = $nombre;
            } else {
                $mejoras[] = $r;
            }
        }
        usort($mejoras, static function ($a, $b) {
            $comparacion = ((int) $a['puntos'] * (int) $b['maximo_aplicable'])
                <=> ((int) $b['puntos'] * (int) $a['maximo_aplicable']);
            return $comparacion ?: strcmp((string) $a['componente'], (string) $b['componente']);
        });

        return [
            'fortalezas' => array_slice($fortalezas, 0, $maximo),
            'areas_mejora' => array_map(static fn ($r) => (string) $r['nombre_componente'],
                array_slice($mejoras, 0, $maximo)),
        ];
    }
}
