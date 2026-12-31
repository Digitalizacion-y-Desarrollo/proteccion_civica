<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class FortalecerEstadoValidacion extends Migration
{
    public function up()
    {
        // Alinea la restricción con el estado por defecto usado por la aplicación
        // sin tocar las migraciones históricas ya ejecutadas en otros ambientes.
        $this->db->query(
            "UPDATE diagnostico_encuestas
             SET estado_validacion = 'pendiente'
             WHERE estado_validacion IS NULL OR estado_validacion = ''"
        );

        $this->forge->modifyColumn('diagnostico_encuestas', [
            'estado_validacion' => [
                'type'       => 'VARCHAR',
                'constraint' => 24,
                'null'       => false,
                'default'    => 'pendiente',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->modifyColumn('diagnostico_encuestas', [
            'estado_validacion' => [
                'type'       => 'VARCHAR',
                'constraint' => 24,
                'null'       => true,
                'default'    => 'pendiente',
            ],
        ]);
    }
}
