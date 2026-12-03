# Nexa GUI — ojos y manos de Nexa en tu escritorio de Windows

**El problema:** por SSH Nexa entra a la *consola* de tu PC, pero Windows
aísla esa sesión del escritorio que vos ves. Por eso Nexa no podía ver
tu pantalla ni hacer clic en apps de escritorio.

**La solución (v1):** un agente chico en PowerShell que corre *dentro de
tu sesión* (la que sí tiene pantalla) y obedece comandos que Nexa deja
como archivos JSON. Todo viaja por la conexión SSH/Tailscale que ya
existe: **no se abre ningún puerto nuevo**.

## Qué puede hacer Nexa con esto
- `screenshot` — ver tu pantalla (PNG que Nexa recoge y mira)
- `click` / `dblclick` / `rightclick` en coordenadas
- `type` / `key` — escribir texto y teclas/atajos (Enter, Tab, Ctrl+S…)
- `launch` — abrir un programa
- `windows` — listar las ventanas abiertas
- `focus` — traer una ventana al frente

## Instalación
Doble clic en `instalar-gui.cmd` (o dejá que Nexa lo instale por SSH).
Crea la tarea programada **NexaGUI**, que arranca el agente cada vez
que iniciás sesión. Carpeta de trabajo: `C:\nexa-gui\`.

## Límites honestos
- Necesita tu sesión **iniciada y desbloqueada**: con la pantalla de
  bloqueo o el aviso de administrador (UAC) en pantalla segura, el
  agente no ve ni hace clic ahí — eso es de Windows, no del agente.
- Nexa ve capturas sueltas, no video en vivo: captura → decide → actúa.
- Vos revocás cuando quieras con `desinstalar-gui.ps1`.

## Del lado de Nexa
`nexa_gui.py` envía el comando por SCP/SSH, espera el resultado en
`outbox` y baja la captura. Uso:
`python3 nexa_gui.py screenshot` · `python3 nexa_gui.py click 500 300`
