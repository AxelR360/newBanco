# Sistema de Gestión Bancaria Digital

Proyecto académico del Grupo 4 de la UTLVTE con datos de demostración.

## Arrancar en Docker Desktop

Desde la carpeta `banco-docker`, copia `.env.example` a `.env`, cambia todas las claves y ejecuta:

```powershell
docker compose up -d --build --wait
docker compose ps
```

El [Dockerfile del backend](backend/Dockerfile) construye PHP 8.3 con Apache, PDO MySQL y las dependencias de Composer. [Docker Compose](docker-compose.yml) levanta MySQL 8.4 como servicio separado, compila React y configura Nginx y Keycloak. Los servicios publicados escuchan en la interfaz local.

| Servicio | Acceso |
| --- | --- |
| React y API | http://localhost |
| Compatibilidad de rutas PHP antiguas | Redirigen a http://localhost |
| Consola de Keycloak | http://localhost:8088/admin/ |
| phpMyAdmin | http://localhost:8081 |
| Buzón SMTP local de recuperación | http://localhost:8025 |
| MySQL | `127.0.0.1:3307`, base `banco_digital` |

El usuario de MySQL se configura con `DB_USER` y `DB_PASS`. La consola de Keycloak usa `KEYCLOAK_ADMIN` y `KEYCLOAK_ADMIN_PASSWORD`. El realm `banco-digital` se importa al arrancar Keycloak.

El frontend guarda la sesión en una cookie HttpOnly; las rutas PHP antiguas redirigen a la aplicación React para mantener una sola ruta de autenticación y operaciones. En producción establece `BANCO_COOKIE_SECURE=1` y `BANCO_CORS_ORIGINS` con el origen exacto del frontend. Si navegador y API se alojan en sitios distintos, algunos navegadores bloquean cookies de terceros; se recomienda publicarlos bajo el mismo origen mediante un proxy HTTPS.


El backend genera una clave JWT al arrancar. Define una clave propia de al menos 32 caracteres en `BANCO_JWT_SECRET` en `.env`.
El registro exige contraseñas de al menos 12 caracteres y limita a cinco los intentos de inicio de sesión por combinación de IP y usuario cada 15 minutos.



### Recuperar usuario o contraseña

En local, el formulario envía los mensajes al buzón de pruebas Mailpit en `http://localhost:8025`; no se entregan a correos reales. El enlace para restablecer contraseña es de un solo uso y caduca a los 30 minutos. En producción configura `BANCO_PUBLIC_URL` y las variables `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS` y `MAIL_FROM_NAME` con el SMTP de tu proveedor. No uses Mailpit en producción.

Para Google SMTP, configura en `banco-docker\.env` `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_ENCRYPTION=tls`, y usa la misma cuenta como `MAIL_USERNAME` y `MAIL_FROM_ADDRESS`. `MAIL_PASSWORD` debe ser una contraseña de aplicación de Google, no la contraseña normal de inicio de sesión; la cuenta debe tener habilitada la verificación en dos pasos y Google Workspace debe permitir contraseñas de aplicación. Guarda el secreto solo en `.env` (está excluido de Git) y no lo compartas por chat. Después de guardarlo, desde la carpeta `banco-docker` ejecuta `docker compose up -d --force-recreate backend`. Si la institución bloquea contraseñas de aplicación, solicita a TI el SMTP Relay autorizado. El envío a una bandeja real no puede comprobarse hasta configurar credenciales válidas.

Las cuentas de cliente usan el correo de su perfil. Para asociar un correo a una cuenta administrativa existente, ejecuta `docker compose exec backend php /var/www/html/set_recovery_email.php` desde `banco-docker` y sigue las indicaciones; utiliza un correo verificado y único. Las cuentas Keycloak/SSO pueden recuperar el usuario por correo, pero deben cambiar/restablecer la contraseña directamente en Keycloak. Las cuentas locales pueden cambiarla desde **Cuenta → Cambiar contraseña** o usar el enlace de recuperación del login. El cambio desde la sesión solicita la contraseña actual y cierra la sesión al terminar.

### Crear el primer SUPERADMIN

El primer SUPERADMIN se crea una sola vez desde la consola del servidor, nunca mediante un endpoint público. Ejecuta las migraciones desde `backend` y, en la misma sesión de PowerShell donde están configuradas las variables `DB_*`, crea las credenciales locales así:

```powershell
php migrate.php
$env:BANCO_SUPERADMIN_USERNAME = Read-Host 'Usuario para el SUPERADMIN'
$secret = Read-Host 'Contraseña (12 a 72 caracteres)' -AsSecureString
$env:BANCO_SUPERADMIN_PASSWORD = (New-Object System.Net.NetworkCredential('', $secret)).Password
php bootstrap_superadmin.php
Remove-Item Env:BANCO_SUPERADMIN_USERNAME, Env:BANCO_SUPERADMIN_PASSWORD
```

El comando rechaza contraseñas inválidas, usuarios ya existentes y cualquier intento de crear un segundo perfil SUPERADMIN. No se guarda la contraseña en el código ni en el repositorio. Después, inicia sesión con ese usuario y contraseña. La operación es local: no requiere que Keycloak esté funcionando.

Para reemplazar la contraseña de un SUPERADMIN activo, configura `BANCO_SUPERADMIN_USERNAME` y `BANCO_SUPERADMIN_PASSWORD` como arriba y ejecuta `php reset_superadmin_password.php`. El comando es solo para consola y no muestra ni almacena el texto de la contraseña.

### Volúmenes MySQL creados con una versión anterior

El backend aplica al arrancar las migraciones de credenciales, roles, auditoría, idempotencia y protección contra intentos de login, y actualiza el procedimiento de transferencias. **Actualmente esto requiere permisos de esquema en la cuenta de conexión.** Para producción, separar la ejecución de migraciones del arranque de la API y usar una cuenta de despliegue; no otorgues esos permisos a la cuenta de la API sin revisar el riesgo. No apliques manualmente solo algunos `ALTER`: el procedimiento de transferencias también debe aceptar la clave idempotente.

La base nueva aplica este cambio al inicializarse. Las cuentas creadas mediante formularios antiguos carecen de una contraseña recuperable. Para habilitar su acceso local, un administrador de la base debe asignarles un hash generado con `password_hash` de PHP. Los usuarios de demostración conservan sus credenciales. El registro en el banco crea credenciales locales.

## Render y Aiven

El [Blueprint](../render.yaml) usa dos servicios web gratuitos. `banco-dokr` construye React y sirve tanto el frontend como PHP con Apache bajo el mismo dominio. `banco-keycloak` sirve SSO por HTTPS. Ambos usan la instancia MySQL existente en Aiven.

1. Verifica que existan los esquemas `banco_digital` y `keycloak`. Si `banco_digital` está vacío, importa `init/01_banco_digital.sql` con ese esquema activo antes de iniciar la aplicación. El archivo contiene el esquema sin registros. El backend ejecuta sus migraciones al arrancar.
2. Conecta GitHub en Render, selecciona el repositorio y valida el Blueprint antes de aplicarlo.
3. En `banco-dokr`, guarda `DB_HOST`, `DB_PORT`, `DB_USER` y `DB_PASS` con los valores de Aiven. Pega el certificado CA de Aiven en `AIVEN_CA_PEM`. El contenedor lo guarda como archivo temporal antes de ejecutar las migraciones.
4. En `banco-keycloak`, configura `KC_DB_URL` como `jdbc:mysql://HOST:PUERTO/keycloak?sslMode=REQUIRED`, junto con `KC_DB_USERNAME`, `KC_DB_PASSWORD` y las credenciales de arranque del administrador.
5. Si cambian los dominios asignados, actualiza las URLs de ambos servicios en el Blueprint y los orígenes y redirecciones del cliente en `keycloak/banco-public-realm.json`.

La recuperación por Gmail SMTP queda deshabilitada porque Render Free bloquea el puerto 587. Usa únicamente datos de demostración ficticios.

## API REST

Base local `http://localhost/api/v1`. El inicio de sesión establece una cookie HttpOnly; conserva las cookies entre solicitudes. Las respuestas exitosas incluyen los resultados en `data`.

### Consultar cuentas y saldos por cédula

```powershell
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

(Invoke-RestMethod -WebSession $session -Uri 'http://localhost/api/v1/clientes/cedula/0801000001/cuentas').data
```

La ruta acepta una cédula de diez dígitos y devuelve una fila por cuenta con `id_cuenta`, `numero_cuenta`, `tipo`, `moneda`, `saldo` y `estado`. Pueden usarla ADMIN, ASESOR y SUPERADMIN. Una cédula válida sin cliente devuelve 404. Un cliente existente sin cuentas devuelve una lista vacía. Para consultar tu propio saldo como CLIENTE usa `GET /cuentas/mias`, o `GET /cuentas/{id}` para una cuenta específica. En Render usa `https://banco-bakend.onrender.com/api/v1/clientes/cedula/{cedula}/cuentas` y conserva la cookie de sesión.

### Endpoints

Todas las rutas de esta tabla se agregan a la base `/api/v1`.

Los endpoints de transferencia, depósito y retiro requieren una cabecera `Idempotency-Key` única por operación (8–64 caracteres). Reutilizar la misma clave y los mismos datos devuelve el movimiento original; reutilizarla con datos distintos devuelve HTTP 409. CLIENTE puede transferir y retirar solo desde sus propias cuentas. SUPERADMIN puede retirar de cualquier cuenta activa, con motivo obligatorio y auditoría. Los depósitos siguen permitidos a ADMIN y ASESOR.

| Método | Ruta | Operación |
| --- | --- | --- |
| POST | `/auth/login` | Iniciar sesión local con `username` y `password` |
| POST | `/auth/registro` | Registrar un usuario local con `nombres`, `apellidos`, `identificacion`, `correo`, `username`, `password` y `telefono` opcional |
| POST | `/auth/sso` | Cambiar un token Keycloak válido por una cookie de sesión HttpOnly |
| POST | `/auth/logout` | Cerrar la sesión y borrar la cookie HttpOnly |
| GET | `/auth/me` | Consultar el usuario autenticado |
| GET | `/clientes?q=texto` | Buscar clientes por identificación, nombre, apellido o correo (ADMIN, ASESOR) |
| POST | `/clientes` | Registrar un cliente (ADMIN, ASESOR) |
| GET | `/clientes/{id}` | Consultar un cliente por ID |
| GET | `/clientes/cedula/{cedula}/cuentas` | Consultar cuentas y saldo por cédula (ADMIN, ASESOR) |
| GET | `/cuentas/mias` | Listar cuentas y saldos visibles para el usuario |
| POST | `/cuentas` | Abrir una cuenta |
| GET | `/cuentas/{id}` | Consultar una cuenta y su saldo por ID |
| GET | `/cuentas/{id}/movimientos` | Consultar movimientos de una cuenta |
| POST | `/movimientos/transferencia` | Transferir desde cuenta propia (CLIENTE) |
| POST | `/movimientos/deposito` | Registrar un depósito (ADMIN, ASESOR) |
| POST | `/movimientos/retiro` | Retirar de cuenta propia (CLIENTE) o cualquier cuenta activa con `motivo` (SUPERADMIN) |
| GET | `/prestamos` | Listar préstamos visibles para el usuario |
| POST | `/prestamos` | Solicitar un préstamo |
| PATCH | `/prestamos/{id}/estado` | Cambiar el estado de un préstamo (ADMIN, ASESOR) |
| GET | `/tarjetas/mias` | Listar tarjetas visibles para el usuario |
| PATCH | `/tarjetas/{id}/estado` | Cambiar el estado de una tarjeta |

## Administración

El frontend ofrece un panel para ADMIN y ASESOR con edición de correo, teléfono y dirección de clientes y evaluación de préstamos. ADMIN también puede ver reportes. SUPERADMIN administra usuarios, roles y cuentas; puede bloquear, desbloquear y cerrar cuentas con motivo, y revisar la auditoría. El cierre requiere saldo cero y conserva movimientos e historial.

| Método | Ruta | Permiso |
| --- | --- | --- |
| PATCH | /api/v1/clientes/{id} | ADMIN, ASESOR |
| GET | /api/v1/reportes | ADMIN, SUPERADMIN |
| GET | /api/v1/usuarios | SUPERADMIN |
| POST | /api/v1/usuarios | SUPERADMIN |
| PATCH | /api/v1/usuarios/{id}/rol | SUPERADMIN |
| GET | /api/v1/administracion/cuentas | SUPERADMIN |
| PATCH | /api/v1/administracion/cuentas/{id}/estado | SUPERADMIN |
| GET | /api/v1/administracion/cuentas/{id}/auditoria | SUPERADMIN |

La vinculación recibe keycloak_id, username, rol e id_cliente. Si el username ya existe como perfil local, solo vincula la identidad y no cambia su rol ni su cliente asociado; si no, crea un perfil. Los roles del perfil bancario se guardan en la base local y no actualizan los roles de Keycloak. No se permite quitar el rol del último ADMIN o SUPERADMIN activo ni degradar al propio SUPERADMIN. El historial admite pagina (desde 1), limite (1 a 100) y tipo (DEPOSITO, RETIRO o TRANSFERENCIA).

## Respaldo y restauración

En Docker, crea un respaldo desde el cliente MySQL del contenedor. El archivo queda primero dentro del contenedor y después se copia al equipo. Ejecuta desde banco-docker.

~~~powershell
docker compose exec mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces banco_digital > /tmp/banco-respaldo.sql'
docker cp banco-mysql:/tmp/banco-respaldo.sql ./banco-respaldo.sql
~~~

Para restaurar en un entorno de recuperación, copia el respaldo al contenedor y cárgalo con el cliente MySQL. La restauración reemplaza las tablas incluidas en el respaldo.

~~~powershell
docker cp ./banco-respaldo.sql banco-mysql:/tmp/banco-restaurar.sql
docker compose exec mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot banco_digital < /tmp/banco-restaurar.sql'
~~~

En Aiven usa MySQL Workbench conectado mediante TLS. En Server > Data Export selecciona el esquema configurado en DB_NAME, incluye estructura, datos, rutinas y triggers, y exporta a un archivo SQL. Para comprobar la recuperación, importa ese archivo mediante Server > Data Import a una base de prueba y verifica el número de clientes, cuentas y movimientos. Conserva los respaldos fuera del repositorio.
