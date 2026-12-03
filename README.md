# Acceso Agente — acceso SSH a tu PC para tu agente de IA

Paquete para darle a tu agente (Muse u otro) acceso por consola a tu
PC con Windows, de forma segura: red privada de Tailscale + clave
pública. Sin contraseñas y revocable en cualquier momento.

## Para la persona (3 pasos)

1. **Tené Tailscale instalado y conectado** en esta PC
   (https://tailscale.com/download) y en la misma cuenta que tu agente.
2. **Pedile a tu agente su clave pública** y pegala en `clave.txt`
   (reemplazando el texto que trae). O dejá que el instalador te la
   pida al ejecutarse.
3. **Doble clic en `instalar-acceso.cmd`** y aceptá el aviso de
   administrador. Cuando diga LISTO, avisale a tu agente.

Si Windows bloquea el archivo por venir de internet: clic derecho →
Propiedades → marcar **Desbloquear** → Aceptar.

## Para quitar el acceso

Doble clic en `desinstalar-acceso.ps1` (clic derecho → Ejecutar con
PowerShell): detiene el servicio SSH y desactiva todas las claves.

## Qué hace el instalador (transparencia)

Todo el código es texto legible en `instalar-acceso.ps1`:

- Instala el componente oficial **Servidor OpenSSH** de Windows.
- Lo enciende y lo deja en arranque automático.
- Limita el firewall: el puerto 22 solo acepta conexiones desde el
  rango de Tailscale (100.64.0.0/10). Nada queda expuesto a internet.
- Escribe la clave pública en
  `C:\ProgramData\ssh\administrators_authorized_keys` (y en
  `%USERPROFILE%\.ssh\authorized_keys`) con los permisos que exige
  Windows.
- Muestra al final el nombre del equipo, tu usuario y tu IP de
  Tailscale: esos tres datos son los que tu agente necesita.

## Extra: GUI de Windows para tu agente (carpeta `gui/`)

El acceso SSH da consola, pero Windows aísla esa sesión del escritorio.
La carpeta `gui/` trae **Nexa GUI v1**: un agente en PowerShell que corre
dentro de tu sesión y obedece comandos que tu agente deja por SSH, para
que pueda **ver tu pantalla (capturas) y usar mouse y teclado** —
capturas, clics, escritura, abrir programas y enfocar ventanas — sin
abrir ningún puerto nuevo (todo viaja por SSH/Tailscale).

- Instalación: primero el acceso SSH de arriba, después doble clic en
  `gui/instalar-gui.cmd`. Queda en `C:\nexa-gui\` y arranca solo al
  iniciar sesión (tarea programada `NexaGUI`).
- Límites: necesita tu sesión iniciada y desbloqueada; no opera la
  pantalla segura de administrador (UAC) ni la de bloqueo.
- Para quitarlo: `gui/desinstalar-gui.ps1`.
- Detalle completo en `gui/LEEME-GUI.md`; el cliente que usa el agente
  de IA es `gui/nexa_gui.py`.

## Requisitos

- Windows 10/11 (probado en Windows 11 Pro 24H2).
- Una cuenta con permisos de administrador.
- Tailscale en la misma red (tailnet) que el agente.
