<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Throwable;

/**
 * Persistencia, versionado, publicación y utilidades de cuestionarios.
 */
final class DiagnosticoVersiones
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function db(): BaseConnection
    {
        return $this->db;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtener(int $id): ?array
    {
        $row = $this->db->table('diagnostico_versiones')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $row['configuracion'] = $this->decodificar($row['configuracion']);
        $row['bloques_count'] = count($row['configuracion']['bloques'] ?? []);
        $row['preguntas_count'] = $this->contarPreguntas($row['configuracion']);
        $row['es_actual'] = $row['estado'] === 'publicado';

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activa(): ?array
    {
        $row = $this->db->table('diagnostico_versiones')
            ->where('estado', 'publicado')
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();
        if (! $row) {
            return null;
        }
        $row['configuracion'] = $this->decodificar($row['configuracion']);

        return $row;
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listar(array $filtros, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, min(100000, $page));
        $perPage = max(1, min(100, $perPage));
        $builder = $this->db->table('diagnostico_versiones v');
        $this->aplicarFiltros($builder, $filtros);
        $total = (int) (clone $builder)->countAllResults();

        $encuestas = $this->db->prefixTable('diagnostico_encuestas');
        $rows = $builder
            ->select("v.*, (SELECT COUNT(*) FROM {$encuestas} e WHERE e.version_id = v.id) AS encuestas_count", false)
            ->orderBy('v.estado', 'ASC')
            ->orderBy('v.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['configuracion'] = $this->decodificar($row['configuracion']);
            $row['bloques_count'] = count($row['configuracion']['bloques'] ?? []);
            $row['preguntas_count'] = $this->contarPreguntas($row['configuracion']);
            $row['encuestas_count'] = (int) ($row['encuestas_count'] ?? 0);
            $row['es_actual'] = $row['estado'] === 'publicado';
        }
        unset($row);

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'indicadores' => $this->indicadores(),
        ];
    }

    /**
     * @return array{total: int, publicada: int, borradores: int, archivadas: int}
     */
    public function indicadores(): array
    {
        $base = $this->db->table('diagnostico_versiones');
        return [
            'total' => (int) (clone $base)->countAllResults(),
            'publicada' => (int) (clone $base)->where('estado', 'publicado')->countAllResults(),
            'borradores' => (int) (clone $base)->where('estado', 'borrador')->countAllResults(),
            'archivadas' => (int) (clone $base)->where('estado', 'archivado')->countAllResults(),
        ];
    }

    /**
     * @param array<string, mixed> $filtros
     */
    private function aplicarFiltros($builder, array $filtros): void
    {
        $texto = static fn ($valor): string => is_string($valor) ? trim($valor) : '';
        $nombre = $texto($filtros['nombre'] ?? '');
        if ($nombre !== '') {
            $builder->like('v.nombre', mb_substr($nombre, 0, 150));
        }
        $version = $texto($filtros['version'] ?? '');
        if ($version !== '') {
            $builder->like('v.version', mb_substr($version, 0, 100));
        }
        $tipo = $texto($filtros['tipo'] ?? '');
        if (in_array($tipo, DiagnosticoConfig::TIPOS, true)) {
            $builder->where('v.tipo', $tipo);
        }
        $estado = $texto($filtros['estado'] ?? '');
        if (in_array($estado, DiagnosticoConfig::ESTADOS, true)) {
            $builder->where('v.estado', $estado);
        }
        $desde = $texto($filtros['desde'] ?? '');
        if ($this->fechaValida($desde)) {
            $builder->where('v.created_at >=', $desde . ' 00:00:00');
        }
        $hasta = $texto($filtros['hasta'] ?? '');
        if ($this->fechaValida($hasta)) {
            $builder->where('v.created_at <=', $hasta . ' 23:59:59');
        }
        $q = $texto($filtros['q'] ?? '');
        if ($q !== '') {
            $q = mb_substr($q, 0, 100);
            $builder->groupStart()
                ->like('v.nombre', $q)
                ->orLike('v.version', $q)
                ->orLike('v.descripcion', $q)
                ->groupEnd();
        }
    }

    private function fechaValida(string $fecha): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha) === 1
            && checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4));
    }

    /**
     * @param array<string, mixed> $entrada
     * @return array<string, mixed>
     */
    public function crearBorrador(array $entrada, ?int $origenId = null): array
    {
        try {
            $config = DiagnosticoConfig::normalizar($entrada, null, null);
        } catch (\InvalidArgumentException $e) {
            throw new DiagnosticoVersionException($e->getMessage(), 422);
        }
        $this->validarBorrador($config, null);
        $id = $this->insertarVersion($config, 'borrador', $origenId);

        return $this->obtener($id) ?? [];
    }

    /**
     * @param array<string, mixed> $entrada
     * @return array<string, mixed>
     */
    public function actualizarBorrador(int $id, array $entrada, string $tokenConcurrencia): array
    {
        $actual = $this->obtener($id);
        if (! $actual) {
            throw new DiagnosticoVersionException('La versión no existe.', 404);
        }
        if ($actual['estado'] !== 'borrador') {
            throw new DiagnosticoVersionException('Las versiones publicadas o archivadas son inmutables.', 409);
        }
        if ($tokenConcurrencia === '' || ! hash_equals((string) $actual['hash_configuracion'], $tokenConcurrencia)) {
            throw new DiagnosticoVersionException(
                'La versión fue modificada por otra sesión. Recarga antes de guardar.',
                409
            );
        }
        $anterior = $actual['configuracion'];
        try {
            $config = DiagnosticoConfig::normalizar($entrada, $anterior['criterios'] ?? null, $anterior);
        } catch (\InvalidArgumentException $e) {
            throw new DiagnosticoVersionException($e->getMessage(), 422);
        }
        $this->validarBorrador($config, $id);

        $hash = DiagnosticoConfig::hash($config);
        $ahora = date('Y-m-d H:i:s');
        $datos = [
            'nombre' => (string) $config['nombre'],
            'version' => $config['version'] === '' ? null : (string) $config['version'],
            'descripcion' => (string) $config['descripcion'],
            'tipo' => $config['tipo'] === '' ? '' : (string) $config['tipo'],
            'configuracion' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'hash_configuracion' => $hash,
            'updated_at' => $ahora,
        ];

        try {
            $this->db->table('diagnostico_versiones')
                ->where('id', $id)
                ->where('estado', 'borrador')
                ->where('hash_configuracion', $tokenConcurrencia)
                ->update($datos);
        } catch (Throwable $e) {
            $mensaje = strtolower($e->getMessage());
            if (str_contains($mensaje, 'duplicate') || str_contains($mensaje, 'unique')) {
                throw new DiagnosticoVersionException('Ya existe una versión con ese identificador.', 409);
            }
            throw new DiagnosticoVersionException('No se pudo guardar la versión.', 500);
        }

        $despues = $this->obtener($id);
        if (! $despues || $despues['estado'] !== 'borrador' || ! hash_equals((string) $despues['hash_configuracion'], $hash)) {
            throw new DiagnosticoVersionException(
                'La versión fue modificada por otra sesión. Recarga antes de guardar.',
                409
            );
        }

        return $despues;
    }

    /**
     * @return array<string, mixed>
     */
    public function duplicar(int $id, ?string $nuevaVersion = null, ?string $nuevoNombre = null): array
    {
        $origen = $this->obtener($id);
        if (! $origen) {
            throw new DiagnosticoVersionException('La versión de origen no existe.', 404);
        }
        $baseVersion = trim((string) $origen['version']);
        $nuevaVersion = $nuevaVersion === null ? '' : trim($nuevaVersion);
        if ($nuevaVersion === '') {
            $nuevaVersion = $this->sugerirVersion($baseVersion !== '' ? $baseVersion . '-copia' : 'cuestionario-1');
        }
        if (mb_strlen($nuevaVersion) > 100 || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $nuevaVersion)) {
            throw new DiagnosticoVersionException('El identificador de la versión copia no es válido.', 422);
        }
        if ($this->existeVersion($nuevaVersion)) {
            throw new DiagnosticoVersionException('Ya existe una versión con ese identificador.', 409);
        }
        $nuevoNombre = $nuevoNombre === null ? '' : trim($nuevoNombre);
        if ($nuevoNombre === '') {
            $nuevoNombre = mb_substr(((string) $origen['nombre']) . ' (copia)', 0, 150);
        }
        if (mb_strlen($nuevoNombre) > 150) {
            throw new DiagnosticoVersionException('El nombre de la copia supera la longitud permitida.', 422);
        }

        $configOrigen = $origen['configuracion'];
        $entrada = [
            'bloques' => $configOrigen['bloques'] ?? [],
            'identificadores' => $configOrigen['identificadores'] ?? [],
        ];
        $config = DiagnosticoConfig::normalizar(
            $entrada,
            $configOrigen['criterios'] ?? null,
            null,
            [
                'version' => $nuevaVersion,
                'nombre' => $nuevoNombre,
                'descripcion' => (string) ($configOrigen['descripcion'] ?? ''),
                'tipo' => (string) ($configOrigen['tipo'] ?? 'provisional'),
            ]
        );
        $this->validarBorrador($config, null);
        $nuevoId = $this->insertarVersion($config, 'borrador', $id);

        return $this->obtener($nuevoId) ?? [];
    }

    public function eliminarBorrador(int $id): void
    {
        $actual = $this->obtener($id);
        if (! $actual) {
            throw new DiagnosticoVersionException('La versión no existe.', 404);
        }
        if ($actual['estado'] !== 'borrador') {
            throw new DiagnosticoVersionException('Solo se pueden eliminar versiones en borrador.', 409);
        }
        $encuestas = (int) $this->db->table('diagnostico_encuestas')->where('version_id', $id)->countAllResults();
        $capturas = (int) $this->db->table('diagnostico_capturas')->where('version_id', $id)->countAllResults();
        if ($encuestas > 0 || $capturas > 0) {
            throw new DiagnosticoVersionException(
                'No se puede eliminar el borrador porque tiene encuestas o procesos asociados.',
                409
            );
        }
        $this->db->table('diagnostico_versiones')->where('id', $id)->where('estado', 'borrador')->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function publicar(int $id): array
    {
        $this->db->transBegin();
        try {
            $tabla = $this->db->prefixTable('diagnostico_versiones');
            if ($this->db->DBDriver === 'MySQLi') {
                $row = $this->db->query("SELECT * FROM {$tabla} WHERE id = ? FOR UPDATE", [$id])->getRowArray();
                $activas = $this->db->query(
                    "SELECT id FROM {$tabla} WHERE estado = 'publicado' AND id <> ? FOR UPDATE",
                    [$id]
                )->getResultArray();
            } else {
                $row = $this->db->table('diagnostico_versiones')->where('id', $id)->get()->getRowArray();
                $activas = $this->db->table('diagnostico_versiones')
                    ->select('id')->where('estado', 'publicado')->where('id !=', $id)->get()->getResultArray();
            }
            if (! $row) {
                throw new DiagnosticoVersionException('La versión no existe.', 404);
            }
            if ($row['estado'] !== 'borrador') {
                throw new DiagnosticoVersionException('Solo se puede publicar una versión en borrador.', 409);
            }
            $config = $this->decodificar($row['configuracion']);
            $hash = DiagnosticoConfig::hash($config);
            if (! hash_equals((string) $row['hash_configuracion'], $hash)) {
                throw new DiagnosticoVersionException('La configuración almacenada no supera la verificación de integridad.', 409);
            }
            $validacion = DiagnosticoConfig::validar($config, true, $this->db, $id);
            if (! $validacion['valido']) {
                throw new DiagnosticoVersionException(
                    $this->resumirErrores($validacion['errores']),
                    422,
                    $validacion['errores']
                );
            }

            $ahora = date('Y-m-d H:i:s');
            foreach ($activas as $activa) {
                $this->db->table('diagnostico_versiones')
                    ->where('id', (int) $activa['id'])
                    ->where('estado', 'publicado')
                    ->update([
                        'estado' => 'archivado',
                        'fecha_archivado' => $ahora,
                        'updated_at' => $ahora,
                    ]);
            }
            $this->db->table('diagnostico_versiones')
                ->where('id', $id)
                ->where('estado', 'borrador')
                ->update([
                    'nombre' => (string) $config['nombre'],
                    'version' => (string) $config['version'],
                    'descripcion' => (string) $config['descripcion'],
                    'tipo' => (string) $config['tipo'],
                    'estado' => 'publicado',
                    'configuracion' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'hash_configuracion' => $hash,
                    'fecha_publicacion' => $ahora,
                    'fecha_archivado' => null,
                    'updated_at' => $ahora,
                ]);

            $despues = $this->db->table('diagnostico_versiones')->where('id', $id)->get()->getRowArray();
            if (! $despues || $despues['estado'] !== 'publicado') {
                throw new DiagnosticoVersionException('No se pudo publicar la versión.', 500);
            }
            if ($this->db->transStatus() === false) {
                throw new DiagnosticoVersionException('No se pudo completar la publicación.', 500);
            }
            $this->db->transCommit();

            return $this->obtener($id) ?? [];
        } catch (DiagnosticoVersionException $e) {
            $this->db->transRollback();
            throw $e;
        } catch (Throwable $e) {
            $this->db->transRollback();
            $mensaje = strtolower($e->getMessage());
            if (str_contains($mensaje, 'duplicate') || str_contains($mensaje, 'unique')) {
                throw new DiagnosticoVersionException(
                    'Otra publicación ocurrió al mismo tiempo. La versión anterior se conserva; recarga e intenta nuevamente.',
                    409
                );
            }
            throw new DiagnosticoVersionException('No se pudo publicar la versión. Se conservó la versión anterior.', 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function archivar(int $id): array
    {
        $this->db->transBegin();
        try {
            $tabla = $this->db->prefixTable('diagnostico_versiones');
            if ($this->db->DBDriver === 'MySQLi') {
                $row = $this->db->query("SELECT * FROM {$tabla} WHERE id = ? FOR UPDATE", [$id])->getRowArray();
            } else {
                $row = $this->db->table('diagnostico_versiones')->where('id', $id)->get()->getRowArray();
            }
            if (! $row) {
                throw new DiagnosticoVersionException('La versión no existe.', 404);
            }
            if ($row['estado'] !== 'publicado') {
                throw new DiagnosticoVersionException('Solo se puede archivar la versión publicada activa.', 409);
            }
            $ahora = date('Y-m-d H:i:s');
            $this->db->table('diagnostico_versiones')
                ->where('id', $id)
                ->where('estado', 'publicado')
                ->update([
                    'estado' => 'archivado',
                    'fecha_archivado' => $ahora,
                    'updated_at' => $ahora,
                ]);
            $despues = $this->db->table('diagnostico_versiones')->where('id', $id)->get()->getRowArray();
            if (! $despues || $despues['estado'] !== 'archivado') {
                throw new DiagnosticoVersionException('No se pudo archivar la versión.', 500);
            }
            $this->db->transCommit();

            return $this->obtener($id) ?? [];
        } catch (DiagnosticoVersionException $e) {
            $this->db->transRollback();
            throw $e;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw new DiagnosticoVersionException('No se pudo archivar la versión.', 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function exportar(int $id): array
    {
        $row = $this->obtener($id);
        if (! $row) {
            throw new DiagnosticoVersionException('La versión no existe.', 404);
        }
        $config = $row['configuracion'];
        return [
            'version' => (string) ($config['version'] ?? ''),
            'nombre' => (string) ($config['nombre'] ?? ''),
            'descripcion' => (string) ($config['descripcion'] ?? ''),
            'tipo' => (string) ($config['tipo'] ?? ''),
            'bloques' => $config['bloques'] ?? [],
            'criterios' => $config['criterios'] ?? DiagnosticoConfig::criteriosActuales(),
            'identificadores' => $config['identificadores'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function previsualizarJson(string $json): array
    {
        $datos = $this->interpretarJson($json);
        $criterios = array_key_exists('criterios', $datos)
            ? $datos['criterios']
            : DiagnosticoConfig::criteriosActuales();
        try {
            $config = DiagnosticoConfig::normalizar(
                $datos,
                $criterios,
                null,
                [
                    'version' => $datos['version'] ?? '',
                    'nombre' => $datos['nombre'] ?? '',
                    'descripcion' => $datos['descripcion'] ?? '',
                    'tipo' => $datos['tipo'] ?? 'provisional',
                ]
            );
        } catch (\InvalidArgumentException $e) {
            throw new DiagnosticoVersionException($e->getMessage(), 422);
        }
        $validacion = DiagnosticoConfig::validar($config, false);
        if (! $validacion['valido']) {
            throw new DiagnosticoVersionException(
                $this->resumirErrores($validacion['errores']),
                422,
                $validacion['errores']
            );
        }
        $version = (string) $config['version'];
        $colision = $version !== '' && $this->existeVersion($version);
        $sugerencia = $colision ? $this->sugerirVersion($version . '-2') : null;

        return [
            'configuracion' => $config,
            'hash' => DiagnosticoConfig::hash($config),
            'bloques' => count($config['bloques']),
            'preguntas' => $this->contarPreguntas($config),
            'colision_version' => $colision,
            'version_sugerida' => $sugerencia,
        ];
    }

    /**
     * @param array<string, mixed> $opciones nueva_version, nuevo_nombre
     * @return array<string, mixed>
     */
    public function importarJson(string $json, array $opciones = []): array
    {
        $datos = $this->interpretarJson($json);
        $nuevaVersion = isset($opciones['nueva_version']) && is_string($opciones['nueva_version'])
            ? trim($opciones['nueva_version'])
            : null;
        $nuevoNombre = isset($opciones['nuevo_nombre']) && is_string($opciones['nuevo_nombre'])
            ? trim($opciones['nuevo_nombre'])
            : null;

        if ($nuevaVersion !== null && $nuevaVersion !== '') {
            $datos['version'] = $nuevaVersion;
        }
        if ($nuevoNombre !== null && $nuevoNombre !== '') {
            $datos['nombre'] = $nuevoNombre;
        }
        $version = trim((string) ($datos['version'] ?? ''));
        if ($version !== '' && $this->existeVersion($version)) {
            throw new DiagnosticoVersionException(
                'Ya existe una versión con el identificador indicado.',
                409,
                [['campo' => 'version', 'mensaje' => 'La versión ya existe; indica un identificador distinto.', 'version_sugerida' => $this->sugerirVersion($version . '-2')]]
            );
        }

        $criterios = array_key_exists('criterios', $datos)
            ? $datos['criterios']
            : DiagnosticoConfig::criteriosActuales();
        try {
            $config = DiagnosticoConfig::normalizar(
                $datos,
                $criterios,
                null,
                [
                    'version' => $version,
                    'nombre' => $datos['nombre'] ?? '',
                    'descripcion' => $datos['descripcion'] ?? '',
                    'tipo' => $datos['tipo'] ?? 'provisional',
                ]
            );
        } catch (\InvalidArgumentException $e) {
            throw new DiagnosticoVersionException($e->getMessage(), 422);
        }
        $this->validarBorrador($config, null);
        $id = $this->insertarVersion($config, 'borrador', null);

        return $this->obtener($id) ?? [];
    }

    /**
     * Importa el JSON histórico actual como versión publicada sólo si no existe
     * otra versión registrada. Es idempotente por hash de configuración.
     *
     * @return array<string, mixed>
     */
    public function importarInicial(): array
    {
        $ruta = APPPATH . 'Config/diagnostico_preguntas.json';
        $raw = (string) file_get_contents($ruta);
        $original = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($original)) {
            throw new DiagnosticoVersionException('El JSON base del cuestionario no es válido.', 500);
        }
        $versionInicial = (string) ($original['version'] ?? 'cuestionario')
            . '-' . substr(hash('sha256', $raw), 0, 12);
        $entrada = [
            'bloques' => $original['bloques'] ?? [],
            'identificadores' => $original['identificadores'] ?? [],
        ];
        $config = DiagnosticoConfig::normalizar(
            $entrada,
            DiagnosticoConfig::criteriosActuales(),
            null,
            [
                'version' => $versionInicial,
                'nombre' => (string) ($original['nombre'] ?? 'Diagnóstico Municipal de Justicia Cívica'),
                'descripcion' => (string) ($original['descripcion'] ?? 'Cuestionario base importado desde la configuración JSON histórica.'),
                'tipo' => (string) ($original['tipo'] ?? 'provisional'),
            ]
        );
        $hash = DiagnosticoConfig::hash($config);

        $existente = $this->db->table('diagnostico_versiones')
            ->where('hash_configuracion', $hash)
            ->get()->getRowArray();
        if ($existente) {
            return [
                'creada' => false,
                'version' => $this->obtener((int) $existente['id']),
                'vinculacion' => $this->vincularHistoricas(),
            ];
        }

        $totalVersiones = (int) $this->db->table('diagnostico_versiones')->countAllResults();
        $publicada = $this->activa();
        if ($totalVersiones === 0 && $publicada === null) {
            $validacion = DiagnosticoConfig::validar($config, true, $this->db, null);
            if (! $validacion['valido']) {
                throw new DiagnosticoVersionException($this->resumirErrores($validacion['errores']), 422, $validacion['errores']);
            }
            $ahora = date('Y-m-d H:i:s');
            $id = $this->insertarVersion($config, 'publicado', null, $ahora);
            $creada = true;
        } else {
            $this->validarBorrador($config, null);
            $id = $this->insertarVersion($config, 'borrador', null);
            $creada = true;
        }

        return [
            'creada' => $creada,
            'version' => $this->obtener($id),
            'vinculacion' => $this->vincularHistoricas(),
        ];
    }

    /**
     * @return array{vinculadas: int, no_vinculadas: list<array{version: string, cantidad: int, motivo: string}>}
     */
    public function vincularHistoricas(): array
    {
        // El identificador histórico incorporaba el hash del archivo original.
        // Una versión creada o editada posteriormente con el mismo nombre no
        // demuestra por sí sola que contenga aquella configuración.
        $raw = (string) file_get_contents(APPPATH . 'Config/diagnostico_preguntas.json');
        $original = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $versionInicial = (string) ($original['version'] ?? 'cuestionario') . '-' . substr(hash('sha256', $raw), 0, 12);
        $configInicial = DiagnosticoConfig::normalizar(
            ['bloques' => $original['bloques'] ?? [], 'identificadores' => $original['identificadores'] ?? []],
            DiagnosticoConfig::criteriosActuales(),
            null,
            [
                'version' => $versionInicial,
                'nombre' => (string) ($original['nombre'] ?? 'Diagnóstico Municipal de Justicia Cívica'),
                'descripcion' => (string) ($original['descripcion'] ?? 'Cuestionario base importado desde la configuración JSON histórica.'),
                'tipo' => (string) ($original['tipo'] ?? 'provisional'),
            ]
        );
        $hashInicial = DiagnosticoConfig::hash($configInicial);
        $pendientes = $this->db->table('diagnostico_encuestas')
            ->select('version, COUNT(*) AS cantidad', false)
            ->where('version_id', null)
            ->groupBy('version')
            ->get()
            ->getResultArray();

        $vinculadas = 0;
        $noVinculadas = [];
        foreach ($pendientes as $grupo) {
            $versionTexto = (string) ($grupo['version'] ?? '');
            $cantidad = (int) $grupo['cantidad'];
            if ($versionTexto === $versionInicial) {
                $version = $this->db->table('diagnostico_versiones')
                    ->where('version', $versionTexto)
                    ->where('hash_configuracion', $hashInicial)
                    ->whereIn('estado', ['publicado', 'archivado'])
                    ->get()
                    ->getRowArray();
                if ($version && hash_equals($hashInicial, DiagnosticoConfig::hash($this->decodificar($version['configuracion'])))) {
                    $this->db->table('diagnostico_encuestas')
                        ->where('version_id', null)
                        ->where('version', $versionTexto)
                        ->update(['version_id' => (int) $version['id']]);
                    $vinculadas += $this->db->affectedRows();
                    continue;
                }
            }
            $noVinculadas[] = [
                'version' => $versionTexto,
                'cantidad' => $cantidad,
                'motivo' => $versionTexto === ''
                    ? 'La encuesta histórica no conserva identificador de versión.'
                    : 'No se puede comprobar que corresponda a la configuración histórica original.',
            ];
        }

        return ['vinculadas' => $vinculadas, 'no_vinculadas' => $noVinculadas];
    }

    public function ejemploJson(): string
    {
        $ejemplo = [
            'version' => 'ejemplo-1',
            'nombre' => 'Cuestionario de ejemplo',
            'descripcion' => 'Ejemplo descargable para importar como borrador.',
            'tipo' => 'provisional',
            'bloques' => [
                [
                    'clave' => 'componente_ejemplo',
                    'titulo' => 'Componente de ejemplo',
                    'orden' => 1,
                    'preguntas' => [
                        ['id' => 'p001', 'texto' => '¿Pregunta de ejemplo uno?', 'orden' => 1],
                        ['id' => 'p002', 'texto' => '¿Pregunta de ejemplo dos?', 'orden' => 2],
                    ],
                ],
            ],
            'criterios' => DiagnosticoConfig::criteriosActuales(),
        ];

        return (string) json_encode($ejemplo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, mixed>
     */
    private function interpretarJson(string $json): array
    {
        $limites = DiagnosticoConfig::limites();
        if (strlen($json) === 0) {
            throw new DiagnosticoVersionException('El archivo JSON está vacío.', 422);
        }
        if (strlen($json) > $limites['maxBytesImportacion']) {
            throw new DiagnosticoVersionException('El archivo JSON supera el tamaño máximo permitido.', 422);
        }
        if (! mb_check_encoding($json, 'UTF-8')) {
            throw new DiagnosticoVersionException('El archivo debe estar codificado en UTF-8.', 422);
        }
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }
        try {
            $datos = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new DiagnosticoVersionException('El archivo no contiene JSON válido.', 422);
        }
        if (! is_array($datos) || array_is_list($datos)) {
            throw new DiagnosticoVersionException('La raíz del JSON debe ser un objeto de configuración.', 422);
        }
        if (! array_key_exists('bloques', $datos) || ! is_array($datos['bloques'])) {
            throw new DiagnosticoVersionException('El JSON debe incluir la colección bloques.', 422);
        }
        // Sólo se extraen campos de configuración; se ignoran encuestas, resultados,
        // credenciales y datos personales si el archivo los incluye.
        $limpio = ['bloques' => $datos['bloques']];
        foreach (['version', 'nombre', 'descripcion', 'tipo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                if (! is_string($datos[$campo]) && $datos[$campo] !== null) {
                    throw new DiagnosticoVersionException('El campo ' . $campo . ' debe ser texto.', 422);
                }
                $limpio[$campo] = trim((string) ($datos[$campo] ?? ''));
            }
        }
        if (array_key_exists('identificadores', $datos) && is_array($datos['identificadores'])) {
            $limpio['identificadores'] = $datos['identificadores'];
        }
        if (array_key_exists('criterios', $datos)) {
            try {
                DiagnosticoConfig::validarCriteriosEntrada($datos['criterios']);
            } catch (\InvalidArgumentException $e) {
                throw new DiagnosticoVersionException($e->getMessage(), 422);
            }
            $limpio['criterios'] = $datos['criterios'];
        }

        return $limpio;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function validarBorrador(array $config, ?int $idActual): void
    {
        $validacion = DiagnosticoConfig::validar($config, false, $this->db, $idActual);
        if (! $validacion['valido']) {
            throw new DiagnosticoVersionException(
                $this->resumirErrores($validacion['errores']),
                422,
                $validacion['errores']
            );
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function insertarVersion(array $config, string $estado, ?int $origenId, ?string $fechaPublicacion = null): int
    {
        $ahora = date('Y-m-d H:i:s');
        $datos = [
            'nombre' => (string) $config['nombre'],
            'version' => $config['version'] === '' ? null : (string) $config['version'],
            'descripcion' => (string) $config['descripcion'],
            'tipo' => $config['tipo'] === '' ? '' : (string) $config['tipo'],
            'estado' => $estado,
            'configuracion' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'hash_configuracion' => DiagnosticoConfig::hash($config),
            'version_origen_id' => $origenId,
            'fecha_publicacion' => $estado === 'publicado' ? ($fechaPublicacion ?? $ahora) : null,
            'fecha_archivado' => null,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
        try {
            $this->db->table('diagnostico_versiones')->insert($datos);
        } catch (Throwable $e) {
            $mensaje = strtolower($e->getMessage());
            if (str_contains($mensaje, 'duplicate') || str_contains($mensaje, 'unique')) {
                throw new DiagnosticoVersionException('Ya existe una versión con ese identificador.', 409);
            }
            throw new DiagnosticoVersionException('No se pudo guardar la versión.', 500);
        }

        return (int) $this->db->insertID();
    }

    private function existeVersion(string $version): bool
    {
        return (int) $this->db->table('diagnostico_versiones')->where('version', $version)->countAllResults() > 0;
    }

    private function sugerirVersion(string $base): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]/', '-', $base) ?: 'cuestionario-1';
        $base = mb_substr($base, 0, 90);
        $candidato = $base;
        $n = 2;
        while ($this->existeVersion($candidato) || mb_strlen($candidato) > 100) {
            $sufijo = '-' . $n++;
            $candidato = mb_substr($base, 0, 100 - strlen($sufijo)) . $sufijo;
        }

        return $candidato;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodificar($configuracion): array
    {
        if (is_array($configuracion)) {
            return $configuracion;
        }
        $datos = json_decode((string) $configuracion, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($datos)) {
            throw new DiagnosticoVersionException('La configuración almacenada no es válida.', 500);
        }

        return $datos;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function contarPreguntas(array $config): int
    {
        $total = 0;
        foreach ($config['bloques'] ?? [] as $bloque) {
            $total += count($bloque['preguntas'] ?? []);
        }

        return $total;
    }

    /**
     * @param list<array<string, mixed>> $errores
     */
    private function resumirErrores(array $errores): string
    {
        if ($errores === []) {
            return 'La configuración no es válida.';
        }
        $mensajes = array_map(static fn ($e) => (string) ($e['mensaje'] ?? 'Error de validación.'), array_slice($errores, 0, 3));
        $texto = implode(' ', $mensajes);
        if (count($errores) > 3) {
            $texto .= ' (' . (count($errores) - 3) . ' errores más)';
        }

        return $texto;
    }
}
