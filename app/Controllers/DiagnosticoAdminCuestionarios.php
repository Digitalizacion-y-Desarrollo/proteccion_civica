<?php

namespace App\Controllers;

use App\Libraries\DiagnosticoConfig;
use App\Libraries\DiagnosticoVersionException;
use App\Libraries\DiagnosticoVersiones;
use Throwable;

/**
 * Módulo administrativo de cuestionarios y control de versiones.
 * Todas las rutas están protegidas por el filtro diagnosticoAdmin.
 */
final class DiagnosticoAdminCuestionarios extends BaseController
{
    private function servicio(): DiagnosticoVersiones
    {
        return new DiagnosticoVersiones();
    }

    private function json(array $data, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON($data + ['csrf' => csrf_hash()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function entrada(): array
    {
        $contenido = (string) $this->request->getBody();
        $tipo = strtolower((string) $this->request->getHeaderLine('Content-Type'));
        if ($contenido !== '' && str_contains($tipo, 'application/json')) {
            try {
                $datos = json_decode($contenido, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new DiagnosticoVersionException('La solicitud no contiene JSON válido.', 400);
            }
            if (! is_array($datos) || array_is_list($datos)) {
                throw new DiagnosticoVersionException('La solicitud no contiene un objeto válido.', 400);
            }

            return $datos;
        }

        $post = $this->request->getPost();
        if (isset($post['configuracion']) && is_string($post['configuracion'])) {
            try {
                $config = json_decode($post['configuracion'], true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new DiagnosticoVersionException('La configuración no contiene JSON válido.', 400);
            }
            if (is_array($config)) {
                $post['configuracion'] = $config;
            }
        }

        return is_array($post) ? $post : [];
    }

    private function texto($valor, int $max = 5000): string
    {
        if ($valor === null) {
            return '';
        }
        if (! is_string($valor) && ! is_int($valor) && ! is_float($valor)) {
            throw new DiagnosticoVersionException('Uno de los campos contiene un valor no válido.', 422);
        }
        $texto = trim((string) $valor);
        if (mb_strlen($texto) > $max) {
            throw new DiagnosticoVersionException('Uno de los campos supera la longitud permitida.', 422);
        }

        return $texto;
    }

    public function index()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $servicio = $this->servicio();

        return view('diagnostico/admin/cuestionarios/index', [
            'indicadores' => $servicio->indicadores(),
            'maxBytesImportacion' => DiagnosticoConfig::limites()['maxBytesImportacion'],
            'urls' => [
                'datos' => site_url('diagnostico/admin/cuestionarios/datos'),
                'crear' => site_url('diagnostico/admin/cuestionarios/crear'),
                'editar' => site_url('diagnostico/admin/cuestionarios/editar'),
                'duplicar' => site_url('diagnostico/admin/cuestionarios/duplicar'),
                'eliminar' => site_url('diagnostico/admin/cuestionarios/eliminar'),
                'publicar' => site_url('diagnostico/admin/cuestionarios/publicar'),
                'archivar' => site_url('diagnostico/admin/cuestionarios/archivar'),
                'vistaPrevia' => site_url('diagnostico/admin/cuestionarios/vista-previa'),
                'exportar' => site_url('diagnostico/admin/cuestionarios/exportar'),
                'ejemplo' => site_url('diagnostico/admin/cuestionarios/ejemplo'),
                'importarPrevisualizar' => site_url('diagnostico/admin/cuestionarios/importar/previsualizar'),
                'importar' => site_url('diagnostico/admin/cuestionarios/importar'),
                'importarInicial' => site_url('diagnostico/admin/cuestionarios/importar/inicial'),
                'vincular' => site_url('diagnostico/admin/cuestionarios/vincular'),
            ],
        ]);
    }

    public function datos()
    {
        $filtros = [
            'nombre' => $this->request->getGet('nombre'),
            'version' => $this->request->getGet('version'),
            'tipo' => $this->request->getGet('tipo'),
            'estado' => $this->request->getGet('estado'),
            'desde' => $this->request->getGet('desde'),
            'hasta' => $this->request->getGet('hasta'),
            'q' => $this->request->getGet('q'),
        ];
        foreach ($filtros as $clave => $valor) {
            $filtros[$clave] = is_string($valor) ? trim($valor) : '';
        }
        $page = max(1, min(100000, (int) ($this->request->getGet('page') ?: 1)));
        $perPage = (int) ($this->request->getGet('per_page') ?: 20);
        try {
            $resultado = $this->servicio()->listar($filtros, $page, $perPage);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios listado: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo cargar el listado de cuestionarios.'], 500);
        }

        return $this->json($resultado + ['ok' => true]);
    }

    public function crear()
    {
        try {
            $entrada = $this->entrada();
            $version = $this->texto($entrada['version'] ?? '', DiagnosticoConfig::limites()['maxLongitudVersion']);
            $nombre = $this->texto($entrada['nombre'] ?? '', DiagnosticoConfig::limites()['maxLongitudNombre']);
            if ($version === '') {
                throw new DiagnosticoVersionException('El identificador de versión es obligatorio.', 422, [
                    ['campo' => 'version', 'mensaje' => 'El identificador de versión es obligatorio.'],
                ]);
            }
            if ($nombre === '') {
                throw new DiagnosticoVersionException('El nombre del cuestionario es obligatorio.', 422, [
                    ['campo' => 'nombre', 'mensaje' => 'El nombre del cuestionario es obligatorio.'],
                ]);
            }
            $tipo = $this->texto($entrada['tipo'] ?? '', 20);
            if ($tipo !== '' && ! in_array($tipo, DiagnosticoConfig::TIPOS, true)) {
                throw new DiagnosticoVersionException('Tipo de cuestionario no válido.', 422, [
                    ['campo' => 'tipo', 'mensaje' => 'Selecciona un tipo de cuestionario válido.'],
                ]);
            }
            $bloques = $entrada['bloques'] ?? [];
            if (! is_array($bloques) || ! array_is_list($bloques)) {
                throw new DiagnosticoVersionException('La estructura de componentes no es válida.', 422);
            }
            $versionRow = $this->servicio()->crearBorrador([
                'version' => $version,
                'nombre' => $nombre,
                'descripcion' => $this->texto($entrada['descripcion'] ?? '', 2000),
                'tipo' => $tipo,
                'bloques' => $bloques,
            ]);

            return $this->json(['ok' => true, 'version' => $this->resumen($versionRow)], 201);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios crear: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo crear el cuestionario.'], 500);
        }
    }

    public function editar($id)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $id = (int) $id;
        $version = $this->servicio()->obtener($id);
        if (! $version) {
            return $this->response->setStatusCode(404)->setBody('Versión de cuestionario no encontrada.');
        }
        $version['es_actual'] = $version['estado'] === 'publicado';

        return view('diagnostico/admin/cuestionarios/editor', [
            'version' => $version,
            'config' => $version['configuracion'],
            'editable' => $version['estado'] === 'borrador',
            'limites' => DiagnosticoConfig::limites(),
            'urls' => [
                'guardar' => site_url('diagnostico/admin/cuestionarios/guardar/' . $id),
                'publicar' => site_url('diagnostico/admin/cuestionarios/publicar/' . $id),
                'archivar' => site_url('diagnostico/admin/cuestionarios/archivar/' . $id),
                'duplicar' => site_url('diagnostico/admin/cuestionarios/duplicar/' . $id),
                'eliminar' => site_url('diagnostico/admin/cuestionarios/eliminar/' . $id),
                'vistaPrevia' => site_url('diagnostico/admin/cuestionarios/vista-previa/' . $id),
                'exportar' => site_url('diagnostico/admin/cuestionarios/exportar/' . $id),
                'lista' => site_url('diagnostico/admin/cuestionarios'),
                'editar' => site_url('diagnostico/admin/cuestionarios/editar'),
            ],
        ]);
    }

    public function guardar($id)
    {
        try {
            $id = (int) $id;
            $entrada = $this->entrada();
            $token = $this->texto($entrada['hash_configuracion'] ?? $entrada['token'] ?? '', 128);
            $config = $entrada['configuracion'] ?? null;
            if (! is_array($config)) {
                // También aceptar los campos directamente en la raíz.
                $config = $entrada;
            }
            if (! array_key_exists('bloques', $config) || ! is_array($config['bloques'])) {
                throw new DiagnosticoVersionException('La configuración enviada no contiene componentes.', 422);
            }
            $resultado = $this->servicio()->actualizarBorrador($id, $config, $token);

            return $this->json([
                'ok' => true,
                'version' => $this->resumen($resultado),
                'configuracion' => $resultado['configuracion'],
                'hash_configuracion' => $resultado['hash_configuracion'],
                'updated_at' => $resultado['updated_at'],
            ]);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios guardar: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo guardar el borrador.'], 500);
        }
    }

    public function duplicar($id)
    {
        try {
            $entrada = $this->entrada();
            $nuevaVersion = $this->texto($entrada['nueva_version'] ?? '', 100);
            $nuevoNombre = $this->texto($entrada['nuevo_nombre'] ?? '', 150);
            $resultado = $this->servicio()->duplicar(
                (int) $id,
                $nuevaVersion === '' ? null : $nuevaVersion,
                $nuevoNombre === '' ? null : $nuevoNombre
            );

            return $this->json(['ok' => true, 'version' => $this->resumen($resultado)], 201);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios duplicar: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo duplicar la versión.'], 500);
        }
    }

    public function eliminar($id)
    {
        try {
            $this->servicio()->eliminarBorrador((int) $id);

            return $this->json(['ok' => true]);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios eliminar: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo eliminar el borrador.'], 500);
        }
    }

    public function publicar($id)
    {
        try {
            $resultado = $this->servicio()->publicar((int) $id);
            session()->setFlashdata('ok', 'Versión publicada. La versión activa anterior, si existía, fue archivada automáticamente.');

            return $this->json(['ok' => true, 'version' => $this->resumen($resultado)]);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios publicar: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo publicar la versión.'], 500);
        }
    }

    public function archivar($id)
    {
        try {
            $resultado = $this->servicio()->archivar((int) $id);
            session()->setFlashdata('ok', 'Versión archivada. El histórico se conserva y el formulario público quedará no disponible si no hay otra versión publicada.');

            return $this->json(['ok' => true, 'version' => $this->resumen($resultado)]);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios archivar: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo archivar la versión.'], 500);
        }
    }

    public function vistaPrevia($id)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $version = $this->servicio()->obtener((int) $id);
        if (! $version) {
            return $this->response->setStatusCode(404)->setBody('Versión de cuestionario no encontrada.');
        }
        $config = $version['configuracion'];
        $config['version'] = (string) ($version['version'] ?? '');
        $config['nombre'] = (string) $version['nombre'];
        $config['tipo'] = (string) $version['tipo'];
        $preview = true;
        $versionRow = $version;
        $token = bin2hex(random_bytes(32));
        $estados = \App\Libraries\DiagnosticoTerritorio::estados();
        $municipiosUrl = site_url('diagnostico/municipios');

        return view('diagnostico/formulario', compact('config', 'versionRow', 'token', 'estados', 'preview', 'municipiosUrl'));
    }

    public function exportar($id)
    {
        try {
            $datos = $this->servicio()->exportar((int) $id);
            $json = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                throw new DiagnosticoVersionException('No se pudo generar la exportación.', 500);
            }
            $nombre = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $datos['version']);
            $nombre = $nombre !== '' && $nombre !== null ? $nombre : 'cuestionario-' . (int) $id;

            return $this->response
                ->setHeader('Content-Type', 'application/json; charset=utf-8')
                ->setHeader('Content-Disposition', 'attachment; filename="cuestionario-' . $nombre . '.json"')
                ->setHeader('Cache-Control', 'no-store')
                ->setBody($json);
        } catch (DiagnosticoVersionException $e) {
            return $this->response->setStatusCode($e->status)->setBody($e->getMessage());
        }
    }

    public function ejemplo()
    {
        return $this->response
            ->setHeader('Content-Type', 'application/json; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="ejemplo-cuestionario.json"')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody($this->servicio()->ejemploJson());
    }

    private function leerArchivoJson(): string
    {
        $limites = DiagnosticoConfig::limites();
        $archivo = $this->request->getFile('archivo');
        if ($archivo !== null) {
            if ($archivo->getError() === UPLOAD_ERR_INI_SIZE || $archivo->getError() === UPLOAD_ERR_FORM_SIZE) {
                throw new DiagnosticoVersionException('El archivo JSON supera el tamaño máximo permitido.', 422);
            }
            if (! $archivo->isValid()) {
                throw new DiagnosticoVersionException('Selecciona un archivo JSON válido.', 422);
            }
            if ((int) $archivo->getSize() > $limites['maxBytesImportacion']) {
                throw new DiagnosticoVersionException('El archivo JSON supera el tamaño máximo permitido.', 422);
            }
            $contenido = file_get_contents($archivo->getTempName());
            if ($contenido === false) {
                throw new DiagnosticoVersionException('No se pudo leer el archivo JSON.', 422);
            }

            return $contenido;
        }
        $json = $this->request->getPost('json');
        if (is_string($json) && $json !== '') {
            return $json;
        }
        $cuerpo = (string) $this->request->getBody();
        if ($cuerpo !== '' && ! str_contains(strtolower((string) $this->request->getHeaderLine('Content-Type')), 'application/x-www-form-urlencoded')) {
            if (str_contains(strtolower((string) $this->request->getHeaderLine('Content-Type')), 'multipart/form-data')) {
                $json = $this->request->getPost('json');
                if (is_string($json) && $json !== '') {
                    return $json;
                }
            } else {
                return $cuerpo;
            }
        }
        throw new DiagnosticoVersionException('Selecciona un archivo JSON para importar.', 422);
    }

    public function importarPrevisualizar()
    {
        try {
            $json = $this->leerArchivoJson();
            $resultado = $this->servicio()->previsualizarJson($json);
            $config = $resultado['configuracion'];
            $bloques = [];
            foreach ($config['bloques'] as $bloque) {
                $bloques[] = [
                    'clave' => $bloque['clave'],
                    'titulo' => $bloque['titulo'],
                    'preguntas' => count($bloque['preguntas']),
                ];
            }

            return $this->json([
                'ok' => true,
                'previsualizacion' => [
                    'version' => $config['version'],
                    'nombre' => $config['nombre'],
                    'descripcion' => $config['descripcion'],
                    'tipo' => $config['tipo'],
                    'hash' => $resultado['hash'],
                    'bloques' => $resultado['bloques'],
                    'preguntas' => $resultado['preguntas'],
                    'detalle_bloques' => $bloques,
                    'colision_version' => $resultado['colision_version'],
                    'version_sugerida' => $resultado['version_sugerida'],
                ],
            ]);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios previsualizar importación: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo previsualizar el archivo JSON.'], 500);
        }
    }

    public function importar()
    {
        try {
            $json = $this->leerArchivoJson();
            $entrada = $this->entrada();
            $opciones = [
                'nueva_version' => is_string($entrada['nueva_version'] ?? null) ? $entrada['nueva_version'] : '',
                'nuevo_nombre' => is_string($entrada['nuevo_nombre'] ?? null) ? $entrada['nuevo_nombre'] : '',
            ];
            $resultado = $this->servicio()->importarJson($json, $opciones);

            return $this->json([
                'ok' => true,
                'version' => $this->resumen($resultado),
                'mensaje' => 'Cuestionario importado como borrador. No se publicó ni se sobrescribió ninguna versión existente.',
            ], 201);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios importar: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo importar el archivo JSON.'], 500);
        }
    }

    public function importarInicial()
    {
        try {
            $resultado = $this->servicio()->importarInicial();
            $version = $this->resumen($resultado['version'] ?? []);
            $mensaje = $resultado['creada']
                ? (($resultado['version']['estado'] ?? '') === 'publicado'
                    ? 'La configuración JSON actual se importó como versión publicada.'
                    : 'La configuración JSON actual se importó como borrador; ya existían versiones registradas.')
                : 'La configuración inicial ya existía; la importación es idempotente.';
            session()->setFlashdata('ok', $mensaje);

            return $this->json([
                'ok' => true,
                'creada' => (bool) $resultado['creada'],
                'version' => $version,
                'vinculacion' => $resultado['vinculacion'],
                'mensaje' => $mensaje,
            ]);
        } catch (DiagnosticoVersionException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage(), 'errores' => $e->errors], $e->status);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios importación inicial: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo completar la importación inicial.'], 500);
        }
    }

    public function vincular()
    {
        try {
            $resultado = $this->servicio()->vincularHistoricas();

            return $this->json(['ok' => true] + $resultado);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico cuestionarios vincular históricas: {msg}', ['msg' => $e->getMessage()]);

            return $this->json(['ok' => false, 'error' => 'No se pudo vincular las encuestas históricas.'], 500);
        }
    }

    /**
     * @param array<string, mixed> $version
     * @return array<string, mixed>
     */
    private function resumen(array $version): array
    {
        if (! isset($version['id'])) {
            return [];
        }

        return [
            'id' => (int) $version['id'],
            'nombre' => (string) ($version['nombre'] ?? ''),
            'version' => (string) ($version['version'] ?? ''),
            'descripcion' => (string) ($version['descripcion'] ?? ''),
            'tipo' => (string) ($version['tipo'] ?? ''),
            'estado' => (string) ($version['estado'] ?? ''),
            'hash_configuracion' => (string) ($version['hash_configuracion'] ?? ''),
            'version_origen_id' => $version['version_origen_id'] ?? null,
            'fecha_publicacion' => $version['fecha_publicacion'] ?? null,
            'fecha_archivado' => $version['fecha_archivado'] ?? null,
            'created_at' => $version['created_at'] ?? null,
            'updated_at' => $version['updated_at'] ?? null,
            'bloques_count' => (int) ($version['bloques_count'] ?? 0),
            'preguntas_count' => (int) ($version['preguntas_count'] ?? 0),
        ];
    }
}
