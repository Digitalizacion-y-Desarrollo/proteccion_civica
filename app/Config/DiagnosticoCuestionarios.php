<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Límites y vigencias configurables del módulo de cuestionarios.
 */
class DiagnosticoCuestionarios extends BaseConfig
{
    public int $maxBloques = 50;
    public int $maxPreguntas = 500;
    public int $maxPreguntasPorBloque = 200;
    public int $maxBytesImportacion = 2097152;
    public int $maxLongitudNombre = 150;
    public int $maxLongitudVersion = 100;
    public int $maxLongitudDescripcion = 2000;
    public int $maxLongitudTituloComponente = 150;
    public int $maxLongitudClaveComponente = 80;
    public int $maxLongitudIdPregunta = 50;
    public int $maxLongitudTextoPregunta = 2000;
    public int $vigenciaCapturaMinutos = 240;

    public function __construct()
    {
        parent::__construct();

        $env = static fn (string $key, int $default): int => (int) (env($key, $default) ?: $default);
        $this->maxBloques = max(1, $env('diagnostico.maxBloques', $this->maxBloques));
        $this->maxPreguntas = max(1, $env('diagnostico.maxPreguntas', $this->maxPreguntas));
        $this->maxPreguntasPorBloque = max(1, $env('diagnostico.maxPreguntasPorBloque', $this->maxPreguntasPorBloque));
        $this->maxBytesImportacion = max(1024, $env('diagnostico.maxBytesImportacion', $this->maxBytesImportacion));
        $this->vigenciaCapturaMinutos = max(1, $env('diagnostico.vigenciaCapturaMinutos', $this->vigenciaCapturaMinutos));
    }
}
