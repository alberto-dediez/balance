# Distribuidora como tipo de cuenta (`AccountType::Distributor`) — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-03 · **Bounded Contexts:** `Security` (lectores en `Property`, `Balance` y `Shared` sin cambios)
- **Documentos relacionados:** `review.md`, `migration.sql`

## Qué hace y por qué

La marca de distribuidora era un booleano independiente (`Account::$distributor`) que permitía cuentas consultoras y distribuidoras a la vez. Ahora es un caso del enum `AccountType` (`Standard`, `Consultant`, `Distributor`), el mismo mecanismo que usa la consultora, y una cuenta tiene exactamente un tipo.

El booleano desaparece del agregado, del mapping, de los DTOs, de los formularios y del listado. Se conservan `Account::isDistributor()`, `AccountFilter::$distributor`, el evento `AccountDistributorStatusChanged` y el booleano `distributor` de la API de alta, por lo que los lectores (`DistributorPolicy`, asignaciones, menú, listados, exportaciones) no cambian. Las decisiones y sus alternativas están en la tabla *Decisiones tomadas* del plan.

## Mapa de piezas

Todas son modificaciones salvo las indicadas. Rutas bajo `src/Security/` salvo que se indique otra cosa.

| Capa | Fichero | Rol |
|---|---|---|
| Dominio | `Domain/Model/Account/AccountType.php` | Caso `Distributor`, `flag()` = `'distributor'` |
| Dominio | `Domain/Model/Account/Account.php` | Estado derivado de `type`; `changeDistributorStatus()` y `changeType()` |
| Dominio | `Domain/Model/Account/AccountDistributorStatusChanged.php` | Añade `type` al evento, con fallback |
| Dominio | `Domain/Model/Account/AccountRegistered.php` | El fallback de `type()` considera `distributor` |
| Aplicación | `Application/Account/Register/RegisterAccountRequest.php`, `RegisterAccountResponse.php`, `RegisterAccountService.php` | Sin booleano `distributor` |
| Aplicación | `Application/Account/Update/UpdateAccountRequest.php`, `UpdateAccountService.php` | Sin booleano ni `updateDistributorStatus()` |
| Aplicación | `Application/Account/Assistant/UpdateAccountTool.php` | Ya no pasa `distributor` |
| Persistencia | `Infrastructure/Persistence/Doctrine/Mapping/Account.Account.orm.xml` | Se elimina el campo `distributor` |
| Persistencia | `Infrastructure/Persistence/Doctrine/Repository/DoctrineAccountRepository.php` | El filtro `distributor` se resuelve sobre `a.type` |
| Web | `Infrastructure/Symfony/Form/RegisterAccountType.php`, `UpdateAccountType.php`, `ListAccountsType.php` | Se elimina el campo y el filtro «Es distribuidora» |
| Web | `Infrastructure/UI/Web/Admin/Account/EditController.php` | Sin `distributor` en la request inicial |
| Plantillas | `templates/security/admin/accounts/list.html.twig`, `edit.html.twig` | Badge `Distributor` (`success`); sin columna ni campo |
| Traducciones | `templates/security/translations/accountType.html.twig`, `translations/accountType+intl-icu.{es,en}.xlf`, `accountType+intl-icu.tr.xlf` (nuevo) | Nombres del tipo |
| Traducciones | `translations/messages+intl-icu.{es,en,tr}.xlf` | Retiradas «Es distribuidora» y «Distribuidoras y no distribuidoras» |
| API | `Infrastructure/UI/Api/Account/RegisterAccountApiRequest.php`, `RegisterController.php`, `AccountResponse.php`, `Infrastructure/UI/Api/AccountConsultantStatus/AccountConsultantStatusResponse.php` | `distributor` en el alta; `Distributor` en el `enum` OpenAPI |
| Migración | `migrations/Version20261203161833.php` (nuevo) | Backfill y borrado de la columna |

## Modelo de dominio

### `AccountType`

| Caso | `flag()` | `flags()` |
|---|---|---|
| `Standard` | `null` | `consultant: false, distributor: false` |
| `Consultant` | `'consultant'` | `consultant: true, distributor: false` |
| `Distributor` | `'distributor'` | `consultant: false, distributor: true` |

`flags()`, `fromFlags()` y `withFlag()` (`AccountType.php:25-71`) son genéricos sobre `cases()`. `fromFlags()` lanza `MultipleAccountTypesException` con más de un flag activo y `\InvalidArgumentException` con un flag desconocido.

### `Account`

- `isDistributor()` (`Account.php:91`) compara `type`.
- `register()` (`:106`) ya no recibe `$distributor`; emite `AccountRegistered` con `consultant`, `distributor` y `type` coherentes.
- `changeDistributorStatus(bool)` (`:172`): calcula `type->withFlag('distributor', …)`; no hace nada si el tipo no cambia; lanza `MultipleAccountTypesException` al marcar una consultora. No valida `consultantAccountId`.
- `changeType()` (`:189`): comprueba primero que una cuenta con consultora no pase a `Consultant`; después desmarca el tipo actual y marca el nuevo. Cambiar entre `Consultant` y `Distributor` publica por tanto **dos** eventos, y el estado intermedio es `Standard`.
- `applyAccountRegistered` (`:279`) y `applyAccountDistributorStatusChanged` (`:309`) asignan solo `type`.

### Eventos

| Evento | Payload | `type()` si el payload no trae `type` |
|---|---|---|
| `accountRegistered` | `…, consultant, distributor, type` | `fromFlags(consultant, distributor)` |
| `accountDistributorStatusChanged` | `accountId, distributor, type` | `fromFlags(distributor)` |

El fallback es perezoso: un `accountRegistered` antiguo con los dos booleanos a `true` se reconstruye sin error, pero llamar a su `type()` lanza `MultipleAccountTypesException`. No usar `event.type` en plantillas de detalle sin tenerlo en cuenta.

### Invariantes

| Regla | Dónde se valida | Excepción |
|---|---|---|
| Un solo tipo por cuenta | `AccountType::fromFlags()` | `MultipleAccountTypesException` |
| Una consultora no tiene consultora asignada | `Account::changeType()`, `changeConsultantStatus()`, `changeConsultant()` | `ConsultantCannotHaveConsultantException` |
| No se desmarca una consultora con cuentas asignadas | `ConsultantPolicy::denyUnlessCanBeUnmarked()` | `ConsultantHasAssignedAccountsException` |
| Una distribuidora **sí** puede tener consultora | sin validación (decisión del plan) | — |

## Flujo de una operación

### Alta por web

`admin_accounts_register` → `RegisterAccountType` (campo `type`) → `RegisterAccountService` (`Action::Register`) → `Account::register()` → `AccountRepository::add()`.

### Cambio de tipo por web

`admin_accounts_edit` (`ROLE_ADMIN`) → `UpdateAccountType` → `UpdateAccountService`:

1. El orden de `updateType()` y `updateConsultant()` depende de la request (`UpdateAccountService.php:62-68`): si llega una consultora, primero el tipo; si no, primero la consultora.
2. `updateType()` (`:87`): no hace nada si el tipo no cambia; exige `Action::Admin`; si la cuenta es consultora pasa por `ConsultantPolicy::denyUnlessCanBeUnmarked()`; llama a `changeType()`.
3. Si se deja de ser distribuidora, `AccountDistributorStatusChanged(distributor: false)` activa `src/Property/Domain/Event/DistributorAssignment/RemoveAssignmentsOnDistributorUnmarkedSubscriber.php`, que elimina todas las `DistributorAssignment` de esa distribuidora, sin notificar (`notifyDistributor: false`).
4. `EditController` traduce las excepciones de dominio a errores de formulario; `MultipleAccountTypesException` va al campo `type` con «Una cuenta solo puede tener un tipo.».

Los suscriptores se ejecutan de forma síncrona al publicar el evento (`src/Shared/Domain/Model/AggregateRoot.php`), antes de que termine el caso de uso. Ver la trampa descrita en *Cómo extenderlo*.

### API

| Operación | Comportamiento |
|---|---|
| `POST /api/accounts` | `RegisterController.php:41` convierte `consultant` y `distributor` en un `AccountType`; los dos a `true` → 422 |
| `PUT /api/accounts/{accountId}/consultant-status` con `true` sobre una distribuidora | 409 |
| El mismo `PUT` con `false` sobre una distribuidora | Sin cambios; devuelve `type: "Distributor"` |

La respuesta de cuenta expone `consultant` y `type`; no tiene booleano `distributor`. No hay endpoint para marcar o desmarcar una distribuidora existente.

### Asistente

`UpdateAccountTool` conserva el tipo mediante `type: $account->type()`; renombrar o desactivar una distribuidora no la desmarca.

## Autorización y ámbito

Sin cambios de roles. Las pantallas de cuentas son `ROLE_ADMIN`; el cambio de tipo exige además `Action::Admin` en `UpdateAccountService`. Los efectos de ser distribuidora siguen pasando por `DistributorPolicy::isActiveDistributor()` (tipo distribuidora, activa y no eliminada).

Una cuenta que pasa de consultora a distribuidora deja de ser consultora a todos los efectos (`ConsultantSupervisionPolicy`, `ImpersonationPolicy`).

## Persistencia y migración

- `account.distributor` desaparece; el dato vive en `account.type = 'Distributor'`.
- `DoctrineAccountRepository.php:128-135`: `distributor: true` → `a.type = 'Distributor'`; `false` → `a.type <> 'Distributor'`. `InMemoryAccountRepository` sigue usando `isDistributor()`. El único uso de producción del filtro es `Infrastructure/Symfony/Form/Type/DistributorAccountChoiceType.php`.
- **Migración:** `migrations/Version20261203161833.php`, posterior a `Version20261203112439` (la que crea `type`). `up()` hace el `UPDATE` antes del `DROP`; `down()` restaura la columna y deja esas cuentas en `Standard`.
- **Prioridad:** una cuenta que fuese consultora y distribuidora queda como `Distributor`. Las cuentas que la tuvieran asignada conservan `consultant_account_id`, pero ya no reciben supervisión de ella.
- `down()` no recupera el tipo `Consultant` sobrescrito.

Comprobaciones al desplegar (de `migration.sql`):

```sql
-- antes
SELECT id, name FROM account WHERE distributor = 1 AND type = 'Consultant';
SELECT a.id, a.name FROM account a JOIN account c ON a.consultant_account_id = c.id
  WHERE c.distributor = 1 AND c.type = 'Consultant';
SELECT COUNT(*) FROM account WHERE distributor = 1;
-- después (mismo número que el recuento anterior)
SELECT COUNT(*) FROM account WHERE type = 'Distributor';
```

## Configuración y operación

No hay variables de entorno, colas, comandos, tareas programadas ni correos nuevos. La migración se aplica con `make migrate`.

## Cómo extenderlo

Para añadir un tipo de cuenta:

1. Caso en `AccountType` y su brazo en `flag()`.
2. En `Account`: método `isXxx()`, método atómico `changeXxxStatus(bool)` sobre `withFlag()` y brazos en **los dos** `match` de `changeType()`.
3. Evento de cambio de estado con booleano + `?AccountType $type` y fallback; booleano y fallback en `AccountRegistered`.
4. Color en el mapa `type_colors` de `templates/security/admin/accounts/list.html.twig`.
5. Entrada en `templates/security/translations/accountType.html.twig` y `make translation`.
6. `enum` OpenAPI en `AccountResponse` y `AccountConsultantStatusResponse`, y el flag en `RegisterAccountApiRequest` / `RegisterController` si se admite por API.

El desplegable «Tipo de cuenta» (alta, edición y filtro) incluye los casos nuevos sin cambios, al ser un `EnumType`.

Trampas:

- **No modificar el tipo con `changeDistributorStatus()` esperando cambiar desde consultora**: lanza excepción. Para cambiar de tipo se usa `changeType()`.
- **Cambio de tipo y consultora en el mismo envío** (observado leyendo el código; no comprobado con un test): si en la edición se elige `Consultant` y a la vez una consultora para una cuenta que no tenía, `updateType()` se ejecuta antes de que `updateConsultant()` lance `ConsultantCannotHaveConsultantException`. Los eventos del cambio de tipo ya se han publicado y sus suscriptores hacen `flush` (`RecordEventSubscriber` a través de `DoctrineRecordedEventRepository::add()`; `RemoveDistributorAssignmentService`), así que el cambio de tipo puede quedar guardado y, si la cuenta era distribuidora, sus asignaciones eliminadas, aunque la pantalla muestre un error. Con el booleano anterior, la desmarca de distribuidora se ejecutaba después de la consultora.

## Tests

| Fichero | Qué cubre |
|---|---|
| `tests/Unit/Security/Domain/Model/Account/AccountTypeTest.php` | Flags y combinaciones prohibidas |
| `tests/Unit/Security/Domain/Model/Account/AccountEventsTest.php` | Payloads antiguos y nuevos |
| `tests/Unit/Security/Domain/Model/Account/AccountTest.php` | Cambios de tipo, orden de eventos, consultora en distribuidora |
| `tests/Unit/Security/Domain/Model/Account/AccountRepositoryTest.php` | Filtros `distributor` y `type` |
| `tests/Unit/Security/Application/Account/…` | Alta, edición (permisos) y asistente |
| `tests/Acceptance/Security/account-{register,edit,list}.feature` | Pantallas |
| `tests/Acceptance/Security/account-consultant-api.feature` | 422, 409 y alta de distribuidora por API |
| `tests/Acceptance/Property/distributor-assignment-assign-account.feature` | Dejar de ser distribuidora elimina asignaciones |

Ejecución:

```bash
make test-unit options="tests/Unit/Security"
make test-acceptance options="tests/Acceptance/Security/account-edit.feature"
make test-parallel
```

Huecos:

- La migración no tiene test automático: la suite genera el esquema desde el mapping. El recuento del apartado de migración es la única verificación.
- No hay escenario para el envío combinado de tipo `Consultant` y consultora sobre una distribuidora.

## Desviaciones y deuda

Ver `plan.md` (*Implementación*) y `review.md`.

- `account-trip-calculator.feature`: el escenario de distribuidora ya no combina consultora y distribuidora.
- `review.md`: C1 (migración sin backfill) y B1 (traducciones huérfanas) corregidos. **B2 abierto, a la espera de biohydra:** el color del badge está en un mapa de la plantilla y no en `AccountType::style()`.
- `make test-this`, citado en `CLAUDE.md`, no existe en el `Makefile`.
- Catálogo `tr` incompleto (deuda anterior, ajena a esta funcionalidad).
- `guide/admin/administracion/organizacion/cuentas.md` sigue describiendo las columnas, filtros y campos «Es consultora» y «Es distribuidora».
