<?php

namespace App\Libraries;

use App\Config\DiagnosticoCriterios;
use InvalidArgumentException;

/**
 * Normalización, hash determinista y validación de configuraciones de cuestionario.
 *
 * La configuración normalizada contiene:
 * version, nombre, descripcion, tipo, bloques[clave,titulo,orden,preguntas[id,texto,orden]],
 * criterios inmutables de evaluación e identificadores retirados para no reutilizar IDs.
 */
final class DiagnosticoConfig
{
    public const TIPOS = ['provisional', 'oficial'];
    public const ESTADOS = ['borrador', 'publicado', 'archivado'];
    public const RESPUESTAS = ['si' => 2, 'parcial' => 1, 'no' => 0, 'na' => 0];

    public static function limites(): array
    {
        $config = new \Config\DiagnosticoCuestionarios();

        return [
            'maxBloques' => $config->maxBloques,
            'maxPreguntas' => $config->maxPreguntas,
            'maxPreguntasPorBloque' => $config->maxPreguntasPorBloque,
            'maxBytesImportacion' => $config->maxBytesImportacion,
            'maxLongitudNombre' => $config->maxLongitudNombre,
            'maxLongitudVersion' => $config->maxLongitudVersion,
            'maxLongitudDescripcion' => $config->maxLongitudDescripcion,
            'maxLongitudTituloComponente' => $config->maxLongitudTituloComponente,
            'maxLongitudClaveComponente' => $config->maxLongitudClaveComponente,
            'maxLongitudIdPregunta' => $config->maxLongitudIdPregunta,
            'maxLongitudTextoPregunta' => $config->maxLongitudTextoPregunta,
            'vigenciaCapturaMinutos' => $config->vigenciaCapturaMinutos,
        ];
    }

    public static function criteriosActuales(): array
    {
        return [
            'escala' => self::RESPUESTAS,
            'excluir_na' => true,
            'niveles' => DiagnosticoCriterios::NIVELES,
            'umbral_fortaleza' => DiagnosticoCriterios::UMBRAL_FORTALEZA,
            'max_sugerencias' => DiagnosticoCriterios::MAX_SUGERENCIAS,
        ];
    }

    /**
     * Acepta el formato histórico {version, bloques} y lo adapta al formato versionado.
     *
     * @param array<string, mixed> $entrada
     * @param array<string, mixed>|null $criterios Criterios inmutables que se conservarán
     * @param array<string, mixed>|null $anterior Configuración previa (para IDs retirados y criterios)
     * @param array<string, mixed> $opciones version, nombre, descripcion, tipo, identificadores
     *
     * @return array<string, mixed>
     */
    public static function normalizar(
        array $entrada,
        ?array $criterios = null,
        ?array $anterior = null,
        array $opciones = []
    ): array {
        $texto = static function ($valor): string {
            if ($valor === null) {
                return '';
            }
            if (! is_string($valor) && ! is_int($valor) && ! is_float($valor)) {
                throw new InvalidArgumentException('La estructura contiene un valor de texto no válido.');
            }

            return trim((string) $valor);
        };

        $version = array_key_exists('version', $opciones)
            ? $texto($opciones['version'])
            : $texto($entrada['version'] ?? ($anterior['version'] ?? ''));
        $nombre = array_key_exists('nombre', $opciones)
            ? $texto($opciones['nombre'])
            : $texto($entrada['nombre'] ?? ($anterior['nombre'] ?? ''));
        $descripcion = array_key_exists('descripcion', $opciones)
            ? $texto($opciones['descripcion'])
            : $texto($entrada['descripcion'] ?? ($anterior['descripcion'] ?? ''));
        $tipo = array_key_exists('tipo', $opciones)
            ? $texto($opciones['tipo'])
            : $texto($entrada['tipo'] ?? ($anterior['tipo'] ?? 'provisional'));

        $bloquesEntrada = $entrada['bloques'] ?? [];
        if (! is_array($bloquesEntrada) || ! array_is_list($bloquesEntrada)) {
            throw new InvalidArgumentException('La estructura de componentes no es válida.');
        }

        $bloques = [];
        $clavesUsadas = [];
        $idsUsados = [];
        foreach ($bloquesEntrada as $bloque) {
            if (! is_array($bloque) || array_is_list($bloque)) {
                throw new InvalidArgumentException('La estructura de componentes no es válida.');
            }
            $clave = $texto($bloque['clave'] ?? '');
            $titulo = $texto($bloque['titulo'] ?? '');
            $preguntasEntrada = $bloque['preguntas'] ?? [];
            if (! is_array($preguntasEntrada) || ! array_is_list($preguntasEntrada)) {
                throw new InvalidArgumentException('La estructura de preguntas no es válida.');
            }
            $preguntas = [];
            foreach ($preguntasEntrada as $pregunta) {
                if (! is_array($pregunta) || array_is_list($pregunta)) {
                    throw new InvalidArgumentException('La estructura de preguntas no es válida.');
                }
                $id = $texto($pregunta['id'] ?? '');
                $textoPregunta = $texto($pregunta['texto'] ?? '');
                $preguntas[] = [
                    'id' => $id,
                    'texto' => $textoPregunta,
                    'orden' => is_numeric($pregunta['orden'] ?? null) ? (int) $pregunta['orden'] : null,
                ];
                if ($id !== '') {
                    $idsUsados[$id] = true;
                }
            }
            if ($clave !== '') {
                $clavesUsadas[$clave] = true;
            }
            $bloques[] = [
                'clave' => $clave,
                'titulo' => $titulo,
                'orden' => is_numeric($bloque['orden'] ?? null) ? (int) $bloque['orden'] : null,
                'preguntas' => $preguntas,
            ];
        }

        $bloques = self::ordenarLista($bloques);
        foreach ($bloques as $i => &$bloque) {
            $bloque['orden'] = $i + 1;
            $bloque['preguntas'] = self::ordenarLista($bloque['preguntas']);
            foreach ($bloque['preguntas'] as $j => &$pregunta) {
                $pregunta['orden'] = $j + 1;
            }
            unset($pregunta);
        }
        unset($bloque);

        $criteriosBase = $criterios ?? ($anterior['criterios'] ?? null) ?? self::criteriosActuales();
        $criteriosNormalizados = self::normalizarCriterios($criteriosBase, $criterios === null && $anterior === null);

        $anteriores = $anterior['identificadores'] ?? [];
        $entrantes = $entrada['identificadores'] ?? [];
        $opcionesIds = $opciones['identificadores'] ?? [];
        $idsPrevios = is_array($anteriores) ? $anteriores : [];
        $idsNuevos = is_array($entrantes) ? $entrantes : [];
        $idsOpciones = is_array($opcionesIds) ? $opcionesIds : [];

        $componentesRetirados = self::listaIdsUnicos(array_merge(
            (array) ($idsPrevios['componentes_retirados'] ?? []),
            (array) ($idsNuevos['componentes_retirados'] ?? []),
            (array) ($idsOpciones['componentes_retirados'] ?? [])
        ));
        $preguntasRetiradas = self::listaIdsUnicos(array_merge(
            (array) ($idsPrevios['preguntas_retiradas'] ?? []),
            (array) ($idsNuevos['preguntas_retiradas'] ?? []),
            (array) ($idsOpciones['preguntas_retiradas'] ?? [])
        ));

        // Los identificadores que existían antes y ya no están quedan retirados.
        $clavesAnteriores = [];
        $preguntasAnteriores = [];
        foreach ((array) ($anterior['bloques'] ?? []) as $bloquePrevio) {
            if (! is_array($bloquePrevio)) {
                continue;
            }
            if (($bloquePrevio['clave'] ?? '') !== '') {
                $clavesAnteriores[] = (string) $bloquePrevio['clave'];
            }
            foreach ((array) ($bloquePrevio['preguntas'] ?? []) as $preguntaPrevia) {
                if (is_array($preguntaPrevia) && ($preguntaPrevia['id'] ?? '') !== '') {
                    $preguntasAnteriores[] = (string) $preguntaPrevia['id'];
                }
            }
        }
        foreach ($clavesAnteriores as $claveAnterior) {
            if (! isset($clavesUsadas[$claveAnterior])) {
                $componentesRetirados[] = $claveAnterior;
            }
        }
        foreach ($preguntasAnteriores as $preguntaAnterior) {
            if (! isset($idsUsados[$preguntaAnterior])) {
                $preguntasRetiradas[] = $preguntaAnterior;
            }
        }

        $secuenciaComponente = max(
            (int) ($idsPrevios['secuencia_componente'] ?? 0),
            (int) ($idsNuevos['secuencia_componente'] ?? 0),
            (int) ($idsOpciones['secuencia_componente'] ?? 0),
            self::maxSecuencia(array_keys($clavesUsadas), '/^(?:componente_)?(\d+)$/')
        );
        $secuenciaPregunta = max(
            (int) ($idsPrevios['secuencia_pregunta'] ?? 0),
            (int) ($idsNuevos['secuencia_pregunta'] ?? 0),
            (int) ($idsOpciones['secuencia_pregunta'] ?? 0),
            self::maxSecuencia(array_keys($idsUsados), '/^p?(\d+)$/')
        );

        return [
            'version' => $version,
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'tipo' => $tipo === '' ? '' : $tipo,
            'bloques' => $bloques,
            'criterios' => $criteriosNormalizados,
            'identificadores' => [
                'secuencia_componente' => $secuenciaComponente,
                'secuencia_pregunta' => $secuenciaPregunta,
                'componentes_retirados' => array_values($componentesRetirados),
                'preguntas_retiradas' => array_values($preguntasRetiradas),
            ],
        ];
    }

    /**
     * Valida de forma estricta las reglas incluidas en un JSON importado.
     * El editor nunca permite modificar estas reglas en una versión existente.
     *
     * @param mixed $criterios
     */
    public static function validarCriteriosEntrada($criterios): void
    {
        if (! is_array($criterios) || array_is_list($criterios)) {
            throw new InvalidArgumentException('Las reglas de evaluación deben ser un objeto.');
        }
        $escala = $criterios['escala'] ?? null;
        if (! self::escalaValida($escala)) {
            throw new InvalidArgumentException('La escala de respuestas no es válida.');
        }
        if (($criterios['excluir_na'] ?? null) !== true) {
            throw new InvalidArgumentException('La exclusión de No aplica debe permanecer activa.');
        }
        $niveles = $criterios['niveles'] ?? null;
        if (! is_array($niveles) || $niveles === [] || array_is_list($niveles)) {
            throw new InvalidArgumentException('Los niveles de evaluación no son válidos.');
        }
        $limitesVistos = [];
        foreach ($niveles as $nombre => $limite) {
            if (! is_string($nombre) || trim($nombre) === '' || mb_strlen($nombre) > 80) {
                throw new InvalidArgumentException('Los niveles de evaluación contienen un nombre no válido.');
            }
            if (! is_int($limite) && ! (is_string($limite) && preg_match('/^\d{1,3}$/D', $limite))) {
                throw new InvalidArgumentException('Los niveles de evaluación contienen un límite no válido.');
            }
            $limite = (int) $limite;
            if ($limite < 0 || $limite > 100 || isset($limitesVistos[$limite])) {
                throw new InvalidArgumentException('Los límites de los niveles deben ser distintos y estar entre 0 y 100.');
            }
            $limitesVistos[$limite] = true;
        }
        $umbral = $criterios['umbral_fortaleza'] ?? null;
        if (! is_int($umbral) && ! (is_string($umbral) && preg_match('/^\d{1,3}$/D', $umbral))) {
            throw new InvalidArgumentException('El umbral de fortaleza no es válido.');
        }
        if ((int) $umbral < 0 || (int) $umbral > 100) {
            throw new InvalidArgumentException('El umbral de fortaleza debe estar entre 0 y 100.');
        }
        $maximo = $criterios['max_sugerencias'] ?? null;
        if (! is_int($maximo) && ! (is_string($maximo) && preg_match('/^\d{1,3}$/D', $maximo))) {
            throw new InvalidArgumentException('El máximo de sugerencias no es válido.');
        }
        if ((int) $maximo < 0 || (int) $maximo > 100) {
            throw new InvalidArgumentException('El máximo de sugerencias debe estar entre 0 y 100.');
        }
    }

    /**
     * @param array<string, mixed> $criterios
     * @return array<string, mixed>
     */
    public static function normalizarCriterios(array $criterios, bool $usarActuales = false): array
    {
        if ($usarActuales) {
            return self::criteriosActuales();
        }
        self::validarCriteriosEntrada($criterios);
        $niveles = [];
        foreach ((array) $criterios['niveles'] as $nombre => $limite) {
            $niveles[(string) $nombre] = (int) $limite;
        }
        asort($niveles, SORT_NUMERIC);

        return [
            'escala' => [
                'si' => 2,
                'parcial' => 1,
                'no' => 0,
                'na' => 0,
            ],
            'excluir_na' => true,
            'niveles' => $niveles,
            'umbral_fortaleza' => (int) $criterios['umbral_fortaleza'],
            'max_sugerencias' => (int) $criterios['max_sugerencias'],
        ];
    }

    private static function escalaValida($escala): bool
    {
        if (!is_array($escala) || count($escala) !== count(self::RESPUESTAS)) return false;
        foreach (self::RESPUESTAS as $clave => $valor) {
            if (!array_key_exists($clave, $escala) || $escala[$clave] !== $valor) return false;
        }
        return true;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function hash(array $config): string
    {
        return hash('sha256', self::jsonCanonico($config));
    }

    public static function jsonCanonico($valor): string
    {
        $ordenar = static function ($item) use (&$ordenar) {
            if (! is_array($item)) {
                return $item;
            }
            if (array_is_list($item)) {
                return array_map($ordenar, $item);
            }
            ksort($item, SORT_STRING);
            foreach ($item as $clave => $contenido) {
                $item[$clave] = $ordenar($contenido);
            }

            return $item;
        };
        $resultado = json_encode(
            $ordenar($valor),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS
        );
        if ($resultado === false) {
            throw new InvalidArgumentException('No se pudo serializar la configuración.');
        }

        return $resultado;
    }

    /**
     * @param array<string, mixed> $config
     * @return array{valido: bool, errores: list<array<string, mixed>>}
     */
    public static function validar(
        array $config,
        bool $paraPublicar,
        ?\CodeIgniter\Database\BaseConnection $db = null,
        ?int $idActual = null,
        ?array $limites = null
    ): array {
        $limites ??= self::limites();
        $errores = [];
        $agregar = static function (string $campo, string $mensaje, ?string $clave = null, ?string $pregunta = null, ?int $indiceComponente = null, ?int $indicePregunta = null) use (&$errores): void {
            $error = ['campo' => $campo, 'mensaje' => $mensaje];
            if ($clave !== null) {
                $error['componente'] = $clave;
            }
            if ($pregunta !== null) {
                $error['pregunta'] = $pregunta;
            }
            if ($indiceComponente !== null) {
                $error['indice_componente'] = $indiceComponente;
            }
            if ($indicePregunta !== null) {
                $error['indice_pregunta'] = $indicePregunta;
            }
            $errores[] = $error;
        };

        $texto = static fn ($valor): string => is_string($valor) ? trim($valor) : '';
        $nombre = $texto($config['nombre'] ?? '');
        $version = $texto($config['version'] ?? '');
        $descripcion = $texto($config['descripcion'] ?? '');
        $tipo = $texto($config['tipo'] ?? '');

        if ($paraPublicar && $nombre === '') {
            $agregar('nombre', 'El nombre del cuestionario es obligatorio.');
        }
        if (mb_strlen($nombre) > $limites['maxLongitudNombre']) {
            $agregar('nombre', 'El nombre supera la longitud permitida.');
        }
        if ($paraPublicar && $version === '') {
            $agregar('version', 'El identificador de versión es obligatorio.');
        }
        if ($version !== '') {
            if (mb_strlen($version) > $limites['maxLongitudVersion']) {
                $agregar('version', 'La versión supera la longitud permitida.');
            } elseif (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $version)) {
                $agregar('version', 'La versión solo admite letras, números, punto, guion y guion bajo.');
            } elseif ($db !== null) {
                $builder = $db->table('diagnostico_versiones')->where('version', $version);
                if ($idActual !== null) {
                    $builder->where('id !=', $idActual);
                }
                if ($builder->countAllResults() > 0) {
                    $agregar('version', 'Ya existe una versión con ese identificador.');
                }
            }
        }
        if ($paraPublicar && $tipo === '') {
            $agregar('tipo', 'Selecciona el tipo de cuestionario.');
        }
        if ($tipo !== '' && ! in_array($tipo, self::TIPOS, true)) {
            $agregar('tipo', 'Tipo de cuestionario no válido.');
        }
        if (mb_strlen($descripcion) > $limites['maxLongitudDescripcion']) {
            $agregar('descripcion', 'La descripción supera la longitud permitida.');
        }

        $bloques = $config['bloques'] ?? null;
        if (! is_array($bloques)) {
            $agregar('bloques', 'La estructura de componentes no es válida.');
            $bloques = [];
        }
        if ($paraPublicar && count($bloques) === 0) {
            $agregar('bloques', 'Agrega al menos un componente.');
        }
        if (count($bloques) > $limites['maxBloques']) {
            $agregar('bloques', 'Se superó el máximo de componentes permitido.');
        }

        $criterios = $config['criterios'] ?? null;
        if (! is_array($criterios)) {
            $agregar('criterios', 'La configuración no contiene reglas de evaluación.');
        } else {
            $niveles = $criterios['niveles'] ?? null;
            $nivelesValidos = is_array($niveles) && $niveles !== [];
            if ($nivelesValidos) {
                $limitesVistos = [];
                foreach ($niveles as $nivelNombre => $limite) {
                    if (! is_string($nivelNombre) || $nivelNombre === '' || ! is_numeric($limite)) {
                        $nivelesValidos = false;
                        break;
                    }
                    $limiteEntero = (int) $limite;
                    if ($limiteEntero < 0 || $limiteEntero > 100 || isset($limitesVistos[$limiteEntero])) {
                        $nivelesValidos = false;
                        break;
                    }
                    $limitesVistos[$limiteEntero] = true;
                }
            }
            if (
                ! $nivelesValidos
                || ! self::escalaValida($criterios['escala'] ?? null)
                || ($criterios['excluir_na'] ?? null) !== true
                || ! is_numeric($criterios['umbral_fortaleza'] ?? null)
                || (int) $criterios['umbral_fortaleza'] < 0 || (int) $criterios['umbral_fortaleza'] > 100
                || ! is_numeric($criterios['max_sugerencias'] ?? null)
                || (int) $criterios['max_sugerencias'] < 0
            ) {
                $agregar('criterios', 'Las reglas de evaluación no son válidas.');
            }
        }

        $claves = [];
        $ids = [];
        $totalPreguntas = 0;
        $indiceBloque = 0;
        foreach ($bloques as $bloque) {
            $indiceBloque++;
            if (! is_array($bloque)) {
                $agregar('bloques', 'La estructura de componentes no es válida.');
                continue;
            }
            $clave = $texto($bloque['clave'] ?? '');
            $titulo = $texto($bloque['titulo'] ?? '');
            $referencia = $clave !== '' ? $clave : 'componente #' . $indiceBloque;
            if ($paraPublicar && $clave === '') {
                $agregar('componente.clave', 'El componente necesita un identificador.', $referencia, null, $indiceBloque);
            }
            if ($clave !== '') {
                if (mb_strlen($clave) > $limites['maxLongitudClaveComponente']) {
                    $agregar('componente.clave', 'El identificador del componente es demasiado largo.', $referencia, null, $indiceBloque);
                } elseif (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/D', $clave)) {
                    $agregar('componente.clave', 'El identificador del componente contiene caracteres no válidos.', $referencia, null, $indiceBloque);
                }
                if (isset($claves[$clave])) {
                    $agregar('componente.clave', 'El identificador del componente está repetido.', $referencia, null, $indiceBloque);
                }
                if (in_array($clave, (array) ($config['identificadores']['componentes_retirados'] ?? []), true)) {
                    $agregar('componente.clave', 'No se puede reutilizar el identificador de un componente eliminado.', $referencia, null, $indiceBloque);
                }
                $claves[$clave] = true;
            }
            if ($paraPublicar && $titulo === '') {
                $agregar('componente.titulo', 'El componente necesita un título.', $referencia, null, $indiceBloque);
            }
            if (mb_strlen($titulo) > $limites['maxLongitudTituloComponente']) {
                $agregar('componente.titulo', 'El título del componente supera la longitud permitida.', $referencia, null, $indiceBloque);
            }
            if (($bloque['orden'] ?? null) !== $indiceBloque) {
                $agregar('componente.orden', 'El orden de los componentes no es válido.', $referencia, null, $indiceBloque);
            }
            $preguntas = $bloque['preguntas'] ?? null;
            if (! is_array($preguntas)) {
                $agregar('componente.preguntas', 'La estructura de preguntas no es válida.', $referencia, null, $indiceBloque);
                continue;
            }
            if ($paraPublicar && count($preguntas) === 0) {
                $agregar('componente.preguntas', 'El componente necesita al menos una pregunta.', $referencia, null, $indiceBloque);
            }
            if (count($preguntas) > $limites['maxPreguntasPorBloque']) {
                $agregar('componente.preguntas', 'Se superó el máximo de preguntas por componente.', $referencia, null, $indiceBloque);
            }
            $indicePregunta = 0;
            foreach ($preguntas as $pregunta) {
                $indicePregunta++;
                if (! is_array($pregunta)) {
                    $agregar('pregunta', 'La estructura de preguntas no es válida.', $referencia, null, $indiceBloque, $indicePregunta);
                    continue;
                }
                $id = $texto($pregunta['id'] ?? '');
                $textoPregunta = $texto($pregunta['texto'] ?? '');
                $referenciaPregunta = $id !== '' ? $id : 'pregunta #' . $indicePregunta;
                $totalPreguntas++;
                if ($paraPublicar && $id === '') {
                    $agregar('pregunta.id', 'La pregunta necesita un identificador.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                }
                if ($id !== '') {
                    if (mb_strlen($id) > $limites['maxLongitudIdPregunta']) {
                        $agregar('pregunta.id', 'El identificador de la pregunta es demasiado largo.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                    } elseif (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/D', $id)) {
                        $agregar('pregunta.id', 'El identificador de la pregunta contiene caracteres no válidos.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                    }
                    if (isset($ids[$id])) {
                        $agregar('pregunta.id', 'El identificador de la pregunta está repetido.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                    }
                    if (in_array($id, (array) ($config['identificadores']['preguntas_retiradas'] ?? []), true)) {
                        $agregar('pregunta.id', 'No se puede reutilizar el identificador de una pregunta eliminada.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                    }
                    $ids[$id] = true;
                }
                if ($paraPublicar && $textoPregunta === '') {
                    $agregar('pregunta.texto', 'La pregunta necesita un texto.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                }
                if (mb_strlen($textoPregunta) > $limites['maxLongitudTextoPregunta']) {
                    $agregar('pregunta.texto', 'El texto de la pregunta supera la longitud permitida.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                }
                if (($pregunta['orden'] ?? null) !== $indicePregunta) {
                    $agregar('pregunta.orden', 'El orden de las preguntas no es válido.', $referencia, $referenciaPregunta, $indiceBloque, $indicePregunta);
                }
            }
        }
        if ($totalPreguntas > $limites['maxPreguntas']) {
            $agregar('bloques', 'Se superó el máximo total de preguntas permitido.');
        }

        return ['valido' => $errores === [], 'errores' => $errores];
    }

    /**
     * @param list<array<string, mixed>> $lista
     * @return list<array<string, mixed>>
     */
    private static function ordenarLista(array $lista): array
    {
        $todosConOrden = true;
        $vistos = [];
        foreach ($lista as $item) {
            $orden = $item['orden'] ?? null;
            if (! is_int($orden) || $orden < 1 || isset($vistos[$orden])) {
                $todosConOrden = false;
                break;
            }
            $vistos[$orden] = true;
        }
        if ($todosConOrden && $lista !== []) {
            usort($lista, static fn ($a, $b) => $a['orden'] <=> $b['orden']);
        }

        return array_values($lista);
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    private static function listaIdsUnicos(array $ids): array
    {
        $salida = [];
        foreach ($ids as $id) {
            if (is_string($id) && $id !== '' && ! in_array($id, $salida, true)) {
                $salida[] = $id;
            }
        }

        return $salida;
    }

    /**
     * @param list<int|string> $ids
     */
    private static function maxSecuencia(array $ids, string $patron): int
    {
        $max = 0;
        foreach ($ids as $id) {
            if (preg_match($patron, (string) $id, $coincidencia)) {
                $max = max($max, (int) $coincidencia[1]);
            }
        }

        return $max;
    }

    public static function siguienteIdComponente(array $config): array
    {
        $secuencia = (int) ($config['identificadores']['secuencia_componente'] ?? 0) + 1;
        $usados = array_column($config['bloques'] ?? [], 'clave');
        $retirados = (array) ($config['identificadores']['componentes_retirados'] ?? []);
        do {
            $id = sprintf('componente_%03d', $secuencia++);
        } while (in_array($id, $usados, true) || in_array($id, $retirados, true));

        return ['id' => $id, 'secuencia' => $secuencia - 1];
    }

    public static function siguienteIdPregunta(array $config): array
    {
        $secuencia = (int) ($config['identificadores']['secuencia_pregunta'] ?? 0) + 1;
        $usados = [];
        foreach ($config['bloques'] ?? [] as $bloque) {
            foreach ($bloque['preguntas'] ?? [] as $pregunta) {
                $usados[] = $pregunta['id'] ?? '';
            }
        }
        $retirados = (array) ($config['identificadores']['preguntas_retiradas'] ?? []);
        do {
            $id = sprintf('p%03d', $secuencia++);
        } while (in_array($id, $usados, true) || in_array($id, $retirados, true));

        return ['id' => $id, 'secuencia' => $secuencia - 1];
    }
}
