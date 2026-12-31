<?php
namespace App\Libraries;

use RuntimeException;

final class DiagnosticoTerritorio
{
    private static function catalogo(): array
    {
        static $estados = null;
        if ($estados !== null) return $estados;

        $archivo = APPPATH . 'Config/estados_municipios.json';
        if (!is_file($archivo)) throw new RuntimeException('Falta el catálogo territorial.');
        $datos = json_decode(file_get_contents($archivo), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($datos['estados'] ?? null)) throw new RuntimeException('El catálogo territorial tiene un formato inesperado.');

        return $estados = $datos['estados'];
    }

    public static function estados(): array
    {
        $lista = [];
        foreach (self::catalogo() as $clave => $datos) {
            if (is_array($datos) && is_string($datos['nombre'] ?? null)) {
                $lista[$clave] = $datos['nombre'];
            }
        }
        return $lista;
    }

    public function municipios(string $estado): array
    {
        $datos = self::catalogo()[$estado] ?? null;
        if (!is_array($datos)) throw new RuntimeException('Entidad no válida.');

        $municipios = $datos['municipios'] ?? null;
        if (!is_array($municipios)) throw new RuntimeException('El catálogo territorial tiene un formato inesperado.');

        $lista = [];
        foreach ($municipios as $clave => $municipio) {
            $nombre = $municipio['nombre'] ?? null;
            if (preg_match('/^' . preg_quote($estado, '/') . '[0-9]{3}$/D', (string) $clave)
                && is_string($nombre) && trim($nombre) !== '') {
                $lista[$clave] = $nombre;
            }
        }
        if (!$lista) throw new RuntimeException('El catálogo territorial está vacío o tiene un formato inesperado.');
        asort($lista, SORT_NATURAL | SORT_FLAG_CASE);
        return $lista;
    }

    public function titulares(string $estado): array
    {
        $datos = self::catalogo()[$estado] ?? null;
        if (!is_array($datos)) throw new RuntimeException('Entidad no válida.');

        $lista = [];
        foreach ($datos['municipios'] ?? [] as $clave => $municipio) {
            if (is_array($municipio) && is_string($municipio['titular'] ?? null)) {
                $lista[$clave] = $municipio['titular'];
            }
        }
        return $lista;
    }
}
