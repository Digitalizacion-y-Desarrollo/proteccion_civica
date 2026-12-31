<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AgregarContactoDiagnostico extends Migration
{
    public function up()
    {
        $this->forge->addColumn('diagnostico_encuestas', [
            'correo_contacto' => ['type' => 'VARCHAR', 'constraint' => 254, 'null' => true],
            'telefono_contacto' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('diagnostico_encuestas', ['correo_contacto', 'telefono_contacto']);
    }
}
