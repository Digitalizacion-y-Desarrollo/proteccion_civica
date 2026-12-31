<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CrearJustificaciones extends Migration
{
    public function up()
    {
        // Marca las encuestas registradas con el módulo de observaciones activo.
        // Los registros históricos conservan el valor por defecto (0).
        $this->forge->addColumn('diagnostico_encuestas', [
            'modulo_justificaciones' => [
                'type'     => 'TINYINT',
                'constraint' => 1,
                'unsigned' => true,
                'null'     => false,
                'default'  => 0,
            ],
        ]);

        $this->db->query("CREATE TABLE diagnostico_justificaciones (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            encuesta_id BIGINT UNSIGNED NOT NULL,
            componente VARCHAR(80) NOT NULL,
            nombre_componente VARCHAR(150) NOT NULL,
            pregunta_id VARCHAR(50) NOT NULL,
            pregunta TEXT NOT NULL,
            respuesta VARCHAR(20) NOT NULL,
            justificacion TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_justificaciones_encuesta (encuesta_id),
            INDEX idx_justificaciones_respuesta (respuesta),
            INDEX idx_justificaciones_componente (componente),
            UNIQUE KEY uq_justificaciones_encuesta_pregunta (encuesta_id, componente, pregunta_id),
            CONSTRAINT fk_justificaciones_encuesta
                FOREIGN KEY (encuesta_id) REFERENCES diagnostico_encuestas(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS diagnostico_justificaciones');
        $this->forge->dropColumn('diagnostico_encuestas', 'modulo_justificaciones');
    }
}
