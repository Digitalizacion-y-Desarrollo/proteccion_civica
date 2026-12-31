# Pruebas del diagnóstico

## Ejecución

En PowerShell, desde la raíz del proyecto:

```powershell
C:\wamp64\bin\php\php8.2.29\php.exe vendor\bin\phpunit --no-coverage
$env:PHP_BIN = 'C:\wamp64\bin\php\php8.2.29\php.exe'
npm run test:browser
```

La primera orden ejecuta la suite completa: las pruebas SQLite existentes y las pruebas de integración MySQL. Para ejecutar sólo las pruebas MySQL:

```powershell
C:\wamp64\bin\php\php8.2.29\php.exe vendor\bin\phpunit --no-coverage --filter Mysql
```

La segunda orden levanta un servidor local temporal y ejecuta Chrome mediante Playwright Core.

## Aislamiento

PHPUnit conserva la conexión `tests` de CodeIgniter en SQLite `:memory:` para las pruebas existentes. Las pruebas que crean o eliminan tablas comprueban explícitamente el entorno y la conexión antes de hacerlo.

Las pruebas de integración MySQL usan la conexión independiente `testsMysql`, fijada a la base `diagnostico_justicia_civica_testing`, con `DBPrefix` vacío y `utf8mb4`. La guarda `MysqlTestDatabase` rechaza cualquier ejecución fuera de `ENVIRONMENT=testing`, con driver distinto de MySQLi o con una base distinta de la de pruebas (incluida la base de desarrollo `formulario_proteccion`). Las credenciales locales se leen de `.env` mediante las variables `database.testsMysql.hostname`, `database.testsMysql.username`, `database.testsMysql.password` y `database.testsMysql.port`; no se versionan. Si la base no existe, la guarda la crea con `utf8mb4` siempre que el usuario tenga permiso.

Cada prueba MySQL elimina y vuelve a ejecutar las migraciones de la aplicación únicamente sobre `diagnostico_justicia_civica_testing`; nunca usa la base por defecto de desarrollo o producción. Para crear la base manualmente en WampServer:

```powershell
C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS diagnostico_justicia_civica_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

La suite de navegador crea una base SQLite nueva en un directorio temporal del sistema, inicia el servidor en `127.0.0.1` con credenciales ficticias y elimina esa base al terminar. No usa la conexión MySQL de `.env` ni escribe datos en la base de producción.

## Alcance

La suite comprueba autenticación, sesiones separadas, rutas, CSRF, catálogo, respuestas, justificaciones y observaciones, cálculo ponderado, niveles, sugerencias, rollback, idempotencia, concentración territorial, consulta administrativa filtrada y paginada, validación administrativa y ausencia de resultados o justificaciones para aplicantes. En Chrome comprueba AJAX, autocompletado, borrador y restauración de observaciones, etiqueta y validación de `No aplica`, envío únicamente de observaciones no vacías, confirmación, módulo administrativo de justificaciones y ausencia de desbordamiento horizontal a 390 y 768 px.

Las pruebas MySQL ejecutan las cinco migraciones reales en `diagnostico_justicia_civica_testing` (incluida `diagnostico_justificaciones` y la bandera `modulo_justificaciones`), verifican tablas, columnas, tipos, índices, claves foráneas, restricciones únicas, vistas y modo `ONLY_FULL_GROUP_BY`, y cubren registro completo, datos generales, resultados por componente, puntos y máximos, exclusión de `No aplica`, porcentajes nulos, duplicados, rollback, almacenamiento y consulta de justificaciones, integridad referencial, concentración territorial, validación administrativa, vistas y UTF-8.

## Módulo de justificaciones y observaciones

Las observaciones opcionales y las justificaciones obligatorias de `No aplica` se guardan en la tabla `diagnostico_justificaciones`, asociada a la encuesta y dentro de la misma transacción que el concentrado. Las encuestas anteriores a la migración conservan `modulo_justificaciones = 0` y se muestran como históricas sin información documental. La consulta administrativa está en `/diagnostico/admin/justificaciones` y su fuente AJAX paginada en `/diagnostico/admin/justificaciones/datos`; ambas están protegidas por la sesión administrativa independiente.

Para actualizar una instalación existente sin tocar encuestas previas, ejecutar la migración pendiente con `php spark migrate` usando la configuración de base de datos correspondiente al entorno. No es necesario volver a capturar diagnósticos ni modificar migraciones históricas.
