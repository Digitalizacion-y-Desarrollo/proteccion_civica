<?php

use App\Libraries\DiagnosticoTerritorio;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

require_once __DIR__ . '/../_support/DiagnosticoTestSeed.php';

final class DiagnosticoTerritorioTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testCargaCatalogosDeTodasLasEntidades(): void
    {
        $territorio = new DiagnosticoTerritorio();

        $this->assertCount(32, DiagnosticoTerritorio::estados());
        $total = 0;
        foreach (array_keys(DiagnosticoTerritorio::estados()) as $estado) {
            $municipios = $territorio->municipios($estado);
            $total += count($municipios);
            $this->assertNotEmpty($municipios, "Sin municipios para $estado");
            $this->assertCount(count($municipios), $territorio->titulares($estado));

            foreach ($municipios as $clave => $nombre) {
                $this->assertMatchesRegularExpression('/^' . $estado . '[0-9]{3}$/', (string) $clave);
                $this->assertNotSame('', trim($nombre));
            }
        }

        $this->assertSame(2478, $total);
        $this->assertSame('Coyoacán', $territorio->municipios('09')['09003']);
        $this->assertCount(570, $territorio->municipios('20'));
    }

    public function testRutaDevuelveMunicipiosAlFormularioAutorizado(): void
    {
        $response = $this->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/municipios/09');

        $response->assertStatus(200);
        $data = json_decode($response->getJSON(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Coyoacán', $data['municipios']['09003']);
        $this->assertNotSame('', $data['titulares']['09003']);
    }

    public function testCatalogoRechazaEntidadDesconocidaYConservaClaves(): void
    {
        $territorio = new DiagnosticoTerritorio();
        $this->assertArrayHasKey('01001', $territorio->municipios('01'));
        $this->assertArrayNotHasKey('01001', $territorio->municipios('02'));
        $this->assertEqualsCanonicalizing(array_keys($territorio->municipios('01')), array_keys($territorio->titulares('01')));
        $this->withSession(['diagnostico_auth'=>true])->get('diagnostico/municipios/99')->assertStatus(422);
        $this->expectException(RuntimeException::class);
        $territorio->municipios('99');
    }

    public function testFormularioIncluyeScopeDeBorradorYRutaProtegeElToken(): void
    {
        $db = db_connect();
        DiagnosticoTestSeed::crearEsquemaFormulario($db);
        DiagnosticoTestSeed::versionPublicada($db);

        $response = $this->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/formulario');

        $response->assertStatus(200);
        $this->assertMatchesRegularExpression('/data-draft-scope="[a-f0-9]{32}"/', $response->getBody());
        $this->assertStringContainsString('id="save-status"', $response->getBody());

        $invalid = $this->withSession(['diagnostico_auth' => true])
            ->get('diagnostico/envio/token-invalido');
        $invalid->assertStatus(422);
    }
}
