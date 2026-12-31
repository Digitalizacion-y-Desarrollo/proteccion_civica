<?php
namespace App\Controllers;

use App\Libraries\DiagnosticoCalculo;
use App\Libraries\DiagnosticoTerritorio;
use App\Config\DiagnosticoCriterios;
use InvalidArgumentException;

final class DiagnosticoAdmin extends BaseController
{
    private function json(array $data, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON($data);
    }

    public function loginForm()
    {
        if (session()->get('diagnostico_admin_auth') === true) return redirect()->to(site_url('diagnostico/admin'));
        return view('diagnostico/admin/login');
    }

    public function login()
    {
        if (!service('throttler')->check('diagnostico_admin_login_' . hash('sha256', $this->request->getIPAddress()), 8, 60)) {
            return redirect()->to(site_url('diagnostico/admin/login'))->with('error', 'Demasiados intentos. Intenta de nuevo en un minuto.');
        }
        $usuario = (string) env('diagnostico.adminUsuario', '');
        $hash = (string) env('diagnostico.adminPasswordHash', '');
        $u = $this->request->getPost('usuario');
        $p = $this->request->getPost('password');
        if ($usuario === '' || $hash === '' || !is_string($u) || !is_string($p)
            || !hash_equals($usuario, $u) || !password_verify($p, $hash)) {
            return redirect()->to(site_url('diagnostico/admin/login'))->with('error', 'Credenciales administrativas no válidas o no configuradas.');
        }
        session()->regenerate(true);
        session()->remove(['diagnostico_auth', 'diagnostico_tokens', 'diagnostico_draft_scope']);
        session()->set('diagnostico_admin_auth', true);
        return redirect()->to(site_url('diagnostico/admin'));
    }

    public function salir()
    {
        session()->remove('diagnostico_admin_auth');
        session()->regenerate(true);
        return redirect()->to(site_url('diagnostico/admin/login'));
    }

    public function index()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $db = db_connect();
        $versions = array_column(
            $db->table('diagnostico_encuestas')->distinct()->select('version')->orderBy('version', 'DESC')->get()->getResultArray(),
            'version'
        );
        try {
            $registradas = array_column(
                $db->table('diagnostico_versiones')->select('version')->where('version IS NOT NULL', null, false)->orderBy('version', 'DESC')->get()->getResultArray(),
                'version'
            );
            $versions = array_values(array_unique(array_filter(array_merge($versions, $registradas), static fn ($v) => is_string($v) && $v !== '')));
            rsort($versions, SORT_STRING);
        } catch (\Throwable) {
            // Compatibilidad con instalaciones que aún no tienen la tabla de versiones.
        }
        $niveles = array_keys(DiagnosticoCriterios::NIVELES);
        foreach ($this->mapaCriteriosHistoricos()['id'] as $criterios) {
            if (is_array($criterios['niveles'] ?? null)) {
                $niveles = array_merge($niveles, array_keys($criterios['niveles']));
            }
        }
        return view('diagnostico/admin/index', [
            'estados' => DiagnosticoTerritorio::estados(),
            'versiones' => $versions,
            'niveles' => array_values(array_unique([...$niveles, 'Consolidado', 'Sin evaluación aplicable'])),
        ]);
    }

    /**
     * Carga las reglas históricas por versión para interpretar encuestas ya registradas.
     *
     * @return array{id: array<int, array<string, mixed>>, version: array<string, array<string, mixed>>}
     */
    private function mapaCriteriosHistoricos(): array
    {
        $mapa = ['id' => [], 'version' => []];
        try {
            $rows = db_connect()->table('diagnostico_versiones')->select('id,version,configuracion')->get()->getResultArray();
        } catch (\Throwable) {
            return $mapa;
        }
        foreach ($rows as $row) {
            try {
                $config = is_array($row['configuracion'])
                    ? $row['configuracion']
                    : json_decode((string) $row['configuracion'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                continue;
            }
            $criterios = is_array($config['criterios'] ?? null) ? $config['criterios'] : null;
            if ($criterios === null) {
                continue;
            }
            $mapa['id'][(int) $row['id']] = $criterios;
            if ((string) ($row['version'] ?? '') !== '') {
                $mapa['version'][(string) $row['version']] = $criterios;
            }
        }

        return $mapa;
    }

    /**
     * @param array<string, mixed> $encuesta
     * @param array{id: array<int, array<string, mixed>>, version: array<string, array<string, mixed>>} $mapa
     * @return array<string, mixed>|null
     */
    private function criteriosDeEncuesta(array $encuesta, array $mapa): ?array
    {
        $versionId = (int) ($encuesta['version_id'] ?? 0);
        if ($versionId > 0 && isset($mapa['id'][$versionId])) {
            return $mapa['id'][$versionId];
        }
        $version = (string) ($encuesta['version'] ?? '');
        if ($version !== '' && isset($mapa['version'][$version])) {
            return $mapa['version'][$version];
        }

        return null;
    }

    public function municipios($estado)
    {
        if (!isset(DiagnosticoTerritorio::estados()[$estado])) return $this->json(['error'=>'Entidad no válida.'], 422);
        return $this->json(['municipios'=>(object)(new DiagnosticoTerritorio())->municipios($estado)]);
    }

    private function filtros($builder): void
    {
        $estado = $this->request->getGet('estado');
        $municipio = $this->request->getGet('municipio');
        $version = $this->request->getGet('version');
        $validacion = $this->request->getGet('validacion');
        $desde = $this->request->getGet('desde');
        $hasta = $this->request->getGet('hasta');
        if (is_string($estado) && isset(DiagnosticoTerritorio::estados()[$estado])) $builder->where('e.cve_estado', $estado);
        if (is_string($municipio) && preg_match('/^[0-9]{5}$/D', $municipio)) $builder->where('e.cve_municipio', $municipio);
        if (is_string($version) && $version !== '' && strlen($version) <= 100) $builder->where('e.version', $version);
        if (in_array($validacion, ['pendiente', 'validado'], true)) $builder->where('e.estado_validacion', $validacion);
        if ($this->fechaValida($desde)) $builder->where('e.fecha_registro >=', $desde . ' 00:00:00');
        if ($this->fechaValida($hasta)) $builder->where('e.fecha_registro <=', $hasta . ' 23:59:59');
    }

    private function fechaValida($fecha): bool
    {
        return is_string($fecha) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)
            && checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4));
    }

    private function filtroNivel($builder, $nivel): void
    {
        if (!is_string($nivel) || $nivel === '') return;
        if ($nivel === 'Sin evaluación aplicable') {
            $builder->where('e.maximo_aplicable', 0);
            return;
        }
        $mapa = $this->mapaCriteriosHistoricos();
        $aplicarRango = static function ($query, array $niveles) use ($nivel): void {
            asort($niveles, SORT_NUMERIC);
            $anterior = null;
            foreach ($niveles as $nombre => $limite) {
                if ($nivel === $nombre) {
                    $query->where('e.maximo_aplicable >', 0);
                    if ($anterior !== null) $query->where('100 * e.puntos > ' . (int) $anterior . ' * e.maximo_aplicable', null, false);
                    $query->where('100 * e.puntos <= ' . (int) $limite . ' * e.maximo_aplicable', null, false);
                    return;
                }
                $anterior = $limite;
            }
            if ($nivel === 'Consolidado' && $anterior !== null) {
                $query->where('e.maximo_aplicable >', 0);
                $query->where('100 * e.puntos > ' . (int) $anterior . ' * e.maximo_aplicable', null, false);
                return;
            }
            $query->where('1 = 0', null, false);
        };
        $builder->groupStart();
        foreach ($mapa['id'] as $id => $criterios) {
            $builder->orGroupStart()->where('e.version_id', $id);
            $aplicarRango($builder, $criterios['niveles'] ?? DiagnosticoCriterios::NIVELES);
            $builder->groupEnd();
        }
        foreach ($mapa['version'] as $version => $criterios) {
            $builder->orGroupStart()->where('e.version_id', null)->where('e.version', $version);
            $aplicarRango($builder, $criterios['niveles'] ?? DiagnosticoCriterios::NIVELES);
            $builder->groupEnd();
        }
        $builder->orGroupStart()->where('e.version_id', null);
        if ($mapa['version'] !== []) $builder->whereNotIn('e.version', array_keys($mapa['version']));
        $aplicarRango($builder, DiagnosticoCriterios::NIVELES);
        $builder->groupEnd()->groupEnd();
    }

    public function datos()
    {
        $builder = db_connect()->table('diagnostico_encuestas e')->select('e.id,e.version,e.version_id,e.estado,e.municipio,e.presidente_municipal,e.fecha_registro,e.puntos,e.maximo_aplicable,e.estado_validacion');
        $this->filtros($builder);
        $this->filtroNivel($builder, $this->request->getGet('nivel'));
        $busqueda = $this->request->getGet('q');
        if (is_string($busqueda) && trim($busqueda) !== '') {
            $busqueda = mb_substr(trim($busqueda), 0, 100);
            $builder->groupStart()->like('e.estado', $busqueda)->orLike('e.municipio', $busqueda)->orLike('e.presidente_municipal', $busqueda);
            if (ctype_digit($busqueda)) $builder->orWhere('e.id', (int)$busqueda);
            $builder->groupEnd();
        }
        $total = (clone $builder)->countAllResults();
        $page = max(1, min(100000, (int)($this->request->getGet('page') ?: 1)));
        $rows = $builder->orderBy('e.id', 'DESC')->limit(20, ($page - 1) * 20)->get()->getResultArray();
        $mapaCriterios = $this->mapaCriteriosHistoricos();
        foreach ($rows as &$row) {
            $criterios = $this->criteriosDeEncuesta($row, $mapaCriterios);
            $row['porcentaje'] = DiagnosticoCalculo::porcentaje((int)$row['puntos'], (int)$row['maximo_aplicable']);
            $row['nivel'] = DiagnosticoCalculo::nivel((int)$row['puntos'], (int)$row['maximo_aplicable'], $criterios);
        }
        return $this->json(['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/20))]);
    }

    public function detalle($id)
    {
        $db = db_connect();
        $encuesta = $db->table('diagnostico_encuestas')->where('id', (int)$id)->get()->getRowArray();
        if (!$encuesta) return $this->response->setStatusCode(404)->setBody('Encuesta no encontrada.');
        $resultados = $db->table('diagnostico_resultados')->where('encuesta_id', (int)$id)->orderBy('componente')->get()->getResultArray();
        $justificaciones = $db->table('diagnostico_justificaciones')->where('encuesta_id', (int)$id)->orderBy('id', 'ASC')->get()->getResultArray();
        $moduloDisponible = array_key_exists('modulo_justificaciones', $encuesta);
        $criterios = $this->criteriosDeEncuesta($encuesta, $this->mapaCriteriosHistoricos());
        $this->response->setHeader('Cache-Control', 'no-store');
        return view('diagnostico/admin/detalle', [
            'encuesta'=>$encuesta,
            'resultados'=>$resultados,
            'justificaciones'=>$justificaciones,
            'moduloJustificaciones'=>!$moduloDisponible || (int)$encuesta['modulo_justificaciones'] === 1,
            'cantidad'=>1,
            'sugerencias'=>DiagnosticoCalculo::sugerencias($resultados, $criterios),
            'porcentaje'=>DiagnosticoCalculo::porcentaje((int)$encuesta['puntos'], (int)$encuesta['maximo_aplicable']),
            'nivel'=>DiagnosticoCalculo::nivel((int)$encuesta['puntos'], (int)$encuesta['maximo_aplicable'], $criterios),
        ]);
    }

    public function justificaciones()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        if ($this->request->getGet('formato') === 'json') {
            return $this->justificacionesDatos();
        }
        $db = db_connect();
        $estado = $this->request->getGet('estado');
        $estado = is_string($estado) && isset(DiagnosticoTerritorio::estados()[$estado]) ? $estado : '';
        $municipio = $this->request->getGet('municipio');
        $municipio = is_string($municipio) && preg_match('/^[0-9]{5}$/D', $municipio) ? $municipio : '';
        $folio = $this->request->getGet('folio');
        $folio = is_string($folio) && preg_match('/^\d{1,18}$/D', $folio) ? $folio : '';
        $version = $this->request->getGet('version');
        $version = is_string($version) && $version !== '' && strlen($version) <= 100 ? $version : '';
        $componente = $this->request->getGet('componente');
        $componente = is_string($componente) && $componente !== '' && mb_strlen($componente) <= 80 ? $componente : '';
        $respuesta = $this->request->getGet('respuesta');
        $respuesta = is_string($respuesta) && in_array($respuesta, ['si', 'parcial', 'no', 'na'], true) ? $respuesta : '';
        $desde = $this->request->getGet('desde');
        $desde = $this->fechaValida($desde) ? $desde : '';
        $hasta = $this->request->getGet('hasta');
        $hasta = $this->fechaValida($hasta) ? $hasta : '';
        $busqueda = $this->request->getGet('q');
        $busqueda = is_string($busqueda) ? mb_substr(trim($busqueda), 0, 100) : '';

        $filtros = [
            'estado' => $estado,
            'municipio' => $municipio,
            'folio' => $folio,
            'version' => $version,
            'componente' => $componente,
            'respuesta' => $respuesta,
            'desde' => $desde,
            'hasta' => $hasta,
            'q' => $busqueda,
        ];

        $versiones = array_column(
            $db->table('diagnostico_encuestas')->distinct()->select('version')->orderBy('version', 'DESC')->get()->getResultArray(),
            'version'
        );
        $componentes = $db->table('diagnostico_justificaciones')
            ->select('componente, MAX(nombre_componente) AS nombre_componente', false)
            ->groupBy('componente')
            ->orderBy('componente', 'ASC')
            ->get()
            ->getResultArray();
        $municipios = [];
        if ($estado !== '') {
            try {
                $municipios = (new DiagnosticoTerritorio())->municipios($estado);
            } catch (\Throwable) {
                $municipios = [];
            }
        }

        $this->response->setHeader('Cache-Control', 'no-store');
        return view('diagnostico/admin/justificaciones', [
            'estados' => DiagnosticoTerritorio::estados(),
            'municipios' => $municipios,
            'versiones' => $versiones,
            'componentes' => $componentes,
            'filtros' => $filtros,
            'respuestas' => [
                'si' => 'Sí',
                'parcial' => 'Parcialmente',
                'no' => 'No',
                'na' => 'No aplica',
            ],
        ]);
    }

    private function filtrosJustificaciones($builder): void
    {
        $estado = $this->request->getGet('estado');
        if (is_string($estado) && isset(DiagnosticoTerritorio::estados()[$estado])) {
            $builder->where('e.cve_estado', $estado);
        }
        $municipio = $this->request->getGet('municipio');
        if (is_string($municipio) && preg_match('/^[0-9]{5}$/D', $municipio)) {
            $builder->where('e.cve_municipio', $municipio);
        }
        $folio = $this->request->getGet('folio');
        if (is_string($folio) && preg_match('/^\d{1,18}$/D', $folio)) {
            $builder->where('e.id', (int) $folio);
        }
        $version = $this->request->getGet('version');
        if (is_string($version) && $version !== '' && strlen($version) <= 100) {
            $builder->where('e.version', $version);
        }
        $componente = $this->request->getGet('componente');
        if (is_string($componente) && $componente !== '' && mb_strlen($componente) <= 80) {
            $builder->where('j.componente', $componente);
        }
        $respuesta = $this->request->getGet('respuesta');
        if (is_string($respuesta) && in_array($respuesta, ['si', 'parcial', 'no', 'na'], true)) {
            $builder->where('j.respuesta', $respuesta);
        }
        $desde = $this->request->getGet('desde');
        if ($this->fechaValida($desde)) {
            $builder->where('e.fecha_registro >=', $desde . ' 00:00:00');
        }
        $hasta = $this->request->getGet('hasta');
        if ($this->fechaValida($hasta)) {
            $builder->where('e.fecha_registro <=', $hasta . ' 23:59:59');
        }
        $busqueda = $this->request->getGet('q');
        if (is_string($busqueda) && trim($busqueda) !== '') {
            $builder->like('j.justificacion', mb_substr(trim($busqueda), 0, 100));
        }
    }

    private function consultaJustificacionesBase()
    {
        $builder = db_connect()->table('diagnostico_justificaciones j')
            ->join('diagnostico_encuestas e', 'e.id=j.encuesta_id');
        $this->filtrosJustificaciones($builder);

        return $builder;
    }

    public function justificacionesDatos()
    {
        $resumen = $this->consultaJustificacionesBase()
            ->select('j.respuesta, COUNT(*) AS total', false)
            ->groupBy('j.respuesta')
            ->get()
            ->getResultArray();

        $indicadores = [
            'total_observaciones' => 0,
            'total_na' => 0,
            'total_si' => 0,
            'total_parcial' => 0,
            'total_no' => 0,
        ];
        foreach ($resumen as $fila) {
            $cantidad = (int) $fila['total'];
            $indicadores['total_observaciones'] += $cantidad;
            if ($fila['respuesta'] === 'na') {
                $indicadores['total_na'] += $cantidad;
            } elseif ($fila['respuesta'] === 'si') {
                $indicadores['total_si'] += $cantidad;
            } elseif ($fila['respuesta'] === 'parcial') {
                $indicadores['total_parcial'] += $cantidad;
            } elseif ($fila['respuesta'] === 'no') {
                $indicadores['total_no'] += $cantidad;
            }
        }

        $builder = $this->consultaJustificacionesBase();
        $total = (int) (clone $builder)->countAllResults();
        $porPagina = 20;
        $pages = max(1, (int) ceil($total / $porPagina));
        $page = min($pages, max(1, (int) ($this->request->getGet('page') ?: 1)));
        $rows = $builder
            ->select(
                'j.id AS id, e.id AS folio, e.estado, e.municipio, e.presidente_municipal, '
                . 'e.version, e.fecha_registro, j.componente, j.nombre_componente, '
                . 'j.pregunta_id, j.pregunta, j.respuesta, j.justificacion, j.created_at',
                false
            )
            ->orderBy('e.id', 'DESC')
            ->orderBy('j.componente', 'ASC')
            ->orderBy('j.id', 'ASC')
            ->limit($porPagina, ($page - 1) * $porPagina)
            ->get()
            ->getResultArray();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['folio'] = (int) $row['folio'];
        }
        unset($row);

        return $this->json([
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $porPagina,
            'indicadores' => $indicadores,
        ]);
    }

    private function texto($valor, int $max): ?string
    {
        if ($valor === null || $valor === '') return null;
        if (!is_string($valor) || mb_strlen($valor) > $max) throw new InvalidArgumentException('Un texto supera la longitud permitida.');
        return trim($valor) ?: null;
    }

    public function validar($id)
    {
        $db = db_connect();
        $actual = $db->table('diagnostico_encuestas')->select('id,estado_validacion')->where('id', (int)$id)->get()->getRowArray();
        if (!$actual) return $this->response->setStatusCode(404)->setBody('Encuesta no encontrada.');
        try {
            $accion = $this->request->getPost('accion');
            if (!in_array($accion, ['guardar', 'validar'], true)) throw new InvalidArgumentException('Acción no válida.');
            $responsable = $this->texto($this->request->getPost('responsable_validacion'), 200);
            if ($accion === 'validar' && $responsable === null) throw new InvalidArgumentException('Indica el responsable de validación.');
            $datos = [
                'fortalezas'=>$this->texto($this->request->getPost('fortalezas'), 4000),
                'areas_mejora'=>$this->texto($this->request->getPost('areas_mejora'), 4000),
                'observaciones_administrativas'=>$this->texto($this->request->getPost('observaciones_administrativas'), 4000),
                'responsable_validacion'=>$responsable,
            ];
            if ($accion === 'validar') {
                $datos['estado_validacion'] = 'validado';
                $datos['fecha_validacion'] = date('Y-m-d');
            }
            $db->table('diagnostico_encuestas')->where('id', (int)$id)->update($datos);
            return redirect()->to(site_url('diagnostico/admin/detalle/' . $id))->with('ok', $accion === 'validar' ? 'Diagnóstico validado.' : 'Observaciones guardadas.');
        } catch (InvalidArgumentException $e) {
            return redirect()->to(site_url('diagnostico/admin/detalle/' . $id))->with('error', $e->getMessage());
        }
    }

    public function territorio()
    {
        if ($this->request->getGet('formato') !== 'json') return redirect()->to(site_url('diagnostico/admin'));
        $agrupacion = $this->request->getGet('agrupar');
        if (!in_array($agrupacion, ['estado', 'municipio', 'componente', 'version'], true)) $agrupacion = 'municipio';
        $builder = db_connect()->table('diagnostico_encuestas e');
        $groups = ['e.version_id', 'e.version'];
        $select = 'e.version_id,e.version,COUNT(DISTINCT e.id) encuestas_contestadas,SUM(' . ($agrupacion === 'componente' ? 'r.puntos' : 'e.puntos') . ') puntos,SUM(' . ($agrupacion === 'componente' ? 'r.maximo_aplicable' : 'e.maximo_aplicable') . ') maximo_aplicable';
        if ($agrupacion === 'componente') {
            $builder->join('diagnostico_resultados r', 'r.encuesta_id=e.id');
            $groups[] = 'r.componente';
            $select .= ',r.componente,MAX(r.nombre_componente) nombre_componente';
        }
        if (in_array($agrupacion, ['estado', 'municipio', 'componente'], true)) {
            $groups[] = 'e.cve_estado';
            $select .= ',e.cve_estado,MAX(e.estado) estado';
        }
        if (in_array($agrupacion, ['municipio', 'componente'], true)) {
            $groups[] = 'e.cve_municipio';
            $select .= ',e.cve_municipio,MAX(e.municipio) municipio';
        }
        $builder->select($select, false);
        $this->filtros($builder);
        $this->filtroNivel($builder, $this->request->getGet('nivel'));
        $builder->groupBy($groups);
        $total = (clone $builder)->countAllResults();
        $page = max(1, min(100000, (int)($this->request->getGet('page') ?: 1)));
        $rows = $builder->orderBy('e.version', 'DESC')->limit(50, ($page - 1) * 50)->get()->getResultArray();
        $mapaCriterios = $this->mapaCriteriosHistoricos();
        foreach ($rows as &$row) {
            $criterios = $this->criteriosDeEncuesta($row, $mapaCriterios);
            $row['porcentaje'] = DiagnosticoCalculo::porcentaje((int)$row['puntos'], (int)$row['maximo_aplicable']);
            $row['nivel'] = DiagnosticoCalculo::nivel((int)$row['puntos'], (int)$row['maximo_aplicable'], $criterios);
        }
        return $this->json(['rows'=>$rows,'agrupacion'=>$agrupacion,'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/50))]);
    }
}
