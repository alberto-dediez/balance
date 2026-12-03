# Tipo de cuenta (`AccountType`) en lugar de booleanos por tipo — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Revisión:** `review.md` · **Implementado:** 2026-12-03 · **Bounded Context:** `Security`

## Qué hace y por qué

Una cuenta se marcaba como consultora con un booleano (`consultant`). Cada plataforma con otro tipo de cuenta añadía otro booleano, lo que permitía combinaciones sin sentido de negocio. Ahora el estado del agregado `Account` es un único enum, `AccountType` (`Standard`, `Consultant`), persistido en la columna `account.type`.

El cambio es conservador para no romper a las plataformas que mergean desde biohydra:

- `Account::isConsultant()`, `Account::changeConsultantStatus(bool)` y `AccountFilter(consultant:)` se mantienen. `ConsultantPolicy`, `ConsultantSupervisionPolicy` e `ImpersonationPolicy` no cambian.
- `AccountRegistered` y `AccountConsultantStatusChanged` conservan nombre y booleano `consultant`, y añaden `type`. No hay evento nuevo.
- La API sigue recibiendo `consultant` (bool); las respuestas añaden `type`.
- La web de administración cambia el campo "Es consultora" por el desplegable "Tipo de cuenta".

Las decisiones y su justificación están en la tabla *Decisiones tomadas* de `plan.md`.

## Mapa de piezas

| Fichero | Rol | Estado |
|---|---|---|
| `src/Security/Domain/Model/Account/AccountType.php` | Enum y conversión booleanos ↔ tipo | nuevo |
| `src/Security/Domain/Model/Account/MultipleAccountTypesException.php` | Más de un booleano de tipo a `true` | nuevo |
| `src/Security/Domain/Model/Account/Account.php` | Estado `type`, `type()`, `changeType()` | modificado |
| `src/Security/Domain/Model/Account/AccountRegistered.php` | `type` en constructor y payload | modificado |
| `src/Security/Domain/Model/Account/AccountConsultantStatusChanged.php` | Ídem | modificado |
| `src/Security/Domain/Model/Account/AccountFilter.php` | Criterio `?AccountType $type` | modificado |
| `src/Security/Application/Account/Register/RegisterAccountRequest.php`, `RegisterAccountResponse.php`, `RegisterAccountService.php` | `type` en lugar de `consultant` | modificado |
| `src/Security/Application/Account/Update/UpdateAccountRequest.php`, `UpdateAccountService.php` | `type`; `updateType()` | modificado |
| `src/Security/Application/Account/ChangeConsultantStatus/ChangeConsultantStatusResponse.php`, `ChangeConsultantStatusService.php` | La respuesta añade `type` | modificado |
| `src/Security/Application/Account/Assistant/UpdateAccountTool.php` | Conserva tipo y consultora asignada | modificado |
| `src/Security/Infrastructure/Persistence/Doctrine/Mapping/Account.Account.orm.xml` | Columna `type` | modificado |
| `src/Security/Infrastructure/Persistence/Doctrine/Repository/DoctrineAccountRepository.php` | Filtros `consultant` y `type` sobre `a.type` | modificado |
| `src/Security/Infrastructure/Persistence/InMemory/Repository/InMemoryAccountRepository.php` | Filtro `type` | modificado |
| `src/Security/Infrastructure/Symfony/Form/RegisterAccountType.php`, `UpdateAccountType.php`, `ListAccountsType.php` | Campo `EnumType` `type` | modificado |
| `src/Security/Infrastructure/UI/Web/Admin/Account/EditController.php` | Errores sobre `type`, traducidos | modificado |
| `src/Security/Infrastructure/UI/Api/Account/RegisterAccountApiRequest.php` | Payload de `POST /api/accounts` | nuevo |
| `src/Security/Infrastructure/UI/Api/Account/RegisterController.php`, `AccountResponse.php` | Conversión a tipo; `type` en la respuesta | modificado |
| `src/Security/Infrastructure/UI/Api/AccountFind/FindController.php` | `type` en la respuesta | modificado |
| `src/Security/Infrastructure/UI/Api/AccountConsultantStatus/AccountConsultantStatusController.php`, `AccountConsultantStatusResponse.php` | `type` y 409 | modificado |
| `templates/security/admin/accounts/list.html.twig`, `edit.html.twig` | Columna "Tipo" y campo | modificado |
| `templates/security/translations/accountType.html.twig`, `accountErrors.html.twig` | Plantillas de extracción de claves | nuevo |
| `translations/accountType+intl-icu.{es,en}.xlf` | Dominio `accountType` | nuevo |
| `translations/messages+intl-icu.{es,en}.xlf` | Etiqueta y mensajes de error | modificado |
| `migrations/Version20261203112439.php` | Columna nueva y backfill | nuevo |

## Modelo de dominio

### `AccountType`

| Caso | `flag()` | `flags()` | es/en en pantalla |
|---|---|---|---|
| `Standard` (por defecto) | `null` | `['consultant' => false]` | Estándar / Standard |
| `Consultant` | `'consultant'` | `['consultant' => true]` | Consultora / Consultancy |

- `fromFlags(array<string, bool>)` (`AccountType.php:39`): una clave desconocida lanza `\InvalidArgumentException`; más de un valor `true`, `MultipleAccountTypesException`; ninguno, `Standard`.
- `withFlag(string, bool)` (`AccountType.php:66`): `fromFlags` sobre los `flags()` actuales con ese valor sustituido.

Con un solo tipo con flag, `MultipleAccountTypesException` no se puede producir en biohydra. Existe para las plataformas con más tipos.

### `Account`

- `register(string $name, bool $active, AccountType $type = AccountType::Standard)` (`Account.php:82`).
- `isConsultant()` compara con `AccountType::Consultant` (`Account.php:72`).
- `changeConsultantStatus(bool)` (`Account.php:115`): calcula el tipo destino con `withFlag`; si no cambia, **no publica nada** (antes publicaba siempre).
- `changeType(AccountType)` (`Account.php:136`): no tiene evento propio. Desmarca el flag del tipo actual y marca el del nuevo mediante `changeConsultantStatus`, con dos `match` exhaustivos.

Invariantes:

- Una cuenta tiene exactamente un tipo.
- `type === Consultant` implica `consultantAccountId === null`: lo protegen `changeConsultantStatus` (`:123`), `changeType` (`:142`) y `changeConsultant` (`:159`), con `ConsultantCannotHaveConsultantException`.
- Dejar de ser consultora exige no tener cuentas asignadas: `ConsultantPolicy::denyUnlessCanBeUnmarked` (`ConsultantHasAssignedAccountsException`). Se comprueba en la capa de aplicación, no en el agregado.

### Eventos y compatibilidad

| Evento | Payload nuevo |
|---|---|
| `accountRegistered` | `{accountId, name, active, consultant, type}` |
| `accountConsultantStatusChanged` | `{accountId, consultant, type}`, con `type` = tipo **tras** el cambio |

`rebuildFromPayload` deja `type` a `null` si el payload no lo trae, y el getter `type()` lo deduce de `consultant` (`AccountRegistered.php:49`, `AccountConsultantStatusChanged.php:37`). La conversión es perezosa a propósito: el "Registro" y el historial reconstruyen cada fila (`RecordedEvent::rebuild()`), y un payload antiguo no debe poder romperlos. Los payloads de `recorded_event` no se migran.

El parámetro `?AccountType $type` se ha insertado **antes** de `$id` y `$occurredOn` en ambos constructores: una llamada posicional que pasara el id del evento se rompe; las llamadas con argumentos nombrados no.

## Flujo de una operación

### Alta web (`admin_accounts_register`, `/{_locale}/admin/accounts/register`)

`Web/Admin/Account/RegisterController` → `RegisterAccountType` (campos `name`, `active`, `type`) → `RegisterAccountService` (`Action::Register`) → `Account::register()` → `AccountRegistered` → repositorio.

### Edición web (`admin_accounts_edit`, `/{_locale}/admin/accounts/edit/{accountId}`)

1. `EditController` precarga `UpdateAccountRequest` con el tipo y la consultora actuales (`EditController.php:47-54`).
2. `UpdateAccountService`: `Action::Edit`; cambia nombre y estado; después ordena tipo y consultora (`UpdateAccountService.php:54-60`): si llega una consultora, primero el tipo; si llega vacía, primero se libera la consultora. Así "pasar a consultora liberando su consultora" funciona en un envío.
3. `updateType()` (`:76-89`): sin cambio no hace nada; exige `Action::Admin`; si la cuenta es consultora, `denyUnlessCanBeUnmarked`; `changeType()`.
4. El controlador convierte las excepciones en `FormError` traducidos (`EditController.php:93-117`):

| Excepción | Campo | Mensaje |
|---|---|---|
| `ConsultantHasAssignedAccountsException` | `type` | "No puedes cambiar el tipo de esta cuenta porque es consultora y tiene cuentas asignadas." |
| `MultipleAccountTypesException` (defensivo) | `type` | "Una cuenta solo puede tener un tipo." |
| `AccountIsNotConsultantException` | `consultantAccountId` | "La cuenta seleccionada no está marcada como consultora." |
| `ConsultantCannotHaveConsultantException` | `consultantAccountId` | "Una cuenta marcada como consultora no puede tener una consultora asignada." |

Además se muestra el flash "El formulario contiene errores, por favor, reviselos antes de continuar." y no se redirige.

**Aviso: un error no deshace los cambios anteriores del mismo envío.** Cada evento se registra al publicarse y `DoctrineRecordedEventRepository::add()` hace `flush()` de toda la unidad de trabajo. Los cambios que el servicio haya aplicado antes de la excepción (nombre, estado, la liberación de la consultora o, al elegir a la vez tipo Consultora y una consultora, el propio cambio de tipo) pueden quedar guardados. Es un comportamiento anterior a este plan, deducido de la lectura del código; no hay test que lo cubra.

### Listado (`admin_accounts`, `/{_locale}/admin/accounts`)

`ListAccountsType` ofrece `type` (placeholder "Todos los tipos") en lugar de `consultant`. Los repositorios aplican `a.type = :type` (`DoctrineAccountRepository.php:109-116`). La plantilla pinta un badge (`secondary` para `Standard`, `info` para `Consultant`) traducido con el dominio `accountType`. Desaparece el parámetro de filtro `consultant`.

### API

| Operación | Entrada | Salida / errores |
|---|---|---|
| `POST /api/accounts` | `RegisterAccountApiRequest` (`name`, `active`, `consultant`) | Añade `type`. `MultipleAccountTypesException` → 422 (`RegisterController.php:40-44`) |
| `GET /api/accounts/find` | sin cambios | Añade `type` |
| `PUT /api/accounts/{accountId}/consultant-status` | `consultant` | Añade `type`. 409 con cuentas asignadas o `MultipleAccountTypesException` |

`RegisterAccountRequest` ya no es el payload de la API.

### Asistente y consola

- `UpdateAccountTool` reenvía `type` y `consultantAccountId` actuales (`UpdateAccountTool.php:110-111`). Antes, renombrar o activar/desactivar desde el asistente enviaba los valores por defecto y podía quitar la consultoría o la consultora asignada.
- `RegisterAccountTool` y `RegisterCommand` (`security:account:register`) no indican tipo: registran `Standard`.

## Autorización y ámbito

- Las pantallas web exigen `ROLE_ADMIN`; los endpoints de la API afectados de escritura (`POST /api/accounts`, `consultant-status`) también comprueban el rol Admin.
- `AccountAuthorizer`: el propietario puede editar su cuenta (`Action::Edit`), pero cambiar el tipo o la consultora exige `Action::Admin` (Admin o SuperAdmin, según los roles efectivos).
- Sin feature flag nuevo. La impersonación y la supervisión siguen leyendo `isConsultant()`.

## Persistencia y migración

- `account.type VARCHAR(20) NOT NULL`, mapeada con `enum-type` (`Account.Account.orm.xml:18`). Se elimina `account.consultant`.
- `migrations/Version20261203112439.php`: `up()` añade `type` con `DEFAULT 'Standard'`, ejecuta `UPDATE account SET type = 'Consultant' WHERE consultant = 1`, quita el `DEFAULT` y borra `consultant`; `down()` reconstruye `consultant` desde `type`.
- Al desplegar, comparar antes y después: `SELECT COUNT(*) FROM account WHERE consultant = 1` frente a `SELECT COUNT(*) FROM account WHERE type = 'Consultant'`. La suite no ejecuta migraciones.
- La migración se corrigió tras la revisión (hallazgo C1 de `review.md`): la primera versión autogenerada no hacía el backfill. Un entorno que ejecutara aquella versión tiene que restaurar el dato `consultant` antes de volver a migrar.

## Configuración y operación

Sin variables de entorno, servicios, colas, comandos ni tareas programadas nuevos. Tras cambiar textos, `make translation` extrae las claves; las de valores del enum y las de los `FormError` salen de `templates/security/translations/accountType.html.twig` y `accountErrors.html.twig`.

## Cómo extenderlo

Para añadir un tipo (por ejemplo `Distributor` en una plataforma):

1. Añadir el caso en `AccountType` y su nombre de flag en `flag()`. Los valores caben en 20 caracteres o hay que ampliar la columna.
2. Cubrir el caso en los dos `match` de `Account::changeType()` (PHPStan lo exige). Como `changeType` no tiene evento propio, el tipo nuevo necesita su método y evento `...StatusChanged` con `type`, igual que consultora.
3. En los eventos, hacer que el *fallback* de `type()` pase también el booleano antiguo a `fromFlags()` si ya existían payloads con él (`AccountRegistered`).
4. Si el tipo tiene reglas de salida (equivalentes a "cuentas asignadas"), añadirlas en `UpdateAccountService::updateType()`, que hoy solo trata consultora.
5. Actualizar la API: `RegisterAccountApiRequest`, el array de `fromFlags()` en `RegisterController`, los `enum` de `OA\Property` en `AccountResponse` y `AccountConsultantStatusResponse`.
6. Añadir la clave en `accountType.html.twig`, el color en `type_colors` (`list.html.twig`) y ejecutar `make translation`.
7. Crear la migración (a mano; nunca `make migration` desde un asistente) con el backfill desde el booleano, comprobando antes que ninguna cuenta tiene dos a la vez.
8. Revisar `UpdateAccountTool`, `AccountMother` y `AccountTypeTest` (el caso "dos flags a `true`" ya es construible).

Trampas:

- `changeConsultantStatus(true)` sobre una cuenta con otro tipo con flag lanza `MultipleAccountTypesException`; `changeConsultantStatus(false)` sobre ella no hace nada.
- `AccountFilter(consultant: false)` significa "tipo distinto de `Consultant`", no `Standard`.
- El `payload()` de un evento construido sin `type` lleva `type: null`; el agregado siempre lo informa.

## Tests

- Unitarios (`tests/Unit/Security/`): `Domain/Model/Account/AccountTypeTest.php`, `AccountEventsTest.php` (payloads antiguos y nuevos), `AccountTest.php`, `AccountRepositoryTest.php` (Doctrine e InMemory), `Application/Account/Register`, `Update`, `ChangeConsultantStatus` y `Assistant/UpdateAccountToolTest.php`.
- Behat (`tests/Acceptance/Security/`): `account-register.feature`, `account-edit.feature` (errores en es y en, "Registro" tras cambiar el tipo), `account-list.feature` (filtro por tipo), `account-consultant-api.feature`.

```bash
make test-unit options="--filter Account"
make test-acceptance options="tests/Acceptance/Security/account-edit.feature"
make test-parallel
```

Huecos: la migración (la suite crea el esquema desde los mappings), las ramas de `MultipleAccountTypesException` en web y API (inalcanzables con un solo flag) y el guardado parcial tras un error de edición.

## Desviaciones y deuda

Ver `## Implementación` en [`plan.md`](plan.md) y [`review.md`](review.md). La revisión no deja hallazgos abiertos (C1 y B1 corregidos).

- Se añadió `accountErrors.html.twig`, no previsto en el plan.
- `ConsultantCannotHaveConsultantException` tiene el mensaje en español y `MultipleAccountTypesException` en inglés.
- Las claves "Es consultora" y "Consultoras y no consultoras" quedan sin uso en los catálogos.
- Guardado parcial ante errores de edición (ver *Edición web*), no recogido en el plan ni en la revisión.
