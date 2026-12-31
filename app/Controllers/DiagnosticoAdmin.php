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
        $versions = db_connect()->table('diagnostico_encuestas')->distinct()->select('version')->orderBy('version', 'DESC')->get()->getResultArray();
        return view('diagnostico/admin/index', [
            'estados' => DiagnosticoTerritorio::estados(),
            'versiones' => array_column($versions, 'version'),
            'niveles' => [...array_keys(DiagnosticoCriterios::NIVELES), 'Consolidado', 'Sin evaluación aplicable'],
        ]);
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
        if ($nivel === 'Sin evaluación aplicable') {
            $builder->where('e.maximo_aplicable', 0);
            return;
        }
        $limiteAnterior = null;
        foreach (DiagnosticoCriterios::NIVELES as $nombre => $limite) {
            if ($nivel === $nombre) {
                $builder->where('e.maximo_aplicable >', 0);
                if ($limiteAnterior !== null) $builder->where('100 * e.puntos > ' . (int)$limiteAnterior . ' * e.maximo_aplicable', null, false);
                $builder->where('100 * e.puntos <= ' . (int)$limite . ' * e.maximo_aplicable', null, false);
                return;
            }
            $limiteAnterior = $limite;
        }
        if ($nivel === 'Consolidado') {
            $builder->where('e.maximo_aplicable >', 0);
            $builder->where('100 * e.puntos > ' . (int)$limiteAnterior . ' * e.maximo_aplicable', null, false);
        }
    }

    public function datos()
    {
        $builder = db_connect()->table('diagnostico_encuestas e')->select('e.id,e.estado,e.municipio,e.presidente_municipal,e.fecha_registro,e.puntos,e.maximo_aplicable,e.estado_validacion');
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
        foreach ($rows as &$row) {
            $row['porcentaje'] = DiagnosticoCalculo::porcentaje((int)$row['puntos'], (int)$row['maximo_aplicable']);
            $row['nivel'] = DiagnosticoCalculo::nivel((int)$row['puntos'], (int)$row['maximo_aplicable']);
        }
        return $this->json(['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/20))]);
    }

    public function detalle($id)
    {
        $db = db_connect();
        $encuesta = $db->table('diagnostico_encuestas')->where('id', (int)$id)->get()->getRowArray();
        if (!$encuesta) return $this->response->setStatusCode(404)->setBody('Encuesta no encontrada.');
        $resultados = $db->table('diagnostico_resultados')->where('encuesta_id', (int)$id)->orderBy('componente')->get()->getResultArray();
        $this->response->setHeader('Cache-Control', 'no-store');
        return view('diagnostico/admin/detalle', [
            'encuesta'=>$encuesta,
            'resultados'=>$resultados,
            'cantidad'=>1,
            'sugerencias'=>DiagnosticoCalculo::sugerencias($resultados),
            'porcentaje'=>DiagnosticoCalculo::porcentaje((int)$encuesta['puntos'], (int)$encuesta['maximo_aplicable']),
            'nivel'=>DiagnosticoCalculo::nivel((int)$encuesta['puntos'], (int)$encuesta['maximo_aplicable']),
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
        $groups = ['e.version'];
        $select = 'e.version,COUNT(DISTINCT e.id) encuestas_contestadas,SUM(' . ($agrupacion === 'componente' ? 'r.puntos' : 'e.puntos') . ') puntos,SUM(' . ($agrupacion === 'componente' ? 'r.maximo_aplicable' : 'e.maximo_aplicable') . ') maximo_aplicable';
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
        foreach ($rows as &$row) {
            $row['porcentaje'] = DiagnosticoCalculo::porcentaje((int)$row['puntos'], (int)$row['maximo_aplicable']);
            $row['nivel'] = DiagnosticoCalculo::nivel((int)$row['puntos'], (int)$row['maximo_aplicable']);
        }
        return $this->json(['rows'=>$rows,'agrupacion'=>$agrupacion,'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/50))]);
    }
}
