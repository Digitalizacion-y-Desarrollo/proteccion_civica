<?php

namespace App\Controllers;

use App\Libraries\DiagnosticoEstadisticas;
use App\Libraries\DiagnosticoTerritorio;
use InvalidArgumentException;
use Throwable;

final class DiagnosticoAdminEstadisticas extends BaseController
{
    public function index()
    {
        $db = db_connect();
        $versiones = $db->table('diagnostico_versiones')->select('id,nombre,version,estado')
            ->whereIn('estado', ['publicado', 'archivado'])->orderBy('id', 'DESC')->get()->getResultArray();
        $seleccion = '';
        foreach ($versiones as $v) {
            if ($v['estado'] === 'publicado') { $seleccion = (string) $v['id']; break; }
        }
        if ($seleccion === '' && $versiones !== []) $seleccion = (string) $versiones[0]['id'];
        $this->response->setHeader('Cache-Control', 'no-store');
        return view('diagnostico/admin/estadisticas', [
            'versiones' => $versiones, 'seleccion' => $seleccion,
            'estados' => DiagnosticoTerritorio::estados(), 'zona' => config('App')->appTimezone,
        ]);
    }

    public function datos()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $data = (new DiagnosticoEstadisticas(db_connect()))->consultar($this->request->getGet() ?? []);
            return $this->response->setJSON(['ok' => true, 'datos' => $data]);
        } catch (InvalidArgumentException $e) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            log_message('error', 'Estadísticas de diagnóstico: {error}', ['error' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'error' => 'No fue posible consultar las estadísticas.']);
        }
    }
}
