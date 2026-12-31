<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AgregarValidacionAdministrativa extends Migration
{
    public function up()
    {
        $this->forge->addColumn('diagnostico_encuestas', [
            'estado_validacion' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'pendiente'],
            'observaciones_administrativas' => ['type' => 'TEXT', 'null' => true],
        ]);
        // Los registros anteriores no incluyen el total de preguntas por componente.
        $this->forge->addColumn('diagnostico_resultados', [
            'preguntas_total' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('diagnostico_resultados', 'preguntas_total');
        $this->forge->dropColumn('diagnostico_encuestas', ['estado_validacion', 'observaciones_administrativas']);
    }
}
