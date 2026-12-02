---
title: "Segundo factor también al entrar con SSO"
date: "2026-12-02 14:01"
category: security
summary: "Cuando el acceso con SSO exige verificación en dos pasos, ahora se pide el código por email si la persona no tiene autenticador, y la pantalla respeta el idioma elegido."
published: true
---

## Qué cambia

Cuando está activada la verificación en dos pasos para los accesos con proveedor de identidad (Google, Microsoft o Bioscore), ahora se aplica a todas las personas, no solo a quienes tienen configurada una aplicación autenticadora.

- Si la persona usa la **aplicación autenticadora**, se le sigue pidiendo ese código.
- Si usa el método de **email**, o no tiene ningún método configurado y la verificación es obligatoria, recibe un correo con el **código de acceso** y debe introducirlo para terminar de entrar.
- Si el secreto del autenticador no se puede leer, se le ofrece el código por email como alternativa y se le informa en pantalla de que el autenticador no está disponible.
- Si la verificación es opcional y la persona no tiene método, entra directamente, como hasta ahora.

Además, la pantalla de verificación mantiene el **idioma** con el que la persona inició el acceso con SSO (o, en su defecto, su idioma preferido). Solo se admiten los idiomas habilitados en la plataforma: si se pide uno que no lo está, se usa el idioma por defecto.

## A quién afecta

A todos los perfiles que acceden mediante SSO en plataformas con la verificación en dos pasos para SSO activada.

## Qué conviene saber

- Antes, quien tenía el método de email o ningún método entraba con SSO sin segundo factor; ahora debe introducir el código recibido.
- La cookie de «recordarme» solo se entrega después de superar la verificación.
