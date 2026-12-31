<?php
namespace App\Controllers;

use App\Libraries\DiagnosticoCalculo;
use App\Libraries\DiagnosticoConfig;
use App\Libraries\DiagnosticoTerritorio;
use App\Libraries\DiagnosticoVersiones;
use InvalidArgumentException;
use Throwable;

class Diagnostico extends BaseController
{
    private function autorizado(): bool { return session()->get('diagnostico_auth') === true; }
    private function json(array $data, int $status = 200) { return $this->response->setStatusCode($status)->setJSON($data + ['csrf'=>csrf_hash()]); }

    /**
     * Obtiene la versión publicada desde la base de datos y verifica su integridad.
     *
     * @return array<string, mixed>|null
     */
    private function versionPublicada(): ?array
    {
        $version = (new DiagnosticoVersiones())->activa();
        if (! $version || ! is_array($version['configuracion'])) {
            return null;
        }
        $hash = DiagnosticoConfig::hash($version['configuracion']);
        if (! hash_equals((string) $version['hash_configuracion'], $hash)) {
            log_message('error', 'Diagnóstico: la versión publicada no supera la verificación de integridad.');
            return null;
        }

        return $version;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function capturaValida(string $token): ?array
    {
        $db = db_connect();
        $captura = $db->table('diagnostico_capturas')->where('token', $token)->get()->getRowArray();
        if (! $captura) {
            return null;
        }
        if (empty($captura['expira_en']) || strtotime((string) $captura['expira_en']) < time()) {
            return null;
        }
        $version = $db->table('diagnostico_versiones')->where('id', (int) $captura['version_id'])->get()->getRowArray();
        if (! $version || ! in_array($version['estado'], ['publicado', 'archivado'], true)) {
            return null;
        }
        if (! is_string($captura['hash_configuracion'])
            || ! hash_equals((string) $version['hash_configuracion'], (string) $captura['hash_configuracion'])
            || (string) $captura['version'] !== (string) $version['version']) {
            return null;
        }
        try {
            $config = is_array($version['configuracion'])
                ? $version['configuracion']
                : json_decode((string) $version['configuracion'], true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($config)) {
            return null;
        }
        $hash = DiagnosticoConfig::hash($config);
        if (! hash_equals((string) $version['hash_configuracion'], $hash)) {
            return null;
        }
        $version['configuracion'] = $config;

        return ['captura' => $captura, 'version' => $version];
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
        try {
            $version = $this->versionPublicada();
            if (! $version) {
                return view('diagnostico/no_disponible', [
                    'mensaje' => 'El instrumento se encuentra temporalmente no disponible. No hay una versión publicada vigente; contacta a la institución responsable.',
                ]);
            }
            $config = $version['configuracion'];
            $token = bin2hex(random_bytes(32));
            $limites = DiagnosticoConfig::limites();
            $ahora = date('Y-m-d H:i:s');
            $expira = date('Y-m-d H:i:s', time() + 60 * $limites['vigenciaCapturaMinutos']);
            $db = db_connect();
            $db->table('diagnostico_capturas')->insert([
                'token' => $token,
                'version_id' => (int) $version['id'],
                'version' => (string) $version['version'],
                'hash_configuracion' => (string) $version['hash_configuracion'],
                'emitida_en' => $ahora,
                'expira_en' => $expira,
                'encuesta_id' => null,
            ]);
            $tokens = session()->get('diagnostico_tokens') ?? [];
            $tokens[$token] = [
                'version_id' => (int) $version['id'],
                'version' => (string) $version['version'],
                'hash' => (string) $version['hash_configuracion'],
                'expires_at' => $expira,
            ];
            session()->set('diagnostico_tokens', array_slice($tokens, -20, null, true));
            return view('diagnostico/formulario', [
                'config' => $config,
                'versionRow' => $version,
                'token' => $token,
                'estados' => DiagnosticoTerritorio::estados(),
                'preview' => false,
                'municipiosUrl' => site_url('diagnostico/municipios'),
                'previewAcciones' => '',
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Diagnóstico formulario: {msg}', ['msg' => $e->getMessage()]);
            return view('diagnostico/no_disponible', [
                'mensaje' => 'El instrumento se encuentra temporalmente no disponible. Intenta nuevamente más tarde.',
            ]);
        }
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
                    'folio'=>(int)$row['id'],
                    'estado'=>$row['estado'],
                    'municipio'=>$row['municipio'],
                    'fecha_registro'=>$row['fecha_registro'],
                ]);
            }
            $reintento = $this->capturaValida($token) !== null;
            return $this->json(['registrado'=>false,'reintento'=>$reintento]);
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
        $db = db_connect();
        // Reenvíos con el mismo folio no generan encuestas adicionales.
        $prev = $db->table('diagnostico_encuestas')->select('id,estado,municipio,fecha_registro')->where('token',$token)->get()->getRowArray();
        if ($prev) return $this->confirmacion($prev);

        try {
            $referencia = $this->capturaValida($token);
            if (! $referencia) {
                $capturaExiste = $db->table('diagnostico_capturas')->where('token', $token)->countAllResults() > 0;
                return $this->json([
                    'error' => $capturaExiste
                        ? 'La referencia de captura expiró o no supera la validación de integridad. Abre un nuevo formulario.'
                        : 'Formulario vencido. Abre uno nuevo.',
                ], 409);
            }
            $captura = $referencia['captura'];
            $version = $referencia['version'];
            $config = $version['configuracion'];

            $estado = $d['estado'] ?? ''; $mun = $d['municipio'] ?? '';
            if (!is_string($estado) || !isset(DiagnosticoTerritorio::estados()[$estado]) || !is_string($mun)) throw new InvalidArgumentException('Selecciona estado y municipio.');
            $lista = (new DiagnosticoTerritorio())->municipios($estado);
            if (!isset($lista[$mun])) throw new InvalidArgumentException('Municipio no válido para esa entidad.');
            if (!is_array($d['r'] ?? null) || !is_array($d['j'] ?? [])) throw new InvalidArgumentException('Respuestas no válidas.');
            $indicadoresEntrada = $d['indicadores'] ?? null;
            if (!is_array($indicadoresEntrada) || array_diff(array_keys($indicadoresEntrada), array_keys(\App\Config\DiagnosticoIndicadores::CAMPOS))) throw new InvalidArgumentException('Indicadores no válidos.');
            $indicadores = [];
            foreach (\App\Config\DiagnosticoIndicadores::CAMPOS as $clave => [$etiqueta, $unidad, $decimal]) {
                $valor = $this->numeroOpcional($indicadoresEntrada[$clave] ?? null, $decimal);
                if ($valor === null) throw new InvalidArgumentException('Completa el indicador: ' . $etiqueta . '.');
                $indicadores[$clave] = $valor;
            }
            $observaciones = $d['j'] ?? [];
            $calc = DiagnosticoCalculo::calcular($config['bloques'],$d['r'],$observaciones,$config['criterios'] ?? null);
            $fecha = date('Y-m-d H:i:s');
            $justificaciones = [];
            foreach ($config['bloques'] as $bloque) {
                foreach ($bloque['preguntas'] as $pregunta) {
                    $preguntaId = $pregunta['id'];
                    $texto = $observaciones[$preguntaId] ?? null;
                    if (!is_string($texto) || trim($texto) === '') continue;
                    $justificaciones[] = [
                        'componente' => $bloque['clave'],
                        'nombre_componente' => $bloque['titulo'],
                        'pregunta_id' => $preguntaId,
                        'pregunta' => $pregunta['texto'],
                        'respuesta' => $d['r'][$preguntaId],
                        'justificacion' => trim($texto),
                        'created_at' => $fecha,
                    ];
                }
            }
            $row = ['token'=>$token,'version'=>(string)$version['version'],'cve_estado'=>$estado,'estado'=>DiagnosticoTerritorio::estados()[$estado],
                'cve_municipio'=>$mun,'municipio'=>$lista[$mun], 'puntos'=>$calc['puntos'],'maximo_aplicable'=>$calc['maximo_aplicable'],
                'fecha_registro'=>$fecha];
            if ($db->fieldExists('version_id', 'diagnostico_encuestas')) {
                $row['version_id'] = (int) $version['id'];
            }
            if ($db->fieldExists('modulo_justificaciones', 'diagnostico_encuestas')) {
                $row['modulo_justificaciones'] = 1;
            }
            $correoContacto = $this->texto($d['correo_contacto'] ?? null, 254);
            if ($correoContacto !== null && !filter_var($correoContacto, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('El correo electrónico de contacto no es válido.');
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
                'correo_contacto' => $correoContacto,
                'telefono_contacto' => $this->texto($d['telefono_contacto'] ?? null, 30),
            ];
        } catch (InvalidArgumentException $e) { return $this->json(['error'=>$e->getMessage()],422); }
        catch (Throwable $e) { log_message('error','Diagnóstico validación: {msg}',['msg'=>$e->getMessage()]); return $this->json(['error'=>'No fue posible validar el formulario. Intenta de nuevo.'],503); }
        $db->transBegin();
        try {
            if (!$db->table('diagnostico_encuestas')->insert($row)) throw new \RuntimeException('No se guardó la encuesta.');
            $id = $db->insertID();
            foreach ($indicadores as $clave => $valor) {
                if (!$db->table('diagnostico_indicadores')->insert(['encuesta_id' => $id, 'indicador' => $clave, 'valor' => $valor])) throw new \RuntimeException('No se guardó el indicador.');
            }
            foreach ($calc['resultados'] as $r) {
                if (!$db->table('diagnostico_resultados')->insert(['encuesta_id'=>$id]+$r)) throw new \RuntimeException('No se guardó el componente.');
            }
            foreach ($justificaciones as $justificacion) {
                if (!$db->table('diagnostico_justificaciones')->insert(['encuesta_id'=>$id]+$justificacion)) throw new \RuntimeException('No se guardó la justificación.');
            }
            $db->table('diagnostico_capturas')->where('token', $token)->update(['encuesta_id' => $id]);
            if (!$db->transStatus() || !$db->transCommit()) throw new \RuntimeException('Transacción fallida.');
            return $this->confirmacion(['id'=>$id]+$row);
        } catch (Throwable $e) {
            $db->transRollback();
            $prev = $db->table('diagnostico_encuestas')->select('id,estado,municipio,fecha_registro')->where('token',$token)->get()->getRowArray();
            if ($prev) return $this->confirmacion($prev);
            // No registramos el mensaje interno: podría incluir datos capturados por el aplicante.
            log_message('error', 'Diagnóstico guardado: error interno al persistir la encuesta.');
            return $this->json(['error'=>'No se guardó la encuesta. Puedes reintentar sin duplicarla.'],500);
        }
    }
    private function confirmacion(array $row)
    {
        return $this->json(['ok'=>true,'folio'=>(int)$row['id'],'estado'=>$row['estado'],'municipio'=>$row['municipio'],'fecha_registro'=>$row['fecha_registro']]);
    }
    public function salir()
    {
        session()->remove(['diagnostico_auth','diagnostico_tokens','diagnostico_draft_scope']); session()->regenerate(true);
        return redirect()->to(site_url('diagnostico'));
    }
}
