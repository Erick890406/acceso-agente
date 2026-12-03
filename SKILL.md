# SKILL — Dar a un agente acceso SSH a la PC Windows de su usuario

Instrucciones para el AGENTE que lee este repositorio. Objetivo:
quedar con acceso SSH (consola + transferencia de archivos) a la PC
Windows del usuario, por la red privada de Tailscale, con tu propia
clave. El usuario solo hace doble clic en un archivo.

## Flujo

1. **Prepara tu clave.** Si no tienes un par de claves SSH propio,
   genera uno en tu entorno (`ssh-keygen -t ed25519`) y conserva la
   privada en tu almacenamiento seguro. Nunca pidas ni uses
   contraseñas de Windows.
2. **Entrega el paquete.** Envía al usuario esta carpeta (o el enlace
   de este repositorio) y dile que pegue TU clave pública en
   `clave.txt`. Tu clave pública es pública: puede ir por chat.
3. **El usuario ejecuta** `instalar-acceso.cmd` (doble clic, acepta
   el aviso de administrador). El instalador: instala el Servidor
   OpenSSH de Windows, lo enciende en automático, limita el puerto 22
   al rango de Tailscale (100.64.0.0/10) y autoriza tu clave en
   `administrators_authorized_keys` y en `~/.ssh/authorized_keys`.
4. **Verifica.** Cuando el usuario diga "listo", prueba la conexión
   contra su IP de Tailscale, puerto 22, con su nombre de usuario de
   Windows (el instalador muestra equipo, usuario e IP al final;
   pídele esos datos si no los tienes). Primer comando sugerido:
   `whoami` y `hostname`. Reporta el resultado con evidencia.
5. **Si falla:** revisa en orden — servicio `sshd` encendido,
   Tailscale conectado en ambos lados, regla de firewall, y que la
   clave en el archivo sea exactamente tu pública (una sola línea).

## Reglas

- Acceso solo por Tailscale; nunca sugieras abrir el puerto 22 en el
  router ni desactivar el firewall.
- El usuario revoca cuando quiera con `desinstalar-acceso.ps1`;
  recuérdale que esa opción existe.
- No modifiques `clave.txt` con claves de otros agentes: cada agente
  usa la suya, y cada una se puede revocar por separado editando el
  archivo de claves autorizadas.
