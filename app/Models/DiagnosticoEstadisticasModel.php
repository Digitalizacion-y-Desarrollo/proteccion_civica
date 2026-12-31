<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;

/** Consultas agregadas de lectura; nunca combina resultados con justificaciones. */
final class DiagnosticoEstadisticasModel
{
    public function __construct(private BaseConnection $db) {}

    private function base(array $f)
    {
        $q = $this->db->table('diagnostico_encuestas e')->where('e.version_id', $f['version_id']);
        if ($f['estado'] !== '') $q->where('e.cve_estado', $f['estado']);
        if ($f['municipio'] !== '') $q->where('e.cve_municipio', $f['municipio']);
        if ($f['desde'] !== '') $q->where('e.fecha_registro >=', $f['desde'] . ' 00:00:00');
        if ($f['hasta'] !== '') $q->where('e.fecha_registro <=', $f['hasta'] . ' 23:59:59');
        if ($f['validacion'] !== '') $q->where('e.estado_validacion', $f['validacion']);
        return $q;
    }

    public function resumen(array $f): array
    {
        return $this->base($f)->select(
            "COUNT(*) encuestas, COUNT(DISTINCT e.cve_estado) entidades, COUNT(DISTINCT e.cve_municipio) municipios,
            COALESCE(SUM(e.puntos),0) puntos, COALESCE(SUM(e.maximo_aplicable),0) maximo,
            COALESCE(SUM(CASE WHEN e.maximo_aplicable > 0 THEN 1 ELSE 0 END),0) aplicables,
            COALESCE(SUM(CASE WHEN e.maximo_aplicable = 0 THEN 1 ELSE 0 END),0) no_aplicables,
            COALESCE(SUM(CASE WHEN e.estado_validacion = 'validado' THEN 1 ELSE 0 END),0) validadas,
            COALESCE(SUM(CASE WHEN e.estado_validacion = 'pendiente' THEN 1 ELSE 0 END),0) pendientes,
            COALESCE(SUM(CASE WHEN e.modulo_justificaciones = 0 THEN 1 ELSE 0 END),0) sin_modulo",
            false
        )->get()->getRowArray() ?? [];
    }

    public function indicadores(array $f): array
    {
        return $this->base($f)->join('diagnostico_indicadores i', 'i.encuesta_id=e.id')
            ->select('i.indicador, COUNT(*) cantidad, SUM(i.valor) total, AVG(i.valor) promedio, MIN(i.valor) minimo, MAX(i.valor) maximo', false)
            ->groupBy('i.indicador')->get()->getResultArray();
    }

    public function municipios(array $f): array
    {
        return $this->base($f)->select(
            'e.cve_estado,e.cve_municipio,COUNT(*) encuestas,SUM(e.puntos) puntos,SUM(e.maximo_aplicable) maximo,'
            . "MAX(e.fecha_registro) ultima, SUM(CASE WHEN e.estado_validacion = 'validado' THEN 1 ELSE 0 END) validadas",
            false
        )->groupBy(['e.cve_estado', 'e.cve_municipio'])->get()->getResultArray();
    }

    public function componentes(array $f): array
    {
        return $this->base($f)->join('diagnostico_resultados r', 'r.encuesta_id=e.id')
            ->select('r.componente, SUM(r.puntos) puntos,SUM(r.maximo_aplicable) maximo,COUNT(DISTINCT e.id) encuestas,'
                . 'SUM(CASE WHEN r.maximo_aplicable > 0 THEN 1 ELSE 0 END) aplicables', false)
            ->groupBy('r.componente')->get()->getResultArray();
    }

    public function nivelesEncuestas(array $f): array
    {
        return $this->base($f)->select('e.puntos,e.maximo_aplicable,COUNT(*) cantidad', false)
            ->groupBy(['e.puntos', 'e.maximo_aplicable'])->get()->getResultArray();
    }

    public function observaciones(array $f): array
    {
        return $this->base($f)->join('diagnostico_justificaciones j', 'j.encuesta_id=e.id')
            ->select('j.componente,j.respuesta,COUNT(*) cantidad,COUNT(DISTINCT e.id) encuestas', false)
            ->groupBy(['j.componente', 'j.respuesta'])->get()->getResultArray();
    }

    public function encuestasConObservaciones(array $f): int
    {
        $row = $this->base($f)->join('diagnostico_justificaciones j', 'j.encuesta_id=e.id')
            ->select('COUNT(DISTINCT e.id) cantidad', false)->get()->getRowArray();
        return (int) ($row['cantidad'] ?? 0);
    }

    public function noVinculadas(): int
    {
        return (int) $this->db->table('diagnostico_encuestas')->where('version_id', null)->countAllResults();
    }
}
