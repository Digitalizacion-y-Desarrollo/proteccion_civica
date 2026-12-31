<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CrearVersionesCuestionario extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE diagnostico_versiones (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(150) NOT NULL,
            version VARCHAR(100) NULL,
            descripcion TEXT NULL,
            tipo VARCHAR(20) NOT NULL DEFAULT 'provisional',
            estado VARCHAR(20) NOT NULL DEFAULT 'borrador',
            configuracion JSON NOT NULL,
            hash_configuracion CHAR(64) NOT NULL,
            version_origen_id BIGINT UNSIGNED NULL,
            fecha_publicacion DATETIME NULL,
            fecha_archivado DATETIME NULL,
            publicada_unica TINYINT GENERATED ALWAYS AS (CASE WHEN estado = 'publicado' THEN 1 ELSE NULL END) STORED,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_versiones_version (version),
            UNIQUE KEY uq_versiones_publicada (publicada_unica),
            INDEX idx_versiones_estado (estado),
            INDEX idx_versiones_tipo (tipo),
            INDEX idx_versiones_origen (version_origen_id),
            CONSTRAINT fk_versiones_origen FOREIGN KEY (version_origen_id)
                REFERENCES diagnostico_versiones(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->forge->addColumn('diagnostico_encuestas', [
            'version_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
        ]);

        $this->db->query('ALTER TABLE diagnostico_encuestas ADD INDEX idx_encuestas_version_id (version_id)');
        $this->db->query(
            'ALTER TABLE diagnostico_encuestas ADD CONSTRAINT fk_encuestas_version
             FOREIGN KEY (version_id) REFERENCES diagnostico_versiones(id) ON DELETE RESTRICT'
        );

        // Referencia de captura emitida al abrir el formulario. No almacena respuestas.
        $this->db->query("CREATE TABLE diagnostico_capturas (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token CHAR(64) NOT NULL,
            version_id BIGINT UNSIGNED NOT NULL,
            version VARCHAR(100) NOT NULL,
            hash_configuracion CHAR(64) NOT NULL,
            emitida_en DATETIME NOT NULL,
            expira_en DATETIME NOT NULL,
            encuesta_id BIGINT UNSIGNED NULL,
            UNIQUE KEY uq_capturas_token (token),
            INDEX idx_capturas_version (version_id),
            INDEX idx_capturas_expira (expira_en),
            INDEX idx_capturas_encuesta (encuesta_id),
            CONSTRAINT fk_capturas_version FOREIGN KEY (version_id)
                REFERENCES diagnostico_versiones(id) ON DELETE RESTRICT,
            CONSTRAINT fk_capturas_encuesta FOREIGN KEY (encuesta_id)
                REFERENCES diagnostico_encuestas(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        $this->forge->dropTable('diagnostico_capturas', true);
        $this->db->query('ALTER TABLE diagnostico_encuestas DROP FOREIGN KEY fk_encuestas_version');
        $this->db->query('ALTER TABLE diagnostico_encuestas DROP INDEX idx_encuestas_version_id');
        $this->forge->dropColumn('diagnostico_encuestas', 'version_id');
        $this->forge->dropTable('diagnostico_versiones', true);
    }
}
