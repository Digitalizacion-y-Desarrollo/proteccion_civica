<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AgregarDatosGenerales extends Migration
{
    public function up()
    {
        $fields = [
            'poblacion_total' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'presidente_municipal' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'dependencia_responsable' => ['type' => 'VARCHAR', 'constraint' => 250, 'null' => true],
            'titular_area' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'numero_juzgados' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'numero_jueces' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'horario_funcionamiento' => ['type' => 'VARCHAR', 'constraint' => 250, 'null' => true],
            'infracciones_mensuales' => ['type' => 'DECIMAL', 'constraint' => '11,2', 'unsigned' => true, 'null' => true],
            'conflictos_mensuales' => ['type' => 'DECIMAL', 'constraint' => '11,2', 'unsigned' => true, 'null' => true],
            'fecha_aplicacion' => ['type' => 'DATE', 'null' => true],
            'nombre_cargo' => ['type' => 'VARCHAR', 'constraint' => 300, 'null' => true],
        ];

        $this->forge->addColumn('diagnostico_encuestas', $fields);
    }

    public function down()
    {
        $this->forge->dropColumn('diagnostico_encuestas', [
            'poblacion_total',
            'presidente_municipal',
            'dependencia_responsable',
            'titular_area',
            'numero_juzgados',
            'numero_jueces',
            'horario_funcionamiento',
            'infracciones_mensuales',
            'conflictos_mensuales',
            'fecha_aplicacion',
            'nombre_cargo',
        ]);
    }
}
