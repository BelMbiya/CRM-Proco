"""
Enregistrement de la voix off d'un guide, phrase par phrase, au micro de ce poste.

    python docs/guides-video/fabrication/record.py docs/guides-video/fabrication/scenes/06-poste-d-appel.json

Pour chaque étape : la phrase s'affiche ; Entrée pour démarrer, Entrée pour arrêter. Ensuite :
Entrée = suivante · r = recommencer · e = écouter · q = quitter (les prises gardées restent).
Les prises vont dans docs/guides-video/voix/{slug}/{nn}.wav (une par étape) ; render.py les utilise
à la place de la voix de synthèse. Relancer le script ne refait que les étapes sans prise
(option --tout pour tout refaire, --etape 3 pour une seule).

Micro : le premier micro « USB » trouvé, sinon le premier micro ; --micro "nom exact" pour choisir.
Conseils : pièce calme, micro à une main de la bouche, ton posé ; un blanc d'une seconde au début
et à la fin est retiré au rendu, inutile de se presser.
"""

from __future__ import annotations

import argparse
import json
import os
import re
import shutil
import subprocess
import sys
import wave
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
VOICES = ROOT / "docs" / "guides-video" / "voix"
def find_ffmpeg() -> str:
    """ffmpeg : variable FFMPEG, sinon le PATH, sinon la copie locale (.outils/, ignorée par Git)."""
    local = Path(__file__).resolve().parent / ".outils" / "ffmpeg.exe"
    return os.environ.get("FFMPEG") or shutil.which("ffmpeg") or str(local)


FFMPEG_DEFAULT = find_ffmpeg()


def microphones(ffmpeg: str) -> list[str]:
    out = subprocess.run([ffmpeg, "-hide_banner", "-list_devices", "true", "-f", "dshow", "-i", "dummy"],
                         capture_output=True, text=True, encoding="utf-8", errors="replace").stderr
    return re.findall(r'"([^"]+)" \(audio\)', out)


def record(ffmpeg: str, mic: str, target: Path) -> None:
    target.parent.mkdir(parents=True, exist_ok=True)
    proc = subprocess.Popen(
        [ffmpeg, "-v", "error", "-y", "-f", "dshow", "-i", f"audio={mic}", "-ac", "1", "-ar", "48000", str(target)],
        stdin=subprocess.PIPE,
    )
    input("  ● Enregistrement… (Entrée pour arrêter) ")
    proc.communicate(b"q")  # « q » : ffmpeg termine proprement le fichier


def seconds(path: Path) -> float:
    with wave.open(str(path)) as w:
        return w.getnframes() / w.getframerate()


def play(path: Path) -> None:
    subprocess.run(["powershell", "-NoProfile", "-Command",
                    f"(New-Object Media.SoundPlayer '{path}').PlaySync()"], check=False)


def main() -> None:
    p = argparse.ArgumentParser()
    p.add_argument("scenario", type=Path)
    p.add_argument("--ffmpeg", default=str(FFMPEG_DEFAULT))
    p.add_argument("--micro")
    p.add_argument("--tout", action="store_true", help="refaire toutes les étapes")
    p.add_argument("--etape", type=int, help="ne refaire que cette étape (1, 2, …)")
    a = p.parse_args()

    spec = json.loads(a.scenario.read_text(encoding="utf-8"))
    mics = microphones(a.ffmpeg)
    if not mics:
        sys.exit("Aucun micro trouvé.")
    mic = a.micro or next((m for m in mics if "usb" in m.lower()), mics[0])
    print(f"\nGuide : {spec['title']}\nMicro : {mic}\n")

    folder = VOICES / spec["slug"]
    total = len(spec["scenes"])
    for i, scene in enumerate(spec["scenes"], start=1):
        take = folder / f"{i:02d}.wav"
        if a.etape and i != a.etape:
            continue
        if take.exists() and not (a.tout or a.etape):
            continue
        while True:
            print(f"— Étape {i} / {total} —\n  « {scene['narration']} »")
            input("  Entrée pour démarrer ")
            record(a.ffmpeg, mic, take)
            print(f"  Prise : {seconds(take):.1f} s")
            choice = input("  Entrée = suivante · r = recommencer · e = écouter · q = quitter : ").strip().lower()
            while choice == "e":
                play(take)
                choice = input("  Entrée = suivante · r = recommencer · e = écouter · q = quitter : ").strip().lower()
            if choice == "r":
                continue
            if choice == "q":
                print("Arrêt : les prises gardées sont conservées.")
                return
            break
        print()

    missing = [i for i in range(1, total + 1) if not (folder / f"{i:02d}.wav").exists()]
    print("Toutes les étapes sont enregistrées." if not missing else f"Étapes sans prise : {missing}")


if __name__ == "__main__":
    main()
