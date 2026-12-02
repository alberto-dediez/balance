# Corrección de los hallazgos de la auditoría de seguridad de diciembre de 2026 — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-02 · **Bounded Contexts:** `Security`, `Library`, `DataExchange` (más `config/packages`)
- **Migración:** ninguna. **Hallazgos corregidos:** S1, S2, S5, S6, S7, S8, S9, S10, S11 (S3 y S4 quedan fuera como riesgo aceptado).

## Qué hace y por qué

La auditoría `security-reviewer` del 2026-12-01 confirmó once vulnerabilidades (`S1`…`S11`). Este cambio corrige nueve sin tocar el esquema: todo se resuelve en autorización, cabeceras HTTP, configuración de firewalls y limitadores de Symfony. Cada corrección lleva un test que reproduce el escenario de explotación. Los identificadores `S1`…`S11` son los del informe y se conservan en los nombres de las decisiones del plan.

Resumen por hallazgo:

| Id | Problema | Solución |
|---|---|---|
| S1 | Un Owner podía exportar los usuarios de todas las cuentas | `ExportationType::isAuthorized()` recibe el filtro y el sujeto de `Action::Export` se construye con la cuenta del filtro; `RegisterExportationService` autoriza además `Action::Register` con `ExportationAuthorizer` |
| S2 | HTML/SVG subidos se servían inline desde el origen de la aplicación (XSS almacenado) | Lista blanca de tipos inline; el resto, `attachment`; `nosniff` y CSP siempre |
| S5 | El firewall `api` guardaba el token en sesión (el token revocado seguía valiendo con la cookie) | `stateless: true` en `api_login` y `api` |
| S6 | Cambiar o recuperar la contraseña no cerraba las demás sesiones | Huella `crc32c` del hash guardada en la sesión y comparada en `isEqualTo()` |
| S7 | OTP de 6 dígitos limitados solo por IP y con contador reiniciable | Limitadores por usuario (`two_factor_user`) y por firmante (`signature_otp_signer`) |
| S8 | Inyección de fórmulas en XLSX/CSV exportados | `SpreadsheetWriter` escribe como texto los valores que empiezan por `= + - @ \t \r` |
| S9 | El flujo antiguo de firma reescribía `signed.pdf` de una solicitud ya firmada | Guardas de estado en `SignDocumentService` antes de tocar el fichero |
| S10 | El GET de edición de un archivo mostraba metadatos de otra cuenta | `Action::Edit` autorizada antes de renderizar |
| S11 | `POST /recover-password` sin limitación | Limitadores por IP y por nombre de usuario |

Las decisiones de diseño (por qué no hay columna nueva, por qué limitadores de Symfony, qué se acepta como riesgo) están en la tabla *Decisiones tomadas* de `plan.md`.

## Mapa de piezas

| Fichero | Rol | Estado |
|---|---|---|
| `src/DataExchange/Domain/Model/Exportation/ExportationType.php` | Contrato `isAuthorized(User $user, ?object $filter = null): bool` | modificado |
| `src/DataExchange/Application/Exportation/Register/RegisterExportationService.php` | Pasa el filtro a `isAuthorized()` y autoriza `Action::Register` | modificado |
| `src/DataExchange/Application/Exportation/ExportationAuthorizer.php` | `canRegister()` solo comprueba la cuenta | modificado |
| `src/Security/Infrastructure/DataExchange/UsersExportationType.php` | Sujeto con la cuenta del filtro; se retira `CurrentAccountIdProvider` del constructor | modificado |
| `src/DataExchange/Infrastructure/Persistence/Writer/SpreadsheetWriter.php` | Neutraliza fórmulas (S8) | modificado |
| `src/Library/Infrastructure/UI/Web/Media/SafeInlineMimeTypes.php` | Lista blanca de tipos inline | nuevo |
| `src/Library/Infrastructure/UI/Web/Media/StreamMediaTrait.php` | `attachment`/`inline`, `nosniff`, CSP | modificado |
| `src/Changelog/Infrastructure/UI/Web/Admin/ChangelogEntry/StreamManualTrait.php` | Añade `X-Content-Type-Options: nosniff` | modificado |
| `src/Library/Infrastructure/UI/Web/Media/EditController.php` | Autoriza `Action::Edit` también en GET (S10) | modificado |
| `config/packages/security.yaml` | `stateless: true` en `api_login` y `api` | modificado |
| `src/Security/Infrastructure/Symfony/Security/SecurityUser.php` | `__serialize()`, `isEqualTo()` con huella, `eraseCredentials()` vacío y `#[\Deprecated]` | modificado |
| `src/Security/Infrastructure/UI/Web/ChangePasswordController.php` | Reinicia la sesión del propio usuario tras el cambio | modificado |
| `config/packages/rate_limiter.yaml` | Cuatro limitadores nuevos y pool de test | modificado |
| `src/Security/Infrastructure/Symfony/DependencyInjection/services.yaml` | Cablea los limitadores por nombre (`@limiter.*`) | modificado |
| `src/Security/Infrastructure/UI/Web/TwoFactorLoginController.php` | Limitador por usuario | modificado |
| `src/Security/Infrastructure/UI/Web/Public/SignatureEnvelope/OtpController.php`, `.../Public/SignatureRequest/OtpController.php` | Limitador por firmante | modificado |
| `src/Security/Application/SignatureRequest/Sign/SignDocumentService.php` | Guardas `isSigned()` / `isExpired()` | modificado |
| `src/Security/Infrastructure/UI/Web/Public/SignatureRequest/SignDocumentController.php` | Captura `SignatureRequestNotPendingException` | modificado |
| `src/Security/Infrastructure/UI/Web/RecoverPasswordController.php` | Limitadores de recuperación | modificado |
| `.claude/skills/create-exportation/SKILL.md` | La plantilla construye el sujeto con la cuenta del filtro | modificado |

Tests nuevos: `tests/Unit/Security/Infrastructure/DataExchange/UsersExportationTypeTest.php`, `tests/Unit/Library/Infrastructure/UI/Web/Media/SafeInlineMimeTypesTest.php`, `tests/Unit/Security/Infrastructure/Symfony/Security/SecurityUserTest.php`, `tests/Unit/DataExchange/Infrastructure/Persistence/Writer/SpreadsheetWriterTest.php`, `tests/Acceptance/Security/session-invalidation.feature`, `tests/Acceptance/Security/api-stateless.feature`.

## Modelo de dominio

No cambia ningún agregado, evento ni mapping. Solo se amplía el contrato de aplicación `ExportationType::isAuthorized()`, cuya semántica pasa a ser: sin filtro, ¿puede el usuario abrir la pantalla de exportación de este tipo?; con filtro, ¿puede exportar ese alcance?

Invariante nueva (S1): quien no es Admin ni SuperAdmin nunca registra una exportación de usuarios cuyo filtro no fije su cuenta actual (`currentAccountId()`). Tabla de decisión (`UsersExportationType::isAuthorized()`, `UserAuthorizer::canList()`):

| Ejecutor (rol efectivo) | Filtro | Resultado |
|---|---|---|
| Admin / SuperAdmin | cualquiera, también ninguno | permitido |
| Owner (cuenta A) | ninguno, «Todas las cuentas» o cuenta B | denegado |
| Owner (cuenta A) | cuenta A | permitido (solo alcanzable llamando al servicio) |
| User | cualquiera | denegado |

## Flujo de una operación

### S1 — Registrar una exportación

1. `ExportController` (`src/DataExchange/Infrastructure/UI/Web/Export/ExportController.php:33`) llama a `denyUnlessTypeAllowed()` en GET y POST. Ese método (`Export/AuthorizeTrait.php:43-48`) invoca `isAuthorized($user)` **sin filtro**: el sujeto no tiene cuenta, `canList()` solo pasa a Admin y SuperAdmin, y el resto recibe 403. El controlador y el trait no cambian.
2. `RegisterExportationService::__invoke()` (`RegisterExportationService.php:36-79`):
   - `:44` `isAuthorized($user, $request->filter)`; si es `false` lanza `\RuntimeException('Export type not allowed')`.
   - `:48` construye `new Exportation(id: ..., accountId: $request->accountId)` sin `registeredBy`.
   - `:50` `ExportationAuthorizer::denyUnlessCanDoThat($exportation, Action::Register, $user)`: patrón de `RegisterImportationService`.
   - `:54-64` registra, persiste y despacha `ExecuteExportationRequest` diferido con prioridad `LOW`.
3. `UsersExportationType::isAuthorized()` (`UsersExportationType.php:127-137`) construye un `User` sujeto cuya `accountId` es la de `$filter->account` (o `null`) y consulta `UserAuthorizer::canDoThat($subject, Action::Export, $user)`. `UserAuthorizer::canExport()` sigue delegando en `canList()` (`UserAuthorizer.php:62-65`), que compara la cuenta del sujeto con la cuenta actual (`:24-36`).
4. `ExportationAuthorizer::canRegister()` (`ExportationAuthorizer.php:15-27`) ya no pasa por `haveAccess()`: Admin y SuperAdmin pasan; el resto, solo si `accountId` de la exportación es su cuenta actual. El rol lo decide cada `ExportationType`, por eso funcionan las exportaciones abiertas a `User` de las plataformas derivadas.
5. `ExportController` ya captura `\Throwable` (`:71`) y muestra el flash «No se ha podido iniciar la exportación.».

### S2 — Servir un archivo de la biblioteca

`Media/ShowController` (`library_media_show`) y `Media/Public/ShowController` (`library_media_public_show`) usan `StreamMediaTrait::streamFile()` (`StreamMediaTrait.php:13-46`):

- `:28` `$inline = !$asAttachment && SafeInlineMimeTypes::allows($response->mimeType)`. `allows()` (`SafeInlineMimeTypes.php:17-22`) compara en minúsculas y sin parámetros (`; charset=...`) contra `INLINE` (png, jpeg, gif, webp, avif, bmp, pdf, mp4, webm, ogg, mpeg, wav, `text/plain`). SVG y HTML no están: se descargan.
- `:37` siempre `X-Content-Type-Options: nosniff`.
- `:38-43` siempre `Content-Security-Policy`: para `application/pdf` sin `sandbox` y con `object-src 'self'` (para que lo muestre el visor del navegador); para el resto `default-src 'none'; ... sandbox`. `ContentSecurityPolicyListener` (`src/Shared/Infrastructure/Symfony/Event/ContentSecurityPolicyListener.php`) no pisa una CSP ya presente en la respuesta.
- `?download=1` (`$asAttachment`) fuerza `attachment` con cualquier tipo. Las miniaturas y el avatar siguen funcionando: un `<img>` ignora `Content-Disposition`.
- No se restringe la subida: `UploadMediaType` no cambia.

### S5 — API sin sesión

`config/packages/security.yaml`: `api_login` y `api` declaran `stateless: true`, así que `ContextListener` no guarda ni restaura el token. Sin cabecera `Authorization` la petición es anónima, de modo que un token de API revocado (`ApiTokenJwtDecodedListener` solo comprueba la revocación al decodificar el JWT) deja de valer de inmediato.

### S6 — Invalidar sesiones al cambiar la contraseña

- `SecurityUser::__serialize()` (`SecurityUser.php:34-43`) guarda `password` como `hash('crc32c', hash)` si no está vacío; en la sesión nunca queda el hash real.
- `eraseCredentials()` (`:28-29`) queda vacío con `#[\Deprecated]` (deprecado desde Symfony 7.3): antes vaciaba `password` tras autenticar y habría hecho que toda comparación fallase.
- `isEqualTo()` (`:57-70`): además de identificador y roles, exige que el usuario refrescado sea `PasswordAuthenticatedUserInterface`, que `$this->password` no sea `''` (sesión anterior al despliegue: se cierra) y que coincida con la huella del hash refrescado o con el hash en claro (objeto aún sin serializar).
- `ChangePasswordController` (`:64-68`) recarga el usuario y llama a `Security::login(new SecurityUser($reloadedUser), 'form_login', 'main', [new TwoFactorVerifiedBadge()])` para que el propio usuario siga con la sesión sin repetir el 2FA. No lo hace si `LoggedUser::isImpersonated()`: el `SwitchUserToken` se sustituiría por una sesión directa del usuario impersonado; en ese caso la sesión se cierra en la siguiente petición.
- La recuperación por email (`RecoverPasswordController::recoverPassword`) no cambia: se usa sin sesión.

### S7 — Limitadores por entidad atacada

- `TwoFactorLoginController` (`:81-92`): tras el limitador por IP (`two_factor_code`), consume `two_factor_user` con clave `(string) $user->id()`; ambos devuelven 429 «Demasiados intentos. Por favor espere.». Se consume tanto al verificar como en `resend`.
- `Public/SignatureEnvelope/OtpController` (`:70`) y `Public/SignatureRequest/OtpController` (`:67`): en el POST, tras `signature_token` (IP), consume `signature_otp_signer` con clave `hash('sha256', $token)`. El `GET` de la pantalla no lo consume.
- Ambos topes son 10 por hora, ventana deslizante (`rate_limiter.yaml:11-18`).

### S8 — Fórmulas en exportaciones

`SpreadsheetWriter::cell()` (`SpreadsheetWriter.php:53-62`): cualquier cadena no vacía que empieza por `FORMULA_PREFIXES` (`= + - @ \t \r`) se escribe como `StringCell` (texto) en XLSX y con `'` antepuesto en CSV. Números, booleanos, `null` y el resto de cadenas pasan por `Cell::fromValue()`. El formato se guarda en `open()` y se limpia en `close()`.

### S9 — Firma antigua ya firmada

`SignDocumentService::__invoke()` (`SignDocumentService.php:41-47`), antes de calcular `$destinationPath` (`:49`):

- `isSigned()` → `SignatureAlreadySignedException`;
- `isExpired()` → `SignatureRequestNotPendingException`.

`SignDocumentController` (`:54-57`) responde 404 con `invalid.html.twig` ante `SignatureTokenInvalidException|SignatureRequestNotPendingException` y redirige a `public_sign_view` ante `SignatureAlreadySignedException`. La barrera de dominio de `SignatureRequest::sign()` se mantiene como segunda línea. Se usa `isExpired()` y no `!isPending()` porque la solicitud pasa a `Viewed` al abrir el documento y la guarda literal impedía firmar (ver *Desviaciones*).

### S10 — Editar un archivo ajeno

`Media/EditController.php:59-60` llama a `denyUnlessCanDoThat($media, Action::Edit, $user)` dentro del `try` que ya traduce `UnauthorizedActionException` a 403, **antes** de `EditTrait::edit()` y del render, por lo que GET y POST quedan protegidos.

### S11 — Recuperar contraseña

`RecoverPasswordController::recoverToken()` (`:44-52`) con el formulario válido consume `password_recovery_ip` (clave IP, 5 cada 15 minutos) y `password_recovery_username` (clave `mb_strtolower($username)`, 3 por hora). Si cualquiera rechaza, no se llama a `RecoverTokenService` y se renderiza la misma pantalla `thanks.html.twig`, sin revelar el bloqueo. Los limitadores se inyectan en el constructor y se cablean en `services.yaml:232-235`.

## Autorización y ámbito

- **Exportaciones:** Admin y SuperAdmin pasan siempre; Owner solo con filtro de su cuenta actual (y solo por servicio, no hay pantalla para él); User, nunca para usuarios. Se usan roles y cuenta **efectivos** (`CurrentRolesProvider`, `CurrentAccountIdProvider`): un SuperAdmin que impersona una cuenta pasa a ser Owner y pierde la pantalla de exportación de usuarios mientras impersona.
- **Biblioteca:** `MediaAuthorizer` con `Action::Edit` en el GET de edición. La visibilidad Public sigue pudiéndola marcar cualquier rol.
- **Sesiones, OTP y recuperación:** no hay roles; los topes son por entidad atacada, no por IP.
- **Fuera de alcance, riesgo aceptado:** S3 (un rol inferior puede actuar sobre uno superior en `UserAuthorizer::canEdit/canRemove` y `ApiTokenAuthorizer`) y S4 (el selector de medios eleva la visibilidad con solo `View`).

## Persistencia y migración

Sin cambios de mapping ni migración. Los contadores de los limitadores viven en la caché de Symfony. Las exportaciones de usuarios ya generadas, los HTML/SVG ya subidos y los `signed.pdf` ya reescritos no se revisan (decisión del plan).

## Configuración y operación

| Limitador (`config/packages/rate_limiter.yaml`) | Política | Clave |
|---|---|---|
| `two_factor_user` | 10 / 1 hora | id de usuario |
| `signature_otp_signer` | 10 / 1 hora | sha256 del token |
| `password_recovery_ip` | 5 / 15 minutos | IP |
| `password_recovery_username` | 3 / 1 hora | usuario en minúsculas |

- En `when@test` los cuatro usan el pool `rate_limiter_test.cache`, un `FilesystemAdapter` con directorio por worker (`%kernel.cache_dir%/rate_limiter%env(default::TEST_TOKEN)%`, `rate_limiter.yaml:60-66`); los de IP preexistentes (`signature_token`, `two_factor_code`) siguen en 500/min. `SystemContext::resetRateLimiters()` (`tests/Acceptance/Shared/SystemContext.php:34-37`) borra ese directorio al empezar cada escenario.
- Los limitadores se cablean con `@limiter.<nombre>` en `services.yaml` (`:123`, `:132`, `:229`, `:234`) y no con el alias de autowiring `RateLimiterFactory $xLimiter`, deprecado desde Symfony 7.3.
- Al desplegar caen todas las sesiones web una vez (S6) y los clientes de API que dependieran de la cookie dejan de funcionar (S5): conviene desplegar fuera del horario de uso.
- Probar a mano el visor de PDF de la biblioteca en Chrome, Firefox y Safari con la nueva CSP. Si alguno falla, se quita la CSP solo para `application/pdf` conservando `nosniff`.
- Plataformas derivadas: cualquier `ExportationType` propio debe cambiar la firma a `isAuthorized(User $user, ?object $filter = null)`; de lo contrario, error fatal de compatibilidad al cargar la clase.
- Bloqueo legítimo: quien conozca un usuario, un enlace de firma o un nombre de usuario puede agotar el tope y bloquear una hora al legítimo (aceptado para S7 y S11; en S11 la pantalla de agradecimiento oculta el bloqueo).
- Secretos versionados, `trusted_hosts`, webhook de SendGrid sin firma y SSO de Microsoft con tenant `common` quedan como comprobaciones manuales de producción (*Fuera de alcance* del plan).

## Cómo extenderlo

- **Nuevo `ExportationType`:** implementar `isAuthorized(User $user, ?object $filter = null)`; construir el sujeto con la cuenta **del filtro** (nula si no hay filtro o no fija cuenta) y delegar en el authorizer de la entidad, no con `$user->accountId()`. Si el filtro no tiene campo de cuenta, `rows()` debe aplicar la cuenta guardada en la `Exportation`. Está recogido en `.claude/skills/create-exportation/SKILL.md`.
- **Nuevo punto de entrada a exportaciones (API, asistente):** pasar siempre por `RegisterExportationService`; es el que aplica filtro y `Action::Register`.
- **Servir contenido subido por usuarios:** reutilizar `StreamMediaTrait` o aplicar el mismo trío (lista blanca inline, `nosniff`, CSP). Barrido: `git grep -n "ContentDisposition::inline\|headers->set('Content-Type'" src`. Para añadir un tipo inline seguro, añadirlo a `SafeInlineMimeTypes::INLINE`; nunca HTML, SVG ni `application/xhtml+xml`.
- **Nuevo firewall con token (`jwt`, `json_login`, token propio):** debe ser `stateless: true`.
- **Nuevo generador de código corto (`random_int(100000, 999999)`):** hoy solo `OtpChallenge` y `TwoFactorChallenge`, ambos cubiertos; uno nuevo necesita su limitador por entidad (clave que no sea la IP).
- **Nuevo limitador:** declararlo en `rate_limiter.yaml` y su versión de `when@test` con `cache_pool: rate_limiter_test.cache`, y cablearlo por nombre en `services.yaml`.
- **Nuevo escritor de ficheros tabulares:** debe neutralizar los prefijos de fórmula igual que `SpreadsheetWriter`. La neutralización vive en el writer y no en `Username::PATTERN` para cubrir todos los tipos de exportación.
- **Trampas:** `eraseCredentials()` ya no vacía `password` (no reintroducirlo, rompería `isEqualTo()`); `SecurityUser` también se serializa dentro de `SwitchUserToken` y de `TwoFactorToken` (`TwoFactor/TwoFactorToken.php`), y las features de impersonación y 2FA son la red de seguridad.

## Tests

Unitarios (`make test-unit options="--filter Xxx"`):

- `UsersExportationTypeTest`: Admin/SuperAdmin pasan con y sin filtro; Owner sin filtro, sin cuenta o de otra cuenta, denegado; Owner con su cuenta, permitido; SuperAdmin impersonando con filtro sin cuenta, denegado; User, denegado.
- `RegisterExportationServiceTest`: incluye `testTheRequestFilterReachesTheType` y `testTypeDeniesTheExportationByTheRequestFilter` (usan el nuevo argumento `?\Closure $authorization` y `receivedFilter()` de `FakeExportationType`), más los casos por rol y cuenta con `ExportationAuthorizerMother`.
- `ExportationAuthorizerTest` (`Action::Register` sin `registeredBy`), `SafeInlineMimeTypesTest`, `SpreadsheetWriterTest` (en XLSX comprueba que el XML de la hoja no tiene nodos `<f>` y que `42` sigue numérico; en CSV, el apóstrofo), `SignDocumentServiceTest`, `SecurityUserTest`.

Aceptación (`make test-acceptance options="tests/Acceptance/.../x.feature"`): `DataExchange/export.feature` (Owner 403 en GET y POST, sin exportación creada), `Library/media-public.feature`, `media-download.feature` y `media-edit.feature`, `Security/api-stateless.feature`, `session-invalidation.feature`, `login-two-factor.feature`, `signature-envelope-otp.feature`, `signature-request-sign-view.feature` y `recover-password.feature`. Se adaptaron dos escenarios previos de `media-edit.feature` que abrían como User el formulario de un archivo ajeno. Pasos nuevos: `the response header :header should contain :value`, `I stop sending the bearer token`, `the response should not set a session cookie`, `I send a :method request to :path handled by the firewall`, `the password of :username is changed to :password`, `signature request :id is signed`, `the signed document of signature request :id is unchanged`, `there are :count exportations`, `media :name with id :id of account :account uploaded by :username exists`, `:count emails with subject :subject were sent to :address`.

Verificación registrada en `review.md` (revisión 3): `make phpstan` y `make cs` sin errores; `make test-parallel` con 704 escenarios y 2732 tests unitarios en verde.

## Desviaciones y deuda

Declaradas en `## Implementación` de [plan.md](plan.md) y revisadas en [review.md](review.md) (0 hallazgos abiertos):

- S9 usa `isExpired()` en lugar de `!isPending()` (el estado `Viewed` es legítimo para firmar).
- S6 no reinicia la sesión si el usuario está impersonado.
- S11: los limitadores van en el constructor y `services.yaml`, no inyectados en el método como decía el plan (corrección B2 de la review).
- B1 (descartado por el usuario): cambiar la contraseña desde el perfil registra en la auditoría un `UserLogged` por el re-login.
- Q1 (aceptado): el límite por nombre de usuario permite bloquear en silencio la recuperación de un tercero.
- Deuda previa no corregida: `SecurityUser.php:9` importa `PHPUnit\Framework\assertNotEmpty` en producción; comentario inline en `RecoverPasswordController.php:61`; PHPDoc con prosa en `ExportationType.php`; el `GET` de `Public/SignatureRequest/OtpController` no consume `signature_token`; `Public/SignatureEnvelope/StreamDocumentController` y `Public/SignatureRequest/StreamDocumentController` no envían `nosniff`.
