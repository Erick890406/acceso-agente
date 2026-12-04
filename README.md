# Acceso Agente — tu agente de IA controla tu PC, como un agente local

Suite completa para que un agente que vive en la nube (Muse u otro)
trabaje en tu PC con Windows **igual que un agente instalado en local**:
consola, archivos, pantalla, mouse y teclado, y hasta los Android
conectados a la PC. Todo sobre la red privada de Tailscale, solo con
clave pública, sin puertos abiertos a internet y revocable cuando quieras.

## La suite (5 piezas)

1. **Acceso SSH** (este paquete) — consola completa: comandos, archivos,
   servicios, compilar y ejecutar proyectos en tu PC.
2. **Nexa GUI** (carpeta `gui/`) — el agente ve tu pantalla (capturas) y
   usa mouse y teclado dentro de tu sesión.
3. **Nexa Files** (carpeta `nexa-files/`) — explorador web + API con
   token: archivos, consola, editor, búsqueda global en la PC
   (instantánea con Everything; sin él, modo compatible), multimedia
   con FFmpeg, convertidor con cola y compresor de imágenes (v2.6.1).
4. **Red privada Tailscale** — el transporte seguro entre el agente y
   tu PC; nada queda expuesto a internet.
5. **Puente Android (ADB)** — desde tu PC, el agente llega a tu teléfono
   y tablet: instalar APKs, pasar archivos, capturas y registros.

Y el `SKILL.md` de la raíz le enseña a cualquier agente a instalarlo
todo con la frase: «instalá este repositorio».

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
