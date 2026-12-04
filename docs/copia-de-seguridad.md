# Copia de seguridad del sistema

La copia de seguridad del sistema protege lo que no tiene otra copia gestionada por la plataforma: **la base de datos**, **los ficheros que viven en disco fuera de la biblioteca** (documentos de firma, PDF firmados y sus evidencias, adjuntos del asistente, informes, certificados…) y **los secretos** imprescindibles para usar una base de datos restaurada. El código está en GitHub y la biblioteca tiene su propia copia (`MEDIA_BACKUP_*`).

Cada noche (04:30 UTC, después de la copia de la biblioteca) la plataforma:

1. sube cifrados los ficheros nuevos o modificados de las carpetas configuradas (los que no cambian no se vuelven a subir);
2. sube cifrado un fichero con los secretos (`NOMBRE=valor`);
3. sube un volcado de la base de datos comprimido con gzip y cifrado;
4. purga los volcados antiguos y las copias de los ficheros eliminados hace más de 3 meses;
5. avisa a los `SuperAdmin` si algo falla.

Los `SuperAdmin` ven el resultado en **Seguridad → Auditoría → Copias de seguridad**.

La acción «Detalles» de cada fila abre la pantalla de detalle de esa copia: estado, inicio, fin y duración; el destino (disco local, OVH Object Storage o Google Drive) y la ubicación guardados al iniciar la copia; el volcado de la base de datos (ruta, tamaño, checksum SHA-256 y fecha de purga), la ruta de los secretos y los contadores de ficheros; los volcados antiguos y las copias de ficheros que purgó esa pasada, y una tabla con **todos** los errores de la pasada (hasta 100; el resto queda en el log de la aplicación), con su origen y el mensaje completo, incluida la causa original (por ejemplo, el error HTTP de OVH detrás de un «Unable to store media file»). Las copias anteriores a esta pantalla solo muestran su primer error y «---» en el destino.

## Activación

```dotenv
SYSTEM_BACKUP_ENABLED=true
SYSTEM_BACKUP_PLATFORM=hydra
SYSTEM_BACKUP_STORAGE=ovh            # local | ovh | google_drive
SYSTEM_BACKUP_OVH_BUCKET=            # por defecto OVH_S3_BUCKET
SYSTEM_BACKUP_OVH_PREFIX=system-backup
SYSTEM_BACKUP_GOOGLE_DRIVE_FOLDER_ID=
SYSTEM_BACKUP_DIR=/mnt/backup/system # solo con local; por defecto var/backups/system
SYSTEM_BACKUP_DIRECTORIES=var/uploads,var/assessment-reports,var/storage
SYSTEM_BACKUP_EXCLUDED_DIRECTORIES=    # carpetas que se saltan, p. ej. var/uploads/tmp
SYSTEM_BACKUP_SECRETS=APP_SECRET,SIGNATURE_HMAC_SECRET
SYSTEM_BACKUP_ENCRYPTION_KEY=        # openssl rand -base64 32
SYSTEM_BACKUP_RETENTION_DAYS=14
SYSTEM_BACKUP_MONTHLY_RETENTION_MONTHS=3
SYSTEM_BACKUP_MYSQLDUMP_BINARY=mysqldump
```

- **`SYSTEM_BACKUP_PLATFORM`** es obligatorio: identificador de la plataforma (`[a-z0-9-]`, p. ej. `hydra`, `balance`) que se antepone a todas las rutas. Permite que varias plataformas compartan bucket, prefijo o carpeta de Drive sin mezclarse. **Se elige una vez**: si se cambia con copias ya hechas, las anteriores quedan bajo el identificador antiguo, `restore-files` no las encuentra y los ficheros no se vuelven a subir porque constan como copiados.
- **`SYSTEM_BACKUP_DIRECTORIES`**: carpetas relativas a la raíz del proyecto, separadas por comas. Una carpeta que no existe se ignora. `var/uploads/library` se excluye si la copia de la biblioteca está activada (`MEDIA_BACKUP_ENABLED=true`); al activarla, las copias de la biblioteca que había hecho la copia del sistema se borran del almacén en la pasada siguiente, así que conviene esperar a que la copia de la biblioteca haya terminado su primera pasada. `var/sqlite` (datos de las importaciones) no está en la lista por defecto: tras una recuperación las importaciones ya hechas no se pueden abrir ni reanudar. Cada proyecto añade sus carpetas propias (p. ej. `var/boards`, `var/data`).
- **`SYSTEM_BACKUP_EXCLUDED_DIRECTORIES`**: carpetas, relativas a la raíz y separadas por comas, que se saltan dentro de las de origen. Sirve para lo que se regenera o es temporal. Se prefiere a sustituir `var/uploads` por una lista de subcarpetas porque lo nuevo se sigue copiando por defecto.
  - Una exclusión que no está dentro de ninguna carpeta de origen se ignora. Una exclusión fuera del proyecto, o que coincide con una carpeta de origen entera o la contiene, deja la copia en **Completada con errores** sin tocar ningún fichero.
  - **Los ficheros de una carpeta recién excluida se borran del almacén en la pasada siguiente** (salvo con `SYSTEM_BACKUP_RETENTION_DAYS=0`, que solo los marca como eliminados) y `restore-files` no los repone. Quitar una exclusión los vuelve a subir.
- **`SYSTEM_BACKUP_SECRETS`**: nombres de las variables de entorno que viajan cifradas con cada volcado. `APP_SECRET` cifra los secretos del doble factor (y en algunos proyectos el *Vault* o los tokens de calendario) y `SIGNATURE_HMAC_SECRET` verifica las firmas emitidas: sin ellos la base de datos restaurada pierde esos datos. Las claves JWT se regeneran y el JSON de Google Drive hace falta para leer la propia copia, así que no se incluyen.
- El destino no puede coincidir con el almacén de la biblioteca, con su copia, con el directorio de fallback ni estar dentro de una carpeta de origen: la plataforma lo rechaza.
- **`local` no protege del fallo del disco**: `var/backups/system` está en el mismo volumen que los datos. Úsalo solo con un `SYSTEM_BACKUP_DIR` en otro disco o montaje.
- El servidor necesita `mysqldump` (o `mariadb-dump` en MariaDB, con `SYSTEM_BACKUP_MYSQLDUMP_BINARY`) compatible con la versión del servidor. El usuario de la base de datos debe poder leer rutinas y triggers. El contenedor de desarrollo no lo incluye.
- **Subidas a OVH por partes**: los ficheros de más de 100 MiB se suben a OVH por partes de 64 MiB, con un límite práctico de unos 640 GB por fichero. Cada parte se reintenta hasta 3 veces (con esperas de 1 y 2 s) antes de abortar la subida, y el cliente de OVH reintenta cada petición ante los `RequestTimeout` del servidor, además de los errores 5xx, de red y de limitación. Si la pasada se interrumpe a mitad de una subida por partes, en el bucket puede quedar una subida incompleta que ocupa espacio. Se limpia con una regla de ciclo de vida del bucket («abort incomplete multipart uploads») o desde el panel de OVH.
- **`OVH_S3_TIMEOUT`** (600 s por defecto): tiempo máximo para enviar cada petición a OVH y recibir el primer byte de la respuesta. Ya no depende de `default_socket_timeout` de PHP. No es un tiempo «sin actividad» mientras se sube: enviar datos no reinicia el contador, así que debe cubrir lo que tarda en subirse una parte de 64 MiB, o un fichero de hasta 100 MiB, con el ancho de banda de subida del servidor. Con 600 s hacen falta al menos ≈110 KB/s sostenidos para una parte de 64 MiB y ≈175 KB/s para un fichero de 100 MiB; con un enlace más lento o saturado durante la copia, hay que subir el valor.

La pasada se puede lanzar a mano:

```bash
php bin/console library:system-backup:run
```

## Clave de cifrado

```bash
openssl rand -base64 32
```

Todo lo que sube va cifrado con `SYSTEM_BACKUP_ENCRYPTION_KEY` (libsodium `secretstream`). Con la copia activada y la clave vacía o inválida la pasada falla sin subir nada. **Sin la clave las copias son irrecuperables**, incluidos los secretos. Para rotarla hay que conservar la anterior mientras existan copias hechas con ella.

### Qué hay que custodiar fuera del servidor

1. `SYSTEM_BACKUP_ENCRYPTION_KEY`.
2. El acceso al almacén de copia (credenciales de OVH o de la cuenta de servicio de Google Drive y el identificador de la carpeta).
3. El valor de `SYSTEM_BACKUP_PLATFORM`.

## Rutas en el almacén

```
<plataforma>/database/AAAA/MM/AAAAMMDD-HHMMSS.sql.gz.enc   volcado
<plataforma>/database/AAAA/MM/AAAAMMDD-HHMMSS.secrets.enc  secretos
<plataforma>/files/<ruta relativa a la raíz>.enc           ficheros
```

La fecha y hora están en UTC. Se conservan los volcados de los últimos 14 días, el primero correcto de cada mes durante 3 meses y siempre el último correcto.

## Recuperación

### Descifrar un fichero

Descifra siempre en `var/restore/`, una carpeta del proyecto que no forma parte de las carpetas copiadas, y no en `/tmp`, donde otros usuarios del servidor pueden ver los ficheros. Créala antes con permisos solo para el usuario del proyecto:

```bash
mkdir -p -m 700 var/restore

# El último volcado correcto
php bin/console library:system-backup:extract --output=var/restore/dump.sql.gz

# Una ruta concreta del almacén (con la plataforma delante)
php bin/console library:system-backup:extract --path=hydra/database/2026/11/20261130-043000.secrets.enc --output=var/restore/secrets.env

# Un fichero descargado a mano del panel de OVH o de Drive (no usa el almacén ni la base de datos)
php bin/console library:system-backup:extract --input=var/restore/20261130-043000.sql.gz.enc --output=var/restore/dump.sql.gz
```

El comando nunca sobrescribe un fichero de salida existente y crea el fichero descifrado con permisos `0600`.

### Servidor disponible, base de datos dañada

1. Extrae los secretos y el volcado que quieras restaurar (`--path`).
2. Importa el volcado en una base de datos vacía:
   ```bash
   gunzip -c var/restore/dump.sql.gz | mysql --defaults-extra-file=/ruta/credenciales.cnf nombre_base_de_datos
   ```
3. Comprueba que `APP_SECRET` y `SIGNATURE_HMAC_SECRET` del `.env.local` coinciden con los del fichero de secretos; si no, restáuralos.
4. Ejecuta `php bin/console library:system-backup:restore-files --dry-run` y después sin `--dry-run` para reponer los ficheros que falten. La tabla de resultados muestra también los «excluidos de la copia», que no se reponen.
5. Borra la carpeta `var/restore/` con los ficheros descifrados (`rm -rf var/restore`).

### Servidor destruido

1. Despliega el código **en la misma ruta de proyecto** que tenía el servidor original: los documentos de firma guardan su ruta absoluta en la base de datos. Si la ruta cambia, hay que reescribir esas rutas a mano.
2. Configura el `.env.local` con el acceso al almacén de copia, `SYSTEM_BACKUP_PLATFORM` y `SYSTEM_BACKUP_ENCRYPTION_KEY`.
3. Sin base de datos no hay listado de copias: localiza a mano en el almacén el volcado más reciente (`<plataforma>/database/AAAA/MM/`) y su fichero `.secrets.enc`, descárgalos y descífralos con `--input`.
4. Restaura `APP_SECRET` y `SIGNATURE_HMAC_SECRET` en el `.env.local` con los valores del fichero de secretos.
5. Importa el volcado como en el apartado anterior.
6. Ejecuta `php bin/console library:system-backup:restore-files` para reponer los ficheros.
7. Regenera las claves JWT.
8. Borra la carpeta `var/restore/` con los ficheros descifrados (`rm -rf var/restore`).

### Qué trae un volcado restaurado

- La fila de su propia pasada en estado **En curso**: el volcado se hace antes de completarla. Se queda así en el listado.
- Los mensajes que hubiera en las colas de Messenger en el momento del volcado: los workers los ejecutarán al arrancar. Revísalos (tabla `messenger_messages`) antes de arrancar los workers.

## Avisos y diagnóstico

- Un fallo del volcado, del almacén, de la clave o de la plataforma deja la copia en **Fallida**; fallos en ficheros, secretos o en la purga la dejan en **Completada con errores**. En ambos casos los `SuperAdmin` reciben un aviso interno (uno por pasada) y el comando termina con error.
- Una copia que se queda **En curso** indica que el worker murió a mitad de la pasada.
- Lanzar la pasada a mano mientras corre la programada sube los mismos ficheros dos veces; no corrompe nada.
