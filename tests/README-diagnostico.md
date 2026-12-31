# Pruebas del diagnóstico

## Ejecución

En PowerShell, desde la raíz del proyecto:

```powershell
C:\wamp64\bin\php\php8.2.29\php.exe vendor\bin\phpunit --no-coverage
$env:PHP_BIN = 'C:\wamp64\bin\php\php8.2.29\php.exe'
npm run test:browser
```

La primera orden ejecuta pruebas unitarias, de integración y funcionales de CodeIgniter. La segunda levanta un servidor local temporal y ejecuta Chrome mediante Playwright Core.

## Aislamiento

PHPUnit usa la conexión `tests` de CodeIgniter: SQLite `:memory:`. Las pruebas que crean o eliminan tablas comprueban explícitamente el entorno y la conexión antes de hacerlo.

La suite de navegador crea una base SQLite nueva en un directorio temporal del sistema, inicia el servidor en `127.0.0.1` con credenciales ficticias y elimina esa base al terminar. No usa la conexión MySQL de `.env` ni escribe datos en la base de producción.

## Alcance

La suite comprueba autenticación, sesiones separadas, rutas, CSRF, catálogo, respuestas, justificaciones, cálculo ponderado, niveles, sugerencias, rollback, idempotencia, concentración territorial, validación administrativa y ausencia de resultados para aplicantes. En Chrome comprueba AJAX, autocompletado, borrador, navegación, envío, confirmación y ausencia de desbordamiento horizontal a 390 y 768 px.

Las migraciones MySQL no se ejecutan en PHPUnit: la base independiente de la suite es SQLite. Valida las migraciones por separado en una base MySQL de pruebas antes de desplegarlas en otro servidor.
