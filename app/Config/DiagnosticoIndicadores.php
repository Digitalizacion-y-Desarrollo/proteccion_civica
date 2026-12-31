<?php

namespace App\Config;

final class DiagnosticoIndicadores
{
    /** Etiqueta, unidad y si admite decimales. */
    public const CAMPOS = [
        'sedes' => ['Número de sedes o inmuebles destinados a Justicia Cívica', 'Sedes', false],
        'superficie_total' => ['Superficie total del inmueble', 'm²', true],
        'superficie_justicia' => ['Superficie destinada exclusivamente a Justicia Cívica', 'm²', true],
        'salas_audiencia' => ['Número de salas de audiencia', 'Salas', false],
        'salas_mediacion' => ['Número de salas de mediación y conciliación', 'Salas', false],
        'espacios_atencion' => ['Número de espacios de atención ciudadana', 'Espacios', false],
        'capacidad_espera' => ['Capacidad total de las áreas de espera', 'Personas', false],
        'capacidad_resguardo' => ['Capacidad máxima de los espacios de resguardo temporal', 'Personas', false],
        'personal_total' => ['Número total de personas adscritas al Juzgado Cívico', 'Personas', false],
        'jueces_civicos' => ['Número de jueces cívicos', 'Personas', false],
        'secretarios' => ['Número de secretarios de acuerdos', 'Personas', false],
        'facilitadores' => ['Número de facilitadores de mediación y conciliación', 'Personas', false],
        'medicos' => ['Número de médicos', 'Personas', false],
        'psicologos_trabajadores' => ['Número de psicólogos y trabajadores sociales', 'Personas', false],
        'policias_procesales' => ['Número de policías procesales', 'Personas', false],
        'administrativos' => ['Número de servidores públicos administrativos y de apoyo', 'Personas', false],
        'equipos_computo' => ['Número de equipos de cómputo funcionales', 'Equipos', false],
        'camaras' => ['Número de cámaras operativas para grabación de audiencias', 'Cámaras', false],
        'presupuesto' => ['Presupuesto anual autorizado para Justicia Cívica', 'MXN', true],
        'infracciones_promedio' => ['Número promedio mensual de infracciones registradas', 'Infracciones/mes', true],
        'conflictos_promedio' => ['Número promedio mensual de conflictos comunitarios atendidos', 'Conflictos/mes', true],
        'audiencias_promedio' => ['Número promedio mensual de audiencias celebradas', 'Audiencias/mes', true],
        'mediaciones_anuales' => ['Número de procedimientos de mediación y conciliación concluidos durante el último año', 'Procedimientos/año', false],
        'tiempo_espera' => ['Tiempo promedio de espera para recibir atención', 'Minutos', true],
    ];
}
