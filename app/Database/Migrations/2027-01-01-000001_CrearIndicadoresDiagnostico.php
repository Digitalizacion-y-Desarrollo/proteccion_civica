<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CrearIndicadoresDiagnostico extends Migration
{
    public function up()
    {
        $this->db->query('CREATE TABLE diagnostico_indicadores (
            encuesta_id BIGINT UNSIGNED NOT NULL,
            indicador VARCHAR(50) NOT NULL,
            valor DECIMAL(18,2) NOT NULL,
            PRIMARY KEY (encuesta_id, indicador),
            INDEX idx_indicador (indicador),
            FOREIGN KEY (encuesta_id) REFERENCES diagnostico_encuestas(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function down()
    {
        $this->forge->dropTable('diagnostico_indicadores', true);
    }
}
