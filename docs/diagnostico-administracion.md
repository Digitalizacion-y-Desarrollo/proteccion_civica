# Administración del diagnóstico

El cuestionario del aplicante está en `/diagnostico`. El módulo de concentración está en `/diagnostico/admin/login` y usa una sesión independiente.

## Configuración

En `.env` se requieren estas variables:

```ini
diagnostico.adminUsuario = "usuario_administrativo"
diagnostico.adminPasswordHash = "hash_generado_con_password_hash"
```

Para generar un nuevo hash con PHP:

```powershell
php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT), PHP_EOL;' -- 'CONTRASEÑA_NUEVA'
```

Reemplaza el valor de `diagnostico.adminPasswordHash` con el resultado y mantén las credenciales administrativas distintas de `diagnostico.usuario` y `diagnostico.passwordHash`.

Ejecuta las migraciones pendientes con `php spark migrate`. La migración `AgregarValidacionAdministrativa` conserva las encuestas existentes y añade estado de validación, observaciones administrativas y el total de preguntas por componente para nuevos registros.

Los criterios provisionales de nivel y sugerencias están en `app/Config/DiagnosticoCriterios.php`. Al cambiarlos, revisa también la expresión heredada de nivel de la vista SQL `diagnostico_concentrado_global`; el módulo calcula los niveles con la librería PHP.

Las respuestas individuales no se almacenan; únicamente se conservan las observaciones opcionales con texto y las justificaciones obligatorias de `No aplica` en `diagnostico_justificaciones`, asociadas a la encuesta, para consulta administrativa de solo lectura. La validación administrativa se realiza sobre el concentrado y sus comentarios son independientes de las justificaciones originales. El menú administrativo incluye la opción **Justificaciones y observaciones**, también accesible desde el detalle de cada encuesta.
