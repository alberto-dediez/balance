# Impersonación de usuarios configurable, auditada y sin firma — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Revisión:** `review.md` · **Implementado:** 2026-12-03 · **Bounded Contexts:** `Security`, `Shared`

## Qué hace y por qué

La suplantación de usuario es el `switch_user` de Symfony (`?_switch_user=<username>`). Quién puede suplantar
pasa a configurarse por plataforma con `USER_IMPERSONATOR_ROLES`; el valor de hydra (`ROLE_SUPER_ADMIN`)
mantiene el comportamiento anterior.

El firewall aplica ahora la misma regla que pinta el botón: `UserAuthorizer::canImpersonate`. Antes el
firewall exigía `ROLE_ALLOWED_TO_SWITCH` e ignoraba al usuario destino.

Además se registran el inicio y el fin de la suplantación, los comandos diferidos conservan al suplantador y,
mientras se suplanta, se bloquean la firma, la solicitud de firmas y el cambio de credenciales. No hay cambios
de esquema. Las decisiones y su justificación están en la tabla *Decisiones tomadas* de `plan.md`.

Conviene no confundirla con la **suplantación de cuenta** (`ImpersonatedAccount`). Solo el bloqueo de firma
afecta a las dos.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Shared / Application | `src/Shared/Application/CurrentImpersonation/CurrentSessionImpersonationProvider.php` | Puerto: `isImpersonatingUser()`, `hasActiveImpersonation()` | nuevo |
| Security / Application | `src/Security/Application/Impersonation/ImpersonationGuard.php` | Guardas que usan los casos de uso | nuevo |
| Security / Application | `src/Security/Application/User/UserImpersonationPolicy.php` | Roles autorizados a suplantar | nuevo |
| Security / Application | `src/Security/Application/User/UserAuthorizer.php` | Regla de quién suplanta a quién | modificado |
| Security / Domain | `src/Security/Domain/Model/SignatureRequest/SigningWhileImpersonatingException.php` | Firma bloqueada | nuevo |
| Security / Infrastructure | `src/Security/Infrastructure/Symfony/Security/CurrentSessionImpersonation.php` | Adaptador del puerto | nuevo |
| Security / Infrastructure | `src/Security/Infrastructure/Symfony/Security/UserImpersonationVoter.php` | Resuelve `CAN_SWITCH_USER` | nuevo |
| Security / Infrastructure | `src/Security/Infrastructure/Symfony/Event/UserImpersonationStarted.php`, `UserImpersonationEnded.php` | Eventos de sesión | nuevos |
| Security / Infrastructure | `src/Security/Infrastructure/Symfony/Event/UserImpersonationListener.php` | Publica inicio y fin desde `SwitchUserEvent` | nuevo |
| Security / Infrastructure | `src/Security/Infrastructure/Symfony/Event/LogoutEventListener.php` | Publica el fin al cerrar sesión suplantando | modificado |
| Security / Infrastructure | `src/Security/Infrastructure/Symfony/DependencyInjection/services.yaml` | Parámetro, alias y argumento de la política | modificado |
| Security / UI | `src/Security/Infrastructure/UI/Web/Admin/SignatureEnvelope/RegisterController.php` | 403 antes de pintar el alta de firma | modificado |
| Security / UI | `src/Security/Infrastructure/UI/Web/Public/Signature{Request,Envelope}/*Controller.php` (7) | Página 403 de firma bloqueada | modificados |
| Shared / Infrastructure | `src/Shared/Infrastructure/Messenger/DeferredMessage.php`, `DeferredCommandMessenger.php`, `DeferredMessageHandler.php` | Transporte y restauración del suplantador | modificados |
| Configuración | `.env`, `config/packages/security.yaml` | `USER_IMPERSONATOR_ROLES`, `role: CAN_SWITCH_USER` | modificados |
| Plantillas | `templates/security/public/sign/impersonating.html.twig` | Aviso de firma bloqueada | nuevo |
| Plantillas | `templates/security/admin/events/detail/security.userImpersonation{Started,Ended}.html.twig` | Texto del Registro | nuevas |
| Plantillas | `templates/components/Topbar/Profile.html.twig` | Oculta los accesos a credenciales | modificado |
| Traducciones | `translations/messages+intl-icu.{es,en}.xlf` | 4 cadenas nuevas | modificados |

Casos de uso con guarda: ver *Autorización y ámbito*.

## Modelo de dominio

No cambia ningún agregado.

**Excepción.** `SigningWhileImpersonatingException` (`\DomainException`, sin argumentos). La lanza
`ImpersonationGuard::denySigningWhileImpersonating()` y la usan los dos flujos de firma.

**Eventos** (`extends InfrastructureEvent`; se publican con `DomainEventPublisher`, sin
`recordApplyAndPublish` porque no cambian ningún agregado):

| Evento (`eventName`) | Payload | `aggregateRootId()` |
|---|---|---|
| `userImpersonationStarted` | `impersonatedUserId`, `impersonatorId` | usuario suplantado |
| `userImpersonationEnded` | `impersonatedUserId`, `impersonatorId` | usuario suplantado |

**Política.** `UserImpersonationPolicy` (`UserImpersonationPolicy.php:17-43`) recorta cada valor, ignora los
vacíos y solo admite `ROLE_ADMIN` y `ROLE_SUPER_ADMIN`. Cualquier otro lanza `\InvalidArgumentException`.
Sin argumentos equivale a `[ROLE_SUPER_ADMIN]`.

**Regla de suplantación** (`UserAuthorizer.php:64-77`):

1. Se deniega si el destino no está activo (cuenta desactivada), está eliminado o es el propio actor.
2. Un actor `SuperAdmin`, con ese rol configurado, suplanta a cualquiera.
3. Un actor `Admin`, con ese rol configurado, solo suplanta a usuarios sin rol `Admin` ni `SuperAdmin`.
4. En cualquier otro caso se deniega.

Matices:

- Los roles del **actor** se leen con `userHasRole()` (roles efectivos). Los del **destino**, con
  `$subject->hasRole()` (roles propios). Es intencionado.
- `userHasRole()` es literal. Con `USER_IMPERSONATOR_ROLES=ROLE_ADMIN`, un super administrador que no tenga
  además el rol `Admin` no puede suplantar.
- Durante una suplantación de cuenta los roles efectivos son `[Owner, User]`
  (`CurrentRoles.php`), así que no se puede suplantar a ningún usuario.

## Flujo de una operación

### Entrar, cambiar y salir

```mermaid
sequenceDiagram
    participant N as Navegador
    participant F as SwitchUserListener (Symfony)
    participant V as UserImpersonationVoter
    participant L as UserImpersonationListener
    participant R as RecordEventSubscriber
    N->>F: ?_switch_user=usuario
    F->>V: CAN_SWITCH_USER (destino)
    V->>V: UserAuthorizer::canDoThat(destino, Impersonate, actor)
    F->>L: SwitchUserEvent (SwitchUserToken)
    L->>R: userImpersonationStarted
    N->>F: ?_switch_user=_exit
    F->>L: SwitchUserEvent (token original)
    L->>R: userImpersonationEnded
    L->>L: LoggedUser::reset()
```

- **Voter** (`UserImpersonationVoter.php:29-45`). Toma el actor **del token que recibe**, no de `LoggedUser`,
  que cachea por petición y en un cambio directo devolvería al suplantado. Deniega si no encuentra al actor o
  al destino.
- **Listener** (`UserImpersonationListener.php:20-61`). Si el token del evento es un `SwitchUserToken` es una
  entrada. Si no, es una salida y el suplantado es el usuario del token que aún está en sesión. Si alguno no es
  `SecurityUser`, no publica.
- **`reset()`** (`UserImpersonationListener.php:60`). Va **después** de publicar la salida. Sin él, en un
  cambio directo A → B el inicio de B quedaría a nombre de A.
- **Cambio directo.** Symfony sale primero y entra después: se registran `Ended` y `Started`. Si la entrada se
  deniega, la salida ya se ha producido.
- **Cierre de sesión** (`LogoutEventListener.php:25-38`). Con `SwitchUserToken` publica
  `UserImpersonationEnded` antes de `UserLoggedOut`.
- **Suplantación de cuenta previa.** `ExitAccountImpersonationOnUserSwitch` la cierra en cada cambio.

Cómo queda en `recorded_event`:

| Momento | `userId` | `impersonatorId` |
|---|---|---|
| Inicio | suplantador | `null` |
| Fin (`_exit`, cambio directo o logout) | suplantado | suplantador |

### Comandos diferidos

1. `DeferredCommandMessenger.php:41-46` añade `getImpersonatorOrNull()?->id()` como cuarto argumento de los
   tres tipos de mensaje.
2. `DeferredMessageHandler.php:36-40` fuerza el usuario y, si hay suplantador, `forceImpersonator()`. Si el
   suplantador ya no existe, queda `null` y el comando se ejecuta igual.
3. El `finally` limpia ambos (`:51-53`).

Los mensajes encolados antes del cambio siguen procesándose: `DeferredMessage::impersonatorId()` devuelve
`?? null`.

Consecuencia: en el worker, `isImpersonatingUser()` es `true` mientras se ejecuta un mensaje con suplantador,
así que las guardas también se aplican a lo que ese comando invoque.

### Firma pública

Cada uno de los ocho servicios llama a `denySigningWhileImpersonating()` como **primera instrucción**, antes de
buscar el token: no se publica ningún evento ni se envía ningún código. Los controladores capturan la excepción
y devuelven `@security/public/sign/impersonating.html.twig` con estado 403, también en el flujo `/signing/…`.

En `SignDocumentController` un POST sin token CSRF válido se rechaza antes de llegar al servicio.

### Alta de una solicitud de firma

`RegisterController.php:45-56` comprueba la guarda justo después de `denyAccessUnlessGranted` y antes de crear
el formulario: GET y POST devuelven 403 y no se sube ningún fichero. La guarda de
`RegisterSignatureEnvelopeService` se mantiene como defensa en profundidad (hallazgo M1 de `review.md`).

## Autorización y ámbito

`ImpersonationGuard` ofrece dos comprobaciones:

| Método | Se dispara con | Lanza |
|---|---|---|
| `denyWhileImpersonatingUser($subject, $action)` | suplantación de usuario | `UnauthorizedActionException` |
| `denySigningWhileImpersonating()` | suplantación de usuario **o** de cuenta | `SigningWhileImpersonatingException` |

**Guarda de usuario** (después del `denyUnlessCanDoThat`):

- `User/RequestTwoFactorEnrolment`, `ConfirmTwoFactorEnrolment`, `CancelTwoFactorEnrolment`,
  `DisableTwoFactor`
- `User/ChangePassword`
- `ApiToken/Register`
- `SignatureRequest/Register`, `SignatureEnvelope/Register`

**Guarda de firma:**

- `SignatureRequest/RecordView`, `SendOtp`, `VerifyOtp`, `Sign`
- `SignatureEnvelope/View`, `SendOtp`, `VerifyOtp`, `Sign`

**Alcance real que conviene conocer:**

- La guarda de usuario no mira el sujeto. `DisableTwoFactorService` también lo usa
  `Admin/User/ResetTwoFactorController`, así que suplantando a un administrador no se puede "Restablecer
  segundo factor" a **otro** usuario (403).
- Revocar tokens de API no está bloqueado (`RevokeApiTokenService` no usa la guarda).
- La recuperación pública de contraseña no está bloqueada.
- No se bloquean la verificación pública de firmas ni la descarga de documentos completados.
- El resto de acciones del usuario suplantado siguen permitidas y quedan registradas.
- El asistente ya estaba desactivado durante la suplantación (`AssistantAccess`).

**Interfaz.** El botón "Suplantar" (`templates/security/admin/users/list.html.twig:35-37`) usa
`is_authorized('impersonate')`, es decir, la misma regla que el firewall. `Profile.html.twig:38-70` oculta
"Cambiar contraseña", "Segundo factor" y "Tokens de API" con `IS_IMPERSONATOR`.

## Persistencia y migración

Sin migración ni columnas nuevas. Se reutiliza `RecordedEvent::impersonatorId` (columna `impersonator_id`).

## Configuración y operación

| Pieza | Valor |
|---|---|
| `.env` | `USER_IMPERSONATOR_ROLES=ROLE_SUPER_ADMIN` (CSV; vacío = nadie) |
| Parámetro | `app.user_impersonator_roles: '%env(csv:USER_IMPERSONATOR_ROLES)%'` |
| `services.yaml` | `UserImpersonationPolicy.$impersonatorRoles`; alias de `CurrentSessionImpersonationProvider` |
| `security.yaml` | `switch_user: { role: CAN_SWITCH_USER }`; `ROLE_SUPER_ADMIN: ROLE_ADMIN` |

- En entornos que definan las variables fuera de `.env` hay que añadir `USER_IMPERSONATOR_ROLES`.
- `%env(...)%` se resuelve en ejecución. Un valor inválido o una variable ausente **no** hacen fallar la
  compilación ni el despliegue: el error salta al atender peticiones que construyen la política.
- `ROLE_ALLOWED_TO_SWITCH` desaparece. Un proyecto derivado que lo use en plantillas o en `access_control`
  tiene que sustituirlo.
- Los workers de Messenger deben reiniciarse con el despliegue para ejecutar el handler nuevo.
- No hay comandos, colas, tareas programadas, correos ni notificaciones nuevas. No se avisa al suplantado.

## Cómo extenderlo

**Bloquear otra acción durante la suplantación de usuario:**

1. Inyecta `ImpersonationGuard` en el servicio.
2. Llama a `denyWhileImpersonatingUser()` justo después del `denyUnlessCanDoThat`, con el mismo sujeto y la
   misma `Action`.
3. En el controlador, convierte `UnauthorizedActionException` en `createAccessDeniedException()`.
4. Si el alta pasa por `RegisterTrait`, comprueba la guarda **en el controlador, antes del formulario**: el
   trait captura cualquier `\Exception` y la convierte en "Error inesperado".
5. Oculta el acceso en la plantilla si procede y añade el test `testDeniedWhileImpersonatingUser`.

**Añadir otro paso de firma:** llama a `denySigningWhileImpersonating()` como primera instrucción y captura la
excepción en el controlador junto a `SignatureTokenInvalidException`.

**Permitir administradores en una plataforma:** `USER_IMPERSONATOR_ROLES=ROLE_SUPER_ADMIN,ROLE_ADMIN`.

**Trampas:**

- No renombrar el puerto a `CurrentImpersonationProvider`: ese nombre ya existe con otro contenido.
- No tocar el constructor de `AbstractAuthorizer`. En tests, pasa la política con argumento con nombre:
  `new UserAuthorizer(impersonationPolicy: …)` o `UserAuthorizerMother::withImpersonatorRoles()`.
- No mover el `reset()` del listener antes de publicar la salida.
- `switch_user` sigue siendo un GET sin CSRF (fuera de alcance del plan); el riesgo crece al habilitar
  administradores.

## Tests

**Unitarios:**

- `UserImpersonationPolicyTest`, `UserAuthorizerTest` (matriz de roles)
- `ImpersonationGuardTest`, `CurrentSessionImpersonationTest`
- `UserImpersonationVoterTest`, `UserImpersonationListenerTest`, `LogoutEventListenerTest`
- `DeferredCommandMessengerTest`, `DeferredMessageHandlerTest`
- Los 16 servicios con guarda (doble `StubCurrentSessionImpersonationProvider`)

**Behat** (`tests/Acceptance/Security/`):

- `user-impersonate.feature` (permisos, registro, cambio directo, logout)
- `user-impersonate-signature.feature` (bloqueo de firma y de solicitudes)
- `user-impersonate-credentials.feature` (2FA, tokens, contraseña y menú)

```bash
make test-unit options="--filter Impersonat"
make test-acceptance options="tests/Acceptance/Security/user-impersonate.feature"
make test-acceptance options="tests/Acceptance/Security/user-impersonate-signature.feature"
make test-acceptance options="tests/Acceptance/Security/user-impersonate-credentials.feature"
```

**Huecos:**

- La configuración con administradores se cubre solo con tests unitarios.
- Ningún escenario comprueba que el inicio y el fin se **vean** en alguna pantalla: el paso
  `an event :eventName is recorded for user :username` consulta el repositorio.

## Desviaciones y deuda

- **Historial del usuario.** El criterio 3 de `plan.md` pide que el inicio y el fin aparezcan también en el
  historial del suplantado. Los eventos se guardan con su `aggregateRootId`, pero
  `Admin/User/HistoryController::allowedEventNames()` (`:33-45`) no incluye `userImpersonationStarted` ni
  `userImpersonationEnded`, así que **la pantalla "Histórico" no los muestra**. Solo se ven en el Registro.
  No figura en `review.md`.
- Un fin de sesión por caducidad no registra `userImpersonationEnded`.
- `RegisterSignatureRequestService` no tiene entrada web ni API en hydra: su guarda es preventiva.
- `RegisterTrait` captura cualquier `\Exception` (deuda declarada en `plan.md`, sin corregir).
- `RecordEventSubscriber` sigue en `Domain` con dependencias de infraestructura y de tests.
- El resto de desviaciones está en `## Implementación` de [`plan.md`](plan.md). En [`review.md`](review.md) no
  queda ningún hallazgo abierto (M1, B1 y B2 corregidos).
