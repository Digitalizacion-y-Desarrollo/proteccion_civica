<?php
namespace App\Config;

/** Criterios provisionales; actualizar al publicarse el instrumento oficial. */
final class DiagnosticoCriterios
{
    public const NIVELES = [
        'Crítico' => 25,
        'Bajo' => 50,
        'Intermedio' => 75,
        'Avanzado' => 90,
    ];
    public const UMBRAL_FORTALEZA = 75;
    public const MAX_SUGERENCIAS = 3;
}
