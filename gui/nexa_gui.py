#!/usr/bin/env python3
"""Cliente de Nexa (lado VM): envia un comando al Nexa GUI Agent de la PC
de Erick por SSH/SCP (via el proxy Tailscale, puerto 3130) y recoge el
resultado y la captura. Uso:
  nexa_gui.py screenshot
  nexa_gui.py click 500 300
  nexa_gui.py type "hola"
  nexa_gui.py key "{ENTER}"
  nexa_gui.py launch notepad.exe
  nexa_gui.py windows
  nexa_gui.py focus "Chrome"
"""
import json, subprocess, sys, time, uuid, pathlib

HOME = pathlib.Path.home()
KEY = str(HOME / ".ssh/id_ed25519")
PROXY = f"python3 {HOME}/workspace/nexa-pc/tools/connect.py %h %p"
HOST = "Erick@100.119.35.5"
SSH = ["ssh", "-i", KEY, "-o", "IdentitiesOnly=yes", "-o", "BatchMode=yes",
       "-o", f"ProxyCommand={PROXY}", HOST]
SCP = ["scp", "-i", KEY, "-o", "IdentitiesOnly=yes", "-o", "BatchMode=yes",
       "-o", f"ProxyCommand={PROXY}"]
OUT = HOME / "workspace/nexa-gui/capturas"
OUT.mkdir(parents=True, exist_ok=True)

def main():
    action = sys.argv[1]
    cmd = {"action": action}
    if action in ("click", "dblclick", "rightclick"):
        cmd["x"], cmd["y"] = int(sys.argv[2]), int(sys.argv[3])
    elif action == "type":
        cmd["text"] = sys.argv[2]
    elif action == "key":
        cmd["keys"] = sys.argv[2]
    elif action == "launch":
        cmd["program"] = sys.argv[2]
    elif action == "focus":
        cmd["title"] = sys.argv[2]

    cid = uuid.uuid4().hex[:12]
    local = OUT / f"{cid}.json"
    local.write_text(json.dumps(cmd))
    subprocess.run(SCP + [str(local), f"{HOST}:C:/nexa-gui/inbox/{cid}.json"], check=True)

    result = OUT / f"{cid}.result.json"
    for _ in range(40):
        time.sleep(0.5)
        r = subprocess.run(SCP + [f"{HOST}:C:/nexa-gui/outbox/{cid}.result.json", str(result)],
                           capture_output=True)
        if r.returncode == 0:
            break
    else:
        print("sin respuesta del agente (¿esta instalado y la sesion desbloqueada?)")
        return 1
    data = json.loads(result.read_text(encoding="utf-8-sig"))
    print(json.dumps(data, ensure_ascii=False))
    if action == "screenshot" and data.get("ok"):
        png = OUT / f"{cid}.png"
        subprocess.run(SCP + [f"{HOST}:C:/nexa-gui/outbox/{cid}.png", str(png)], check=True)
        print(f"captura: {png}")
    return 0

if __name__ == "__main__":
    sys.exit(main())
