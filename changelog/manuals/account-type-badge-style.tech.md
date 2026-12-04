# Color del badge del tipo de cuenta en `AccountType` — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-03 · **Bounded Contexts:** `Security`

## Qué hace y por qué

El listado de cuentas de administración (`/{_locale}/admin/accounts`) muestra el tipo de cada cuenta con un badge de color. La clase CSS de ese badge la expone ahora el propio enum con `AccountType::style()`; antes la decidía un mapa `type_colors` declarado en la plantilla.

Así, un tipo de cuenta nuevo no obliga a tocar la plantilla, y cualquier otra pantalla que muestre el tipo puede reutilizar la misma clase. El patrón es el de `ApiTokenStatus::style()` y `SignatureRequestStatus::style()`. La motivación (evitar conflictos al mergear en las plataformas derivadas que añaden tipos) y las alternativas descartadas están en la tabla «Decisiones tomadas» de `plan.md`.

El cambio es una refactorización: las clases CSS resultantes son las mismas que antes. No hay cambios de esquema, eventos, traducciones, rutas ni configuración.

## Mapa de piezas

| Capa | Fichero | Rol | Cambio |
|---|---|---|---|
| Dominio | `src/Security/Domain/Model/Account/AccountType.php` | `style()` devuelve la clase del badge de cada caso | modificado |
| Plantilla | `templates/security/admin/accounts/list.html.twig` | Pinta `element.type.style`; ya no declara `type_colors` | modificado |
| Tests | `tests/Unit/Security/Domain/Model/Account/AccountTypeTest.php` | `testStyleOfStandard()`, `testStyleOfConsultant()` | modificado |
| Documentación | `.claude/ARCHITECTURE.md` («Badges, formatos y traducción») | `style()` en el enum como forma preferente de colorear badges de enums | modificado |

## Modelo de dominio

`AccountType` (`AccountType.php:7-10`) es un enum con backing `string`: `Standard` y `Consultant`.

`style()` (`AccountType.php:20-26`):

| Caso | Valor devuelto | Color de texto / fondo en tema claro |
|---|---|---|
| `Standard` | `bg-secondary-subtle text-secondary` | `#c3d300` / `#f6f8d9` |
| `Consultant` | `bg-info-subtle text-info` | `#46caeb` / `#e1f5fa` |

Los colores salen del tema (`assets/styles/variables/_variables.scss:29,31,60,62`), donde `secondary` es un verde lima, no el gris de Bootstrap por defecto. En tema oscuro cambian los fondos (`assets/styles/variables/_variables-dark.scss:11,13`).

El `match` no tiene `default`, igual que el de `flag()` (`AccountType.php:12-18`): un caso nuevo sin su brazo es un `match` no exhaustivo que PHPStan señala y que, en ejecución, lanzaría `\UnhandledMatchError`.

## Flujo del listado

1. `GET /{_locale}/admin/accounts` (ruta `admin_accounts`) llega a `src/Security/Infrastructure/UI/Web/Admin/Account/ListController.php`.
2. El filtro `ListAccountsType` (`src/Security/Infrastructure/Symfony/Form/ListAccountsType.php`) ofrece `type` como `EnumType` de `AccountType`, con el dominio de traducción `accountType`.
3. `ListAccountsService` devuelve las cuentas y el controlador renderiza `@security/admin/accounts/list.html.twig`.
4. Por cada fila (`list.html.twig:32`):

```twig
<span class="badge {{ element.type.style }}">{{ element.type.value | trans({}, 'accountType') }}</span>
```

`element.type` resuelve `Account::type()` y `.style` llama a `AccountType::style()`. El texto sigue saliendo del catálogo `translations/accountType+intl-icu.{es,en}.xlf` (en español, «Estándar» y «Consultora»).

El listado de cuentas es la única plantilla que pinta el tipo como badge. El filtro y los formularios de alta y edición muestran el nombre del tipo sin color.

## Autorización y ámbito

Sin cambios. `ListController` exige `ROLE_ADMIN` (`#[IsGranted]`) y `AccountAuthorizer::canList()` (`src/Security/Application/Account/AccountAuthorizer.php`) solo admite `Admin` y `SuperAdmin`, resueltos con los roles efectivos. No hay feature flag.

## Persistencia y migración

Ninguna. El tipo se sigue guardando en la columna `type` (`Account.Account.orm.xml:18`); el color no se persiste.

## Configuración y operación

Nada que configurar. Sin comandos, colas, tareas programadas, correos ni notificaciones.

## Cómo extenderlo

Para añadir un tipo de cuenta, en lo que afecta al enum y a su presentación:

1. Añadir el caso en `AccountType`.
2. Añadir su brazo en `flag()` y en `style()`. Para el color, usar la forma `bg-{c}-subtle text-{c}` con un color de `$theme-colors` (`_variables.scss:43`).
3. Declarar la clave en `templates/security/translations/accountType.html.twig`, ejecutar `make translation` y traducirla en el catálogo `accountType`.
4. Añadir a `AccountTypeTest` el caso `testStyleOf...` y revisar los tests de `flags()`, que comparan el array completo de indicadores.

La plantilla del listado no se toca. Esta lista no cubre las reglas de negocio que el tipo nuevo pueda necesitar (cambios de tipo, eventos antiguos con booleanos, API): ver el plan `../2026-12-03-accounttype-en-lugar-de-booleanos/`.

Para mostrar el badge en otra pantalla, copiar la línea de la plantilla anterior; no declarar un mapa de colores.

Trampas:

- Una plataforma derivada que conserve el mapa `type_colors` tendrá conflicto en la plantilla al mergear: se resuelve con la versión base (`element.type.style`) y añadiendo el brazo de su tipo en `style()`.
- El resto de badges de enums del proyecto no se han migrado: conviven `badgeColor()` (`EmailLogStatus`, `SystemBackupStatus`) y mapas en plantillas (por ejemplo, `templates/library/media/list.html.twig`). Para badges de enums nuevos, la forma preferente es `style()`.

## Tests

- **Unitarios:** `AccountTypeTest` comprueba la cadena exacta de cada caso (`AccountTypeTest.php:54-62`).

  ```bash
  make test-unit options="--filter AccountTypeTest"
  ```

- **Aceptación:** sin escenarios nuevos. `tests/Acceptance/Security/account-list.feature` renderiza la columna con cuentas de ambos tipos.

  ```bash
  make test-acceptance options="tests/Acceptance/Security/account-list.feature"
  ```

- **Hueco:** ningún escenario comprueba que el HTML del listado lleve la clase de cada tipo; la cadena solo está verificada en el test unitario.

## Desviaciones y deuda

- `plan.md` (`## Implementación`) no declara desviaciones, tareas pendientes ni deuda.
- `review.md` no tiene hallazgos. Señala que el plan cita `ApiTokenStatus::style()` en unas líneas desfasadas y un fallo intermitente de un escenario de `Library` al ejecutar en paralelo, ajeno a este cambio.
- Fuera de alcance por decisión del usuario: migrar a `style()` el resto de badges de enums.

Enlaces: [`plan.md`](plan.md), [`review.md`](review.md).
