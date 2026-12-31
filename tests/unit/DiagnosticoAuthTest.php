<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class DiagnosticoAuthTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private array $previous = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['diagnostico.usuario','diagnostico.passwordHash','diagnostico.adminUsuario','diagnostico.adminPasswordHash'] as $key) {
            $this->previous[$key] = $_ENV[$key] ?? null;
        }
        $_ENV['diagnostico.usuario'] = 'aplicante_prueba';
        $_ENV['diagnostico.passwordHash'] = password_hash('ClaveAplicanteDePrueba', PASSWORD_DEFAULT);
        $_ENV['diagnostico.adminUsuario'] = 'admin_prueba';
        $_ENV['diagnostico.adminPasswordHash'] = password_hash('ClaveAdminDePrueba', PASSWORD_DEFAULT);
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $key => $value) {
            if ($value === null) unset($_ENV[$key]);
            else $_ENV[$key] = $value;
        }
        parent::tearDown();
    }

    public function testCredencialesSeparadasYAccesoAplicante(): void
    {
        $wrong = $this->withSession([])->post('diagnostico/login', [
            'usuario'=>'admin_prueba','password'=>'ClaveAdminDePrueba',csrf_token()=>csrf_hash(),
        ]);
        $wrong->assertRedirectTo(site_url('diagnostico'));

        $valid = $this->withSession([])->post('diagnostico/login', [
            'usuario'=>'aplicante_prueba','password'=>'ClaveAplicanteDePrueba',csrf_token()=>csrf_hash(),
        ]);
        $valid->assertRedirectTo(site_url('diagnostico/formulario'));
        $this->assertTrue(session()->get('diagnostico_auth'));
        $this->assertNotSame(true, session()->get('diagnostico_admin_auth'));
    }

    public function testCredencialesSeparadasYAccesoAdministrador(): void
    {
        $wrong = $this->withSession([])->post('diagnostico/admin/login', [
            'usuario'=>'aplicante_prueba','password'=>'ClaveAplicanteDePrueba',csrf_token()=>csrf_hash(),
        ]);
        $wrong->assertRedirectTo(site_url('diagnostico/admin/login'));

        $valid = $this->withSession([])->post('diagnostico/admin/login', [
            'usuario'=>'admin_prueba','password'=>'ClaveAdminDePrueba',csrf_token()=>csrf_hash(),
        ]);
        $valid->assertRedirectTo(site_url('diagnostico/admin'));
        $this->assertTrue(session()->get('diagnostico_admin_auth'));
        $this->assertNotSame(true, session()->get('diagnostico_auth'));
    }

    public function testRutasRequierenSesionCorrespondiente(): void
    {
        $this->withSession([])->get('diagnostico/formulario')->assertRedirectTo(site_url('diagnostico'));
        $this->withSession([])->get('diagnostico/municipios/01')->assertStatus(401);
        $this->withHeaders(['Accept'=>'application/json'])->withSession(['diagnostico_auth'=>true])
            ->get('diagnostico/admin/datos')->assertStatus(401);
        $this->withHeaders(['Accept'=>'application/json'])->withSession(['diagnostico_admin_auth'=>true])
            ->get('diagnostico/municipios/01')->assertStatus(401);
    }

    public function testCsrfBloqueaInicioDeSesionYValidacionSinToken(): void
    {
        try {
            $this->withHeaders(['X-Requested-With'=>'XMLHttpRequest'])
                ->withSession([])->post('diagnostico/admin/login', [
                    'usuario'=>'admin_prueba','password'=>'ClaveAdminDePrueba',
                ]);
            $this->fail('Se permitió iniciar sesión sin CSRF.');
        } catch (\CodeIgniter\Security\Exceptions\SecurityException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
        try {
            $this->withHeaders(['X-Requested-With'=>'XMLHttpRequest'])
                ->withSession(['diagnostico_auth'=>true])
                ->post('diagnostico/guardar', ['token'=>str_repeat('a',64)]);
            $this->fail('Se permitió guardar sin CSRF.');
        } catch (\CodeIgniter\Security\Exceptions\SecurityException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
        $this->assertNotSame(true, session()->get('diagnostico_admin_auth'));

        try {
            $this->withHeaders(['X-Requested-With'=>'XMLHttpRequest'])
                ->withSession(['diagnostico_admin_auth'=>true])
                ->post('diagnostico/admin/validar/1', ['accion'=>'validar','responsable_validacion'=>'Prueba']);
            $this->fail('Se permitió validar sin CSRF.');
        } catch (\CodeIgniter\Security\Exceptions\SecurityException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }
}
