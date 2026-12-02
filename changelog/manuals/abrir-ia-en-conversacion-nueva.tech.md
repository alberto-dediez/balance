# Abrir el asistente IA en una conversación nueva — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-01 · **Bounded Contexts:** `Assistant` (solo interfaz)

## Qué hace y por qué

Qué conversación pinta el panel del asistente lo decide el navegador: `assistant_panel_controller.js` guarda su id en `localStorage` (`assistant.conversation`) y lo manda al cargar el panel; sin id, `PanelController` pinta la pantalla vacía. El cambio añade dos cosas sobre esa mecánica, sin tocar dominio, aplicación, persistencia ni sistema de atajos compartido:

1. Si el panel se cerró por decisión del usuario y pasan **más de 30 minutos**, al reabrirlo se descarta `assistant.conversation` y se muestra una conversación nueva. La anterior sigue en «Conversaciones».
2. Atajo `Shift+A` que empieza una conversación nueva con el panel cerrado, minimizado o abierto.

La regla vive en el navegador (decisión del plan: evita campo en `Conversation`, caso de uso y migración). Consecuencia: el cierre se recuerda por navegador, no por usuario entre dispositivos.

## Mapa de piezas

| Fichero | Rol | Estado |
|---|---|---|
| `src/Assistant/Infrastructure/UI/Web/Shortcut/AssistantShortcutProvider.php` | Constante `NEW_CONVERSATION_EVENT = 'assistant-new-conversation'` y segundo atajo `KeyCombination::shift('a')`, posición 501 | Modificado |
| `assets/controllers/assistant_panel_controller.js` | Marca de cierre, caducidad, `startNewConversation()` | Modificado |
| `templates/components/Assistant/Panel.html.twig` | Valor `data-assistant-panel-new-conversation-after-minutes-value="30"` y acción `keyboard-shortcuts:assistant-new-conversation@window->assistant-panel#startNewConversation` | Modificado |
| `templates/assistant/panel.html.twig` | `title` del botón: «Nueva conversación (Shift+A)» (`aria-label` intacto) | Modificado |
| `templates/shared/translations/assistant.html.twig` | Referencia de extracción de la etiqueta del atajo (string plano en PHP que `make translation` no detecta) | Modificado |
| `translations/messages+intl-icu.{es,en}.xlf` | Clave «Nueva conversación con el asistente» (EN: «New assistant conversation») | Modificado |
| `.claude/ARCHITECTURE.md` (fila «Atajos de teclado») | `AssistantShortcutProvider` (`A`, `Shift+A`) | Modificado |

## Flujo de una operación

**Marca de cierre** (`assets/controllers/assistant_panel_controller.js`):

- `close()` (`:152-155`) escribe `assistant.closedAt = Date.now()` y llama a `#hide()` (`:652`), que contiene el antiguo cuerpo de `close()` (oculta, borra `assistant.open`, quita minimizado, para el sondeo). Lo invocan el botón «Cerrar» y `toggle()` (`:136`, usado por la tecla `A` y el botón de la barra).
- El fallo de carga de `#loadPanel` llama a `#hide()` (`:769`), no a `close()`: no es decisión del usuario y no deja marca.

**Apertura** (`#show(minimized = false, force = false)`, `:633`): llama a `#startFreshIfClosedLongAgo()` (`:642`), que lee y **siempre borra** la marca, y si `Number.isFinite(closedAt) && Date.now() - closedAt > newConversationAfterMinutesValue * 60000` borra `assistant.conversation` (`:647`). Después muestra, guarda `assistant.open`, fija minimizado y devuelve `#load(force)`. Una marca ilegible (`NaN`) o futura no caduca. El límite es estricto (`>`). `connect()` (`:78`) también pasa por `#show()`, pero un panel abierto no tiene marca (la escribe `close()`, que a la vez borra `assistant.open`), así que navegar con el panel abierto o minimizado nunca cambia de conversación.

**Envío** (`send()`, `:585-589`): tras un POST correcto guarda `assistant.conversation`, borra el borrador y borra la marca **solo si `!this.element.hidden`** (corrección B1 de `review.md`: si se cierra el panel mientras el POST está en vuelo, la marca no se pierde). Cubre el caso de dos pestañas: la que envía tiene el panel visible.

**`Shift+A`**:

1. `AssistantShortcutProvider::shortcuts()` (solo con `AssistantAccess::isGranted()`) lo ofrece; `keyboard_shortcuts_controller.js` compone `shift+a` y lanza `keyboard-shortcuts:assistant-new-conversation` en `window` (ignorado con el foco en un campo de texto o con un modal abierto, por ser un atajo no global).
2. La acción de `Panel.html.twig` llama a `startNewConversation()` (`:221-233`): borra `assistant.conversation` y `assistant.closedAt`; si el panel está oculto, `await #show(false, true)` (carga forzada, para no reutilizar una carga en curso que pinte la conversación anterior); si no, `#setMinimized(false)` y `await #load(true)`. Termina con `#focusInput()`.
3. No toca `assistant.draft`: el borrador se conserva (igual que `newConversation()`, el botón, que no cambia).

## Autorización y ámbito

Sin cambios de authorizer. El atajo solo existe para quien pasa `AssistantAccess::isGranted()` (administradores; no con suplantación ni `Owner`), igual que `A`. Los tests existentes de `Owner` y suplantación comprueban `[]`.

## Persistencia y migración

Sin migración ni cambios de esquema. Estado nuevo solo en `localStorage`: `assistant.closedAt` (ms de `Date.now()`). La escribe `close()`; la borran `#startFreshIfClosedLongAgo()` (al abrir), `send()` con el panel visible y `startNewConversation()`.

## Configuración y operación

El plazo (30 min) es fijo y no configurable: está en `Panel.html.twig` como valor Stimulus (mismo patrón que `interval`) y como `default: 30` en `static values` (`:29`). No hay variables de entorno ni comandos nuevos.

## Cómo extenderlo

- Cambiar el plazo: editar el atributo en `Panel.html.twig`.
- Otro atajo del asistente: añadir un `Shortcut::dispatching(...)` en `AssistantShortcutProvider`, una acción `keyboard-shortcuts:<evento>@window->assistant-panel#metodo` en `Panel.html.twig` y la etiqueta en ES/EN y en `templates/shared/translations/assistant.html.twig`.
- Trampas: `shift+a` no puede repetirse en otro proveedor (`ShortcutLister` lanza `DuplicatedShortcutException`); `assistant_panel_controller.js` y el provider llegan a los proyectos derivados al fusionar `master`, así que no hay que reformatear ni mover. Un cierre nuevo debe pasar por `close()` si ha de contar como cierre del usuario; si no, por `#hide()`.

## Tests

- Unitario: `tests/Unit/Assistant/Infrastructure/UI/Web/Shortcut/AssistantShortcutProviderTest.php` (dos atajos, ids `['a', 'shift+a']`, evento del segundo). `make test-unit options="--filter AssistantShortcutProviderTest"`.
- Behat: `tests/Acceptance/Shared/keyboard-shortcuts-base.feature` (presencia de `shift+a` y su evento para administrador, ausencia para `Owner`, etiqueta ES y EN) y `tests/Acceptance/Assistant/assistant-access.feature` (atributo de 30 min, acción del atajo y `title` del botón). `make test-acceptance options="tests/Acceptance/Assistant/assistant-access.feature"`.
- Hueco: la lógica de caducidad y de `Shift+A` es JavaScript sin tests automáticos (no hay infraestructura); los Behat solo comprueban que los atributos llegan al HTML. La verificación manual (Chrome y Firefox) quedó pendiente para el usuario.

## Desviaciones y deuda

- Etiqueta del atajo referenciada desde `templates/shared/translations/assistant.html.twig` en vez de extraída por `make translation` (declarado en `plan.md`).
- Verificación manual no ejecutada, incluido el caso B1 (enviar con red limitada, cerrar antes de que responda, simular 31 min, reabrir).
- `review.md`: sin hallazgos abiertos (B1 corregido; Q1, que un envío en curso tras «nueva conversación» recarga la anterior, descartada por el usuario y preexistente con el botón).
- Intermitencia ajena: `tests/Acceptance/Library/system-backup-restore.feature:30` en ejecución paralela.
