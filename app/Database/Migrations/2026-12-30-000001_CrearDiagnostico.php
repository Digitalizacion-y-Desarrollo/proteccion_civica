<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;

class CrearDiagnostico extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE diagnostico_encuestas (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token CHAR(64) NOT NULL UNIQUE,
            version VARCHAR(100) NOT NULL,
            cve_estado CHAR(2) NOT NULL, estado VARCHAR(100) NOT NULL,
            cve_municipio CHAR(5) NOT NULL, municipio VARCHAR(150) NOT NULL,
            puntos INT UNSIGNED NOT NULL, maximo_aplicable INT UNSIGNED NOT NULL,
            fortalezas TEXT NULL, areas_mejora TEXT NULL,
            responsable_validacion VARCHAR(200) NULL, fecha_validacion DATE NULL,
            fecha_registro DATETIME NOT NULL,
            INDEX idx_territorio (version,cve_estado,cve_municipio)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE diagnostico_resultados (
            encuesta_id BIGINT UNSIGNED NOT NULL,
            componente VARCHAR(80) NOT NULL, nombre_componente VARCHAR(150) NOT NULL,
            puntos INT UNSIGNED NOT NULL, maximo_aplicable INT UNSIGNED NOT NULL,
            PRIMARY KEY(encuesta_id,componente),
            FOREIGN KEY(encuesta_id) REFERENCES diagnostico_encuestas(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE VIEW diagnostico_concentrado AS SELECT e.version,e.cve_estado,MAX(e.estado) estado,e.cve_municipio,MAX(e.municipio) municipio,
            r.componente,MAX(r.nombre_componente) nombre_componente,COUNT(*) encuestas_contestadas,
            SUM(r.maximo_aplicable > 0) encuestas_aplicables,
            SUM(r.puntos) puntos,SUM(r.maximo_aplicable) maximo_aplicable,
            ROUND(100*SUM(r.puntos)/NULLIF(SUM(r.maximo_aplicable),0),2) porcentaje
            FROM diagnostico_encuestas e JOIN diagnostico_resultados r ON r.encuesta_id=e.id
            GROUP BY e.version,e.cve_estado,e.cve_municipio,r.componente");
        $this->db->query("CREATE VIEW diagnostico_concentrado_global AS SELECT version,cve_estado,MAX(estado) estado,cve_municipio,MAX(municipio) municipio,
            COUNT(*) encuestas_contestadas,SUM(puntos) puntos,SUM(maximo_aplicable) maximo_aplicable,
            ROUND(100*SUM(puntos)/NULLIF(SUM(maximo_aplicable),0),2) porcentaje,
            CASE WHEN SUM(maximo_aplicable)=0 THEN 'Sin evaluación aplicable'
            WHEN 100*SUM(puntos)/SUM(maximo_aplicable)<=25 THEN 'Crítico'
            WHEN 100*SUM(puntos)/SUM(maximo_aplicable)<=50 THEN 'Bajo'
            WHEN 100*SUM(puntos)/SUM(maximo_aplicable)<=75 THEN 'Intermedio'
            WHEN 100*SUM(puntos)/SUM(maximo_aplicable)<=90 THEN 'Avanzado' ELSE 'Consolidado' END nivel
            FROM diagnostico_encuestas GROUP BY version,cve_estado,cve_municipio");
    }
    public function down()
    {
        $this->db->query('DROP VIEW IF EXISTS diagnostico_concentrado_global');
        $this->db->query('DROP VIEW IF EXISTS diagnostico_concentrado');
        $this->forge->dropTable('diagnostico_resultados',true);
        $this->forge->dropTable('diagnostico_encuestas',true);
    }
}
