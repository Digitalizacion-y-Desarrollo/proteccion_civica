<?php
namespace App\Controllers;

use App\Libraries\DiagnosticoCalculo;
use App\Libraries\DiagnosticoTerritorio;
use InvalidArgumentException;
use Throwable;

class Diagnostico extends BaseController
{
    private function autorizado(): bool { return session()->get('diagnostico_auth') === true; }
    private function json(array $data, int $status = 200) { return $this->response->setStatusCode($status)->setJSON($data + ['csrf'=>csrf_hash()]); }
    private function config(): array
    {
        $raw = file_get_contents(APPPATH.'Config/diagnostico_preguntas.json');
        $config = json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        // Aísla cambios incluso si se olvida incrementar la versión visible.
        $config['version'] .= '-'.substr(hash('sha256',$raw),0,12);
        return $config;
    }
    public function index()
    {
        if ($this->autorizado()) return redirect()->to(site_url('diagnostico/formulario'));
        return view('diagnostico/login');
    }
    public function login()
    {
        if (!service('throttler')->check('diagnostico_login_'.hash('sha256',$this->request->getIPAddress()),8,60)) {
            return redirect()->to(site_url('diagnostico'))->with('error','Demasiados intentos. Intenta nuevamente en un minuto.');
        }
        $usuario = (string)env('diagnostico.usuario','');
        $hash = (string)env('diagnostico.passwordHash','');
        $u = $this->request->getPost('usuario'); $p = $this->request->getPost('password');
        if ($usuario === '' || $hash === '' || !is_string($u) || !is_string($p) || !hash_equals($usuario,$u) || !password_verify($p,$hash)) {
            return redirect()->to(site_url('diagnostico'))->with('error','Credenciales no válidas o acceso no configurado.');
        }
        session()->regenerate(true); session()->remove(['diagnostico_draft_scope','diagnostico_admin_auth']); session()->set('diagnostico_auth',true);
        return redirect()->to(site_url('diagnostico/formulario'));
    }
    public function formulario()
    {
        if (!$this->autorizado()) return redirect()->to(site_url('diagnostico'));
        if (!session()->has('diagnostico_draft_scope')) {
            session()->set('diagnostico_draft_scope', bin2hex(random_bytes(16)));
        }
        $this->response->setHeader('Cache-Control','no-store');
        $config = $this->config();
        $token = bin2hex(random_bytes(32));
        $tokens = session()->get('diagnostico_tokens') ?? [];
        $tokens[$token] = $config['version'];
        session()->set('diagnostico_tokens',array_slice($tokens,-10,null,true));
        return view('diagnostico/formulario',['config'=>$config,'token'=>$token,'estados'=>DiagnosticoTerritorio::estados()]);
    }
    public function municipios($estado)
    {
        if (!$this->autorizado()) return $this->json(['error'=>'Inicia sesión.'],401);
        if (!isset(DiagnosticoTerritorio::estados()[$estado])) return $this->json(['error'=>'Entidad no válida.'],422);
        try {
            $territorio = new DiagnosticoTerritorio();
            return $this->json(['municipios'=>(object)$territorio->municipios($estado),'titulares'=>(object)$territorio->titulares($estado)]);
        } catch (Throwable $e) {
            log_message('error','Diagnóstico catálogo: {msg}',['msg'=>$e->getMessage()]);
            return $this->json(['error'=>'No se pudo cargar el catálogo. Intenta nuevamente.'],503);
        }
    }
    public function estadoEnvio($token)
    {
        if (!$this->autorizado()) return $this->json(['error'=>'Inicia sesión nuevamente.'],401);
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return $this->json(['error'=>'Token no válido.'],422);
        $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $row = db_connect()->table('diagnostico_encuestas')->select('id,estado,municipio,fecha_registro')->where('token',$token)->get()->getRowArray();
            if ($row) {
                return $this->json([
                    'registrado'=>true,
                    'folio'=>$row['id'],
                    'estado'=>$row['estado'],
                    'municipio'=>$row['municipio'],
                    'fecha_registro'=>$row['fecha_registro'],
                ]);
            }
            $tokens = session()->get('diagnostico_tokens') ?? [];
            return $this->json(['registrado'=>false,'reintento'=>isset($tokens[$token]) && $tokens[$token] === $this->config()['version']]);
        } catch (Throwable $e) {
            log_message('error','Diagnóstico verificación de envío: {msg}',['msg'=>$e->getMessage()]);
            return $this->json(['error'=>'No se pudo verificar el envío. Intenta nuevamente.'],503);
        }
    }
    private function texto($valor, int $max): ?string
    {
        if ($valor === null || $valor === '') return null;
        if (!is_string($valor) || mb_strlen($valor)>$max) throw new InvalidArgumentException('Un campo de texto supera la longitud permitida.');
        return trim($valor) ?: null;
    }
    private function numeroOpcional($valor, bool $decimal = false)
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $patron = $decimal
            ? '/^\d{1,9}(?:\.\d{1,2})?$/D'
            : '/^\d{1,9}$/D';

        if (!is_string($valor) || !preg_match($patron, $valor)) {
            throw new InvalidArgumentException('Existe un campo numérico no válido.');
        }

        return $decimal ? $valor : (int) $valor;
    }
    private function fechaOpcional($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (!is_string($valor) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor) ||
            !checkdate(
                (int) substr($valor, 5, 2),
                (int) substr($valor, 8, 2),
                (int) substr($valor, 0, 4)
            )) {
            throw new InvalidArgumentException('Fecha de aplicación no válida.');
        }

        return $valor;
    }
    public function guardar()
    {
        if (!$this->autorizado()) return $this->json(['error'=>'Inicia sesión nuevamente.'],401);
        $d = $this->request->getPost(); $token = $d['token'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return $this->json(['error'=>'Token no válido.'],422);
        $tokens = session()->get('diagnostico_tokens') ?? [];
        $db = db_connect();
        // Reenvíos con el mismo folio no generan encuestas adicionales.
        $prev = $db->table('diagnostico_encuestas')->select('id,estado,municipio,fecha_registro')->where('token',$token)->get()->getRowArray();
        if ($prev) return $this->confirmacion($prev);
        if (!isset($tokens[$token])) return $this->json(['error'=>'Formulario vencido. Abre uno nuevo.'],409);
        $config = $this->config();
        if ($tokens[$token] !== $config['version']) return $this->json(['error'=>'Cambió el cuestionario. Abre uno nuevo.'],409);
        try {
            $estado = $d['estado'] ?? ''; $mun = $d['municipio'] ?? '';
            if (!is_string($estado) || !isset(DiagnosticoTerritorio::estados()[$estado]) || !is_string($mun)) throw new InvalidArgumentException('Selecciona estado y municipio.');
            $lista = (new DiagnosticoTerritorio())->municipios($estado);
            if (!isset($lista[$mun])) throw new InvalidArgumentException('Municipio no válido para esa entidad.');
            if (!is_array($d['r'] ?? null) || !is_array($d['j'] ?? [])) throw new InvalidArgumentException('Respuestas no válidas.');
            $calc = DiagnosticoCalculo::calcular($config['bloques'],$d['r'],$d['j'] ?? []);
            $row = ['token'=>$token,'version'=>$config['version'],'cve_estado'=>$estado,'estado'=>DiagnosticoTerritorio::estados()[$estado],
                'cve_municipio'=>$mun,'municipio'=>$lista[$mun], 'puntos'=>$calc['puntos'],'maximo_aplicable'=>$calc['maximo_aplicable'],
                'fecha_registro'=>date('Y-m-d H:i:s')];
            $row += [
                'poblacion_total' => $this->numeroOpcional($d['poblacion_total'] ?? null),
                'presidente_municipal' => $this->texto($d['presidente_municipal'] ?? null, 200),
                'dependencia_responsable' => $this->texto($d['dependencia_responsable'] ?? null, 250),
                'titular_area' => $this->texto($d['titular_area'] ?? null, 200),
                'numero_juzgados' => $this->numeroOpcional($d['numero_juzgados'] ?? null),
                'numero_jueces' => $this->numeroOpcional($d['numero_jueces'] ?? null),
                'horario_funcionamiento' => $this->texto($d['horario_funcionamiento'] ?? null, 250),
                'infracciones_mensuales' => $this->numeroOpcional($d['infracciones_mensuales'] ?? null, true),
                'conflictos_mensuales' => $this->numeroOpcional($d['conflictos_mensuales'] ?? null, true),
                'fecha_aplicacion' => $this->fechaOpcional($d['fecha_aplicacion'] ?? null),
                'nombre_cargo' => $this->texto($d['nombre_cargo'] ?? null, 300),
            ];
        } catch (InvalidArgumentException $e) { return $this->json(['error'=>$e->getMessage()],422); }
        catch (Throwable $e) { log_message('error','Diagnóstico validación: {msg}',['msg'=>$e->getMessage()]); return $this->json(['error'=>'No fue posible validar el formulario. Intenta de nuevo.'],503); }
        $db->transBegin();
        try {
            if (!$db->table('diagnostico_encuestas')->insert($row)) throw new \RuntimeException('No se guardó la encuesta.');
            $id = $db->insertID();
            foreach ($calc['resultados'] as $r) {
                if (!$db->table('diagnostico_resultados')->insert(['encuesta_id'=>$id]+$r)) throw new \RuntimeException('No se guardó el componente.');
            }
            if (!$db->transStatus() || !$db->transCommit()) throw new \RuntimeException('Transacción fallida.');
            return $this->confirmacion(['id'=>$id]+$row);
        } catch (Throwable $e) {
            $db->transRollback();
            $prev = $db->table('diagnostico_encuestas')->select('id,estado,municipio,fecha_registro')->where('token',$token)->get()->getRowArray();
            if ($prev) return $this->confirmacion($prev);
            log_message('error','Diagnóstico guardado: {msg}',['msg'=>$e->getMessage()]);
            return $this->json(['error'=>'No se guardó la encuesta. Puedes reintentar sin duplicarla.'],500);
        }
    }
    private function confirmacion(array $row)
    {
        return $this->json(['ok'=>true,'folio'=>$row['id'],'estado'=>$row['estado'],'municipio'=>$row['municipio'],'fecha_registro'=>$row['fecha_registro']]);
    }
    public function salir()
    {
        session()->remove(['diagnostico_auth','diagnostico_tokens','diagnostico_draft_scope']); session()->regenerate(true);
        return redirect()->to(site_url('diagnostico'));
    }
}
