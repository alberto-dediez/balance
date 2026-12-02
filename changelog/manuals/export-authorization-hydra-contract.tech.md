# Contrato de autorización de exportaciones (Hydra) — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-02 · **Bounded Contexts:** `DataExchange`, `Security`, `Property`, `Balance`, `CarbonFootprint`

## Qué hace y por qué

Balance resolvía el alcance de las exportaciones con una interfaz propia (`FilterAuthorizedExportationType::isAuthorizedForFilter()`). Hydra, de donde Balance recibe cambios por merge, define un único método `ExportationType::isAuthorized(User $user, ?object $filter = null): bool` y autoriza el alta con `ExportationAuthorizer`. Sin adaptación, el merge rompería la carga de los tipos por firma incompatible.

Se adopta el contrato de Hydra manteniendo el comportamiento funcional de Balance: sin filtro (`null`) el método responde «¿puede el usuario abrir la pantalla?» (cuerpo antiguo de `isAuthorized(User)`); con filtro responde «¿puede exportar este alcance?» (cuerpo antiguo de `isAuthorizedForFilter()`). La interfaz `FilterAuthorizedExportationType` se elimina. Las decisiones están en la tabla *Decisiones tomadas* del plan. No hay migración.

## Mapa de piezas

| Fichero | Rol | Estado |
|---|---|---|
| `src/DataExchange/Domain/Model/Exportation/ExportationType.php:50` | Contrato `isAuthorized(User, ?object $filter = null)` | modificado |
| `src/DataExchange/Domain/Model/Exportation/FilterAuthorizedExportationType.php` | Interfaz propia de Balance | eliminado |
| `src/DataExchange/Application/Exportation/Register/RegisterExportationService.php:24-50` | Comprobación única del tipo + `ExportationAuthorizer` (`Action::Register`) | modificado |
| `src/DataExchange/Application/Exportation/ExportationAuthorizer.php:15-27` | `canRegister()` solo valora la cuenta | modificado |
| `src/DataExchange/Application/Exportation/Execute/ExecuteExportationService.php:88-92` | Recomprobación en el worker | modificado |
| `src/*/Infrastructure/DataExchange/*ExportationType.php` (28 tipos) | Nueva firma; 10 con filtro funden los dos métodos | modificados |
| `tests/Unit/DataExchange/Application/Exportation/FakeExportationType.php`, `FakeFilterAuthorizedExportationType.php` | Dobles con la firma nueva | modificados |
| `.claude/ARCHITECTURE.md` (sección DataExchange) | Describe el contrato | modificado |

Los 10 tipos con rama de filtro son: `UsersExportationType` (Security), `PropertiesExportationType` (Property), `ProjectContributionsExportationType` (Balance) y, en CarbonFootprint, `AccountTripCalculations`, `PropertyTripCalculations`, `ContestEntries`, `EventAttendeeSurveys` y los tres `*CarbonFootprintDetailExportationType` (evento, propiedad, empresa). Los 18 catálogos solo cambian la firma.

## Flujo de una operación

1. `ExportController` (`src/DataExchange/Infrastructure/UI/Web/Export/ExportController.php:33`) llama a `denyUnlessTypeAllowed()` (`AuthorizeTrait.php:43-48`), que invoca `isAuthorized($user)` sin filtro; si es `false`, 403. Se hace en GET y POST.
2. Al enviar el formulario, `RegisterExportationRequest` lleva `filter` y `accountId: $loggedAccount()?->id()` (`ExportController.php:62-68`). Cualquier `\Throwable` se convierte en el flash «No se ha podido iniciar la exportación.».
3. `RegisterExportationService::__invoke` (`:36-50`): resuelve el tipo; `isAuthorized($user, $request->filter)` falso → `RuntimeException('Export type not allowed')`; crea `new Exportation(id, accountId)` sin `registeredBy` y llama a `authorizer->denyUnlessCanDoThat($exportation, Action::Register, $user)`; después `register(...)` con `registeredBy`, persiste y despacha `ExecuteExportationRequest` (cola LOW).
4. `ExecuteExportationService::generate` (`:84-92`) rehidrata el filtro y vuelve a llamar a `isAuthorized($user, $filter)`; si es falso, `RuntimeException('Export filter not allowed')` dentro del `try`, que acaba en `failExecution()`.

## Autorización y ámbito

- `ExportationAuthorizer::canRegister`: Admin y SuperAdmin siempre; el resto solo si `accountId` de la exportación coincide con la cuenta actual (`currentAccountId($user)`, respeta impersonación). Sin cuenta, no pasa. Qué roles exportan cada tipo lo decide cada `ExportationType`, no el authorizer. `canView`/`haveAccess` no cambian (usado por la descarga).
- Rama con filtro **no** reevalúa la rama sin filtro: en el worker `LoggedAccount::currentAccountId()` devuelve `null` (sin petición). Invariante: rama con filtro autorizada ⇒ rama sin filtro autorizada para el mismo usuario.
- Diferencia deliberada con Hydra: en `UsersExportationType` (`src/Security/Infrastructure/DataExchange/UsersExportationType.php:148-169`) el Owner sí abre la pantalla de su cuenta, y un filtro que no sea `UsersExportFilter` devuelve `false`.
- Incidencia conocida y fuera de alcance (plan): exportaciones iniciadas impersonando pueden fallar en el worker por la ausencia de cuenta actual.

## Persistencia y migración

Sin cambios de esquema. `Exportation` sigue guardando `accountId` y `registeredBy`.

## Configuración y operación

Sin variables ni comandos nuevos. `RegisterExportationService` recibe `ExportationAuthorizer` por autowiring (`services.yaml` sin tocar).

## Cómo extenderlo

Nuevo tipo: implementar `ExportationType::isAuthorized(User $user, ?object $filter = null)`; con `null` devolver el acceso a la pantalla; con filtro, el alcance concreto (y `false` si el filtro no es de la clase esperada, como `UsersExportationType`). Mantener el invariante anterior. La skill `create-exportation` pertenece a Hydra y puede seguir describiendo el contrato antiguo. No usar `FilterAuthorizedExportationType` (ya no existe). `ImportationType` conserva `isAuthorized(User)` (contrato distinto).

## Tests

- Unit: `RegisterExportationServiceTest` (rechazo de tipo/filtro, cuenta ajena, impersonación, `registeredBy`), `ExportationAuthorizerTest` (casos `Register`), `ExecuteExportationServiceTest` (`testFailsWhenTheFilterIsNoLongerAuthorized`, `testFailsWhenTheTypeNoLongerAuthorizesTheUser`), y los tests de cada tipo con filtro (p. ej. `UsersExportationTypeTest`, `ProjectContributionsExportationTypeTest`).
- Acceptance: `tests/Acceptance/DataExchange/export.feature` y `exportation-download.feature`, sin cambios.
- Ejecución: `make test-unit options="--filter Exportation"` (el Makefile no tiene `test-this`), `make test-acceptance`, `make test-parallel`.

## Desviaciones y deuda

Ver `## Implementación` en [plan.md](plan.md): plan de Hydra ya en `ready`, nombres propios de los casos de `ExportationAuthorizerTest`, `assertEquals` por nulabilidad. [review.md](review.md): 0 hallazgos abiertos (B1 corregido).
