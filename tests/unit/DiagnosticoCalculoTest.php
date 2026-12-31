<?php

use App\Libraries\DiagnosticoCalculo;
use CodeIgniter\Test\CIUnitTestCase;

final class DiagnosticoCalculoTest extends CIUnitTestCase
{
    private array $bloques = [
        ['clave'=>'uno','titulo'=>'Uno','preguntas'=>[['id'=>'p1'],['id'=>'p2']]],
        ['clave'=>'dos','titulo'=>'Dos','preguntas'=>[['id'=>'p3']]],
    ];

    public function testCalculaResultadosYExcluyeNoAplica(): void
    {
        $r = DiagnosticoCalculo::calcular($this->bloques, ['p1'=>'si','p2'=>'parcial','p3'=>'na'], ['p3'=>'No corresponde']);
        $this->assertSame(3, $r['puntos']);
        $this->assertSame(4, $r['maximo_aplicable']);
        $this->assertSame(75.0, $r['porcentaje']);
        $this->assertSame('Intermedio', $r['nivel']);
        $this->assertSame(2, $r['resultados'][0]['preguntas_total']);
        $this->assertSame(0, $r['resultados'][1]['maximo_aplicable']);
        $this->assertNull(DiagnosticoCalculo::porcentaje(0, 0));
        $this->assertSame('Sin evaluación aplicable', DiagnosticoCalculo::nivel(0, 0));
    }

    public function testRechazaPreguntasYJustificacionesManipuladas(): void
    {
        foreach ([
            [['p1'=>'si','p2'=>'no','p3'=>'na'], []],
            [['p1'=>'si','p2'=>'no','p3'=>'quizas'], []],
            [['p1'=>'si','p2'=>'no','p3'=>'si','p4'=>'si'], []],
            [['p1'=>'si','p2'=>'no','p3'=>'si'], ['p4'=>'texto']],
        ] as [$respuestas, $justificaciones]) {
            try {
                DiagnosticoCalculo::calcular($this->bloques, $respuestas, $justificaciones);
                $this->fail('Se aceptó una captura inválida.');
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testClasificaConPorcentajeSinRedondear(): void
    {
        $this->assertSame('Crítico', DiagnosticoCalculo::nivel(1, 4));
        $this->assertSame('Bajo', DiagnosticoCalculo::nivel(2, 6));
        $this->assertSame('Bajo', DiagnosticoCalculo::nivel(1, 2));
        $this->assertSame('Intermedio', DiagnosticoCalculo::nivel(3, 4));
        $this->assertSame('Avanzado', DiagnosticoCalculo::nivel(8, 10));
        $this->assertSame('Consolidado', DiagnosticoCalculo::nivel(10, 10));
        $this->assertSame('Bajo', DiagnosticoCalculo::nivel(1, 3));
    }

    public function testSugerenciasSonDeterministasYSinDuplicados(): void
    {
        $rows = [
            ['componente'=>'z','nombre_componente'=>'Z','puntos'=>8,'maximo_aplicable'=>10],
            ['componente'=>'a','nombre_componente'=>'A','puntos'=>8,'maximo_aplicable'=>10],
            ['componente'=>'b','nombre_componente'=>'B','puntos'=>3,'maximo_aplicable'=>10],
            ['componente'=>'c','nombre_componente'=>'C','puntos'=>0,'maximo_aplicable'=>0],
            ['componente'=>'d','nombre_componente'=>'D','puntos'=>7,'maximo_aplicable'=>10],
        ];
        $s = DiagnosticoCalculo::sugerencias($rows);
        $this->assertSame(['A','Z'], $s['fortalezas']);
        $this->assertSame(['B','D'], $s['areas_mejora']);
    }

    public function testGlobalUsaSumaPonderadaYCuestionarioVariable(): void
    {
        $bloques = [
            ['clave'=>'a','titulo'=>'A','preguntas'=>[['id'=>'a1']]],
            ['clave'=>'b','titulo'=>'B','preguntas'=>[['id'=>'b1'],['id'=>'b2'],['id'=>'b3']]],
        ];
        $r = DiagnosticoCalculo::calcular($bloques, ['a1'=>'si','b1'=>'no','b2'=>'no','b3'=>'no'], []);
        $this->assertSame(2, $r['puntos']);
        $this->assertSame(8, $r['maximo_aplicable']);
        $this->assertSame(25.0, $r['porcentaje']);
        $this->assertSame(2, $r['resultados'][0]['maximo_aplicable']);
        $this->assertSame(6, $r['resultados'][1]['maximo_aplicable']);

        $solo = DiagnosticoCalculo::calcular([['clave'=>'solo','titulo'=>'Solo','preguntas'=>[['id'=>'x']]]], ['x'=>'parcial'], []);
        $this->assertCount(1, $solo['resultados']);
        $this->assertSame(1, $solo['resultados'][0]['preguntas_total']);
    }

    public function testNoAplicaEnTodosLosBloquesDevuelvePorcentajeNulo(): void
    {
        $r = DiagnosticoCalculo::calcular($this->bloques,
            ['p1'=>'na','p2'=>'na','p3'=>'na'], ['p1'=>'motivo','p2'=>'motivo','p3'=>'motivo']);
        $this->assertSame(0, $r['maximo_aplicable']);
        $this->assertNull($r['porcentaje']);
        $this->assertSame('Sin evaluación aplicable', $r['nivel']);
        $this->assertSame(['fortalezas'=>[], 'areas_mejora'=>[]], DiagnosticoCalculo::sugerencias($r['resultados']));
    }

    public function testNoAceptaJustificacionVaciaOManipulada(): void
    {
        $answers = ['p1'=>'na','p2'=>'si','p3'=>'no'];
        foreach ([['p1'=>'  '], ['p1'=>['texto']], ['p1'=>str_repeat('x', 2001)], ['p1'=>'motivo','otra'=>'extra']] as $notes) {
            try {
                DiagnosticoCalculo::calcular($this->bloques, $answers, $notes);
                $this->fail('Se aceptó una justificación inválida.');
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testNivelUsaValorSinRedondearEnCadaLimite(): void
    {
        $cases = [
            [0, 2, 'Crítico'], [1, 4, 'Crítico'], [100001, 400000, 'Bajo'],
            [1, 2, 'Bajo'], [100001, 200000, 'Intermedio'],
            [3, 4, 'Intermedio'], [300001, 400000, 'Avanzado'],
            [9, 10, 'Avanzado'], [900001, 1000000, 'Consolidado'],
        ];
        foreach ($cases as [$puntos, $maximo, $nivel]) {
            $this->assertSame($nivel, DiagnosticoCalculo::nivel($puntos, $maximo));
        }
    }

    public function testSugerenciasAplicanUmbralYLimiteDeTres(): void
    {
        $rows = [];
        foreach ([100,90,80,76,75,40,20,0] as $i => $puntos) {
            $rows[] = ['componente'=>'c'.$i,'nombre_componente'=>'C'.$i,'puntos'=>$puntos,'maximo_aplicable'=>100];
        }
        $rows[] = ['componente'=>'sin','nombre_componente'=>'Sin','puntos'=>0,'maximo_aplicable'=>0];
        $s = DiagnosticoCalculo::sugerencias($rows);
        $this->assertSame(['C0','C1','C2'], $s['fortalezas']);
        $this->assertSame(['C7','C6','C5'], $s['areas_mejora']);
    }
}
