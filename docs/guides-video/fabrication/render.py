"""
Fabrication d'un guide vidéo du CRM à partir de captures d'écran et d'un scénario JSON.

    python docs/guides-video/fabrication/render.py docs/guides-video/fabrication/scenes/11-repartir-la-liste.json \
        --shots <dossier des captures> --ffmpeg <chemin de ffmpeg>

Produit dans web/public/videos/guide/ : {slug}.mp4 (H.264 + AAC, faststart, 1920×1080), {slug}.vtt
(sous-titres de la voix off), {slug}.jpg (vignette 960×540), et met à jour web/src/features/guide/guides.json
(durée, chapitres). Voix off : les prises enregistrées avec record.py (docs/guides-video/voix/{slug}/), sinon la voix
française de Windows (« Hortense », System.Speech). Aucun service externe.

Scénario : {"slug", "title", "scenes": [{"shot", "focus": [x, y, l, h], "view"?: [x, y, l, h],
"caption", "narration"}]} — coordonnées en pixels de la capture (1920×1080). `focus` est encadré, le reste
assombri ; `view` (facultatif) est la zone affichée, au format 16:9 (calculée autour de `focus` sinon).
⚠️ Données de démonstration uniquement ; flouter toute donnée personnelle AVANT la capture (drive.js « blur »).
"""

from __future__ import annotations

import argparse
import hashlib
import json
import subprocess
import tempfile
import wave
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[3]
OUT = ROOT / "web" / "public" / "videos" / "guide"
VOICES = ROOT / "docs" / "guides-video" / "voix"  # prises de record.py : {slug}/{nn}.wav
MANIFEST = ROOT / "web" / "src" / "features" / "guide" / "guides.json"
LOGO = next((ROOT / "api" / "public" / "images" / "branding").glob("logo-[!d]*.png"), None)

W, H = 1920, 1080
FONT = "C:/Windows/Fonts/segoeui.ttf"
FONT_BOLD = "C:/Windows/Fonts/segoeuib.ttf"
BLUE = (43, 121, 212)
INK = (17, 24, 39)
MUTED = (107, 114, 128)
BG = (245, 248, 250)
PANEL = (30, 36, 51)

TITLE_SECONDS = 4.6  # carte de titre (le premier chapitre commence ici, comme les guides 1 à 10)
GAP_SECONDS = 0.95  # respiration après chaque phrase
FPS = 30


def font(path: str, size: int) -> ImageFont.FreeTypeFont:
    return ImageFont.truetype(path, size)


def title_card(title: str) -> Image.Image:
    img = Image.new("RGB", (W, H), BG)
    d = ImageDraw.Draw(img)
    d.rectangle([0, 0, W, 14], fill=BLUE)
    if LOGO:
        logo = Image.open(LOGO).convert("RGBA")
        logo.thumbnail((420, 230))
        img.paste(logo, ((W - logo.width) // 2, 450 - logo.height), logo)
    f = font(FONT_BOLD, 76)
    d.text((W / 2, 578), title, font=f, fill=INK, anchor="mm")
    d.text((W / 2, 787), "Guide CRM · Proco & Cie", font=font(FONT, 40), fill=MUTED, anchor="mm")
    return img


def fit_view(focus: list[int], size: tuple[int, int]) -> list[float]:
    """Zone 16:9 autour de la cible : marge, zoom maximal ×2, bornée à la capture."""
    x, y, w, h = focus
    sw, sh = size
    vw = max(w * 1.25, (h * 1.4 + 260 * sw / W) * 16 / 9, sw / 1.6)  # zoom ≤ ×1,6 ; bandeau en bas
    vw = min(vw, sw)
    vh = vw * 9 / 16
    if vh > sh:
        vh, vw = sh, sh * 16 / 9
    cx, cy = x + w / 2, y + h / 2 + vh * 0.09  # cible un peu au-dessus du centre (bandeau en bas)
    vx = min(max(cx - vw / 2, 0), sw - vw)
    vy = min(max(cy - vh / 2, 0), sh - vh)
    return [vx, vy, vw, vh]


def scene_frame(shot: Path, focus: list[int], view: list[float] | None, step: int, total: int, caption: str) -> Image.Image:
    src = Image.open(shot).convert("RGB")
    k = src.width / W  # captures en haute densité (×2) : coordonnées du scénario en pixels d'écran
    focus = [v * k for v in focus]
    view = [v * k for v in view] if view else None
    vx, vy, vw, vh = view or fit_view(focus, src.size)
    scale = W / vw
    img = src.crop((round(vx), round(vy), round(vx + vw), round(vy + vh))).resize((W, H), Image.LANCZOS)

    fx, fy, fw, fh = focus
    box = [(fx - vx) * scale - 10, (fy - vy) * scale - 10, (fx + fw - vx) * scale + 10, (fy + fh - vy) * scale + 10]

    shade = Image.new("L", (W, H), 105)  # assombrit tout…
    ImageDraw.Draw(shade).rounded_rectangle(box, radius=16, fill=0)  # …sauf la cible
    img = Image.composite(Image.new("RGB", (W, H), (35, 45, 60)), img, shade.point(lambda v: v))

    d = ImageDraw.Draw(img)
    d.rounded_rectangle(box, radius=16, outline=(255, 255, 255), width=5)
    d.rounded_rectangle([box[0] - 7, box[1] - 7, box[2] + 7, box[3] + 7], radius=22, outline=BLUE, width=8)

    # Bandeau « Étape n / N » + légende courte : en bas, ou en haut si la cible occupe le bas de l'image.
    top = 47 if box[3] > 880 else 910
    mid = top + 57
    d.rounded_rectangle([160, top, 1760, top + 123], radius=28, fill=PANEL)
    pill = f"Étape {step} / {total}"
    pf = font(FONT_BOLD, 34)
    pw = d.textlength(pill, font=pf) + 48
    d.rounded_rectangle([196, mid - 27, 196 + pw, mid + 27], radius=27, fill=BLUE)
    d.text((196 + pw / 2, mid), pill, font=pf, fill=(255, 255, 255), anchor="mm")
    cf = font(FONT, 42)
    text = caption
    while d.textlength(text, font=cf) > 1700 - (226 + pw) and len(text) > 10:
        text = text[:-2].rstrip() + "…"
    d.text((226 + pw, mid), text, font=cf, fill=(255, 255, 255), anchor="lm")
    return img


def speak(text: str, wav: Path) -> float:
    """Voix off française (Windows « Hortense ») ; renvoie la durée en secondes."""
    txt = wav.with_suffix(".txt")
    txt.write_text(text, encoding="utf-8")
    ps = (
        "Add-Type -AssemblyName System.Speech;"
        "$s = New-Object System.Speech.Synthesis.SpeechSynthesizer;"
        "$s.SelectVoice('Microsoft Hortense Desktop'); $s.Rate = 0;"
        f"$s.SetOutputToWaveFile('{wav}');"
        f"$s.Speak([IO.File]::ReadAllText('{txt}', [Text.Encoding]::UTF8)); $s.Dispose()"
    )
    subprocess.run(["powershell", "-NoProfile", "-Command", ps], check=True)
    with wave.open(str(wav)) as w:
        return w.getnframes() / w.getframerate()


def recorded(ffmpeg: str, take: Path, wav: Path) -> float:
    """Prise de voix enregistrée (record.py) : blancs de début et de fin retirés, grondement coupé,
    volume homogène d'une étape à l'autre (EBU R128). Renvoie la durée en secondes."""
    clean = (
        "highpass=f=80,"
        "silenceremove=start_periods=1:start_threshold=-45dB:start_silence=0.15,"
        "areverse,silenceremove=start_periods=1:start_threshold=-45dB:start_silence=0.25,areverse,"
        "loudnorm=I=-16:TP=-1.5:LRA=11"
    )
    run(ffmpeg, "-i", str(take), "-af", clean, "-ar", "24000", "-ac", "1", str(wav))
    with wave.open(str(wav)) as w:
        return w.getnframes() / w.getframerate()


def vtt_time(seconds: float) -> str:
    h, rem = divmod(seconds, 3600)
    m, s = divmod(rem, 60)
    return f"{int(h):02d}:{int(m):02d}:{s:06.3f}"


def run(ffmpeg: str, *args: str) -> None:
    subprocess.run([ffmpeg, "-v", "error", "-y", *args], check=True)


def main() -> None:
    p = argparse.ArgumentParser()
    p.add_argument("scenario", type=Path)
    p.add_argument("--shots", type=Path, required=True)
    p.add_argument("--ffmpeg", default=str(Path(__file__).resolve().parent / ".outils" / "ffmpeg.exe"))
    p.add_argument("--synthese", action="store_true", help="ignorer les prises enregistrées (voix Hortense)")
    p.add_argument("--essai", action="store_true", help="rendu dans un dossier temporaire, guides.json intact")
    a = p.parse_args()

    spec = json.loads(a.scenario.read_text(encoding="utf-8"))
    slug, title, scenes = spec["slug"], spec["title"], spec["scenes"]
    work = Path(tempfile.mkdtemp(prefix=f"guide-{slug}-"))

    segments: list[Path] = []
    cues: list[tuple[float, float, str]] = []
    chapters: list[dict] = []

    # Carte de titre (silence).
    title_png = work / "00.png"
    title_card(title).save(title_png)
    seg = work / "00.mp4"
    run(a.ffmpeg, "-loop", "1", "-t", f"{TITLE_SECONDS}", "-i", str(title_png),
        "-f", "lavfi", "-t", f"{TITLE_SECONDS}", "-i", "anullsrc=r=24000:cl=mono",
        "-r", str(FPS), "-c:v", "libx264", "-pix_fmt", "yuv420p", "-preset", "medium", "-crf", "20",
        "-c:a", "aac", "-b:a", "64k", "-ar", "24000", "-ac", "1", "-shortest", str(seg))
    segments.append(seg)
    clock = TITLE_SECONDS

    for i, sc in enumerate(scenes, start=1):
        png = work / f"{i:02d}.png"
        scene_frame(a.shots / sc["shot"], sc["focus"], sc.get("view"), i, len(scenes), sc["caption"]).save(png)
        wav = work / f"{i:02d}.wav"
        take = VOICES / slug / f"{i:02d}.wav"
        spoken = recorded(a.ffmpeg, take, wav) if take.exists() and not a.synthese else speak(sc["narration"], wav)
        length = spoken + GAP_SECONDS
        seg = work / f"{i:02d}.mp4"
        run(a.ffmpeg, "-loop", "1", "-t", f"{length:.3f}", "-i", str(png), "-i", str(wav),
            "-r", str(FPS), "-c:v", "libx264", "-pix_fmt", "yuv420p", "-preset", "medium", "-crf", "20",
            "-af", f"apad=whole_dur={length:.3f}", "-c:a", "aac", "-b:a", "64k", "-ar", "24000", "-ac", "1",
            "-t", f"{length:.3f}", str(seg))
        segments.append(seg)
        cues.append((clock, clock + spoken, sc["narration"]))
        chapters.append({"start": round(clock, 1), "text": sc["caption"]})
        clock += length

    listing = work / "segments.txt"
    listing.write_text("".join(f"file '{s.as_posix()}'\n" for s in segments), encoding="utf-8")
    out = work / "rendu" if a.essai else OUT
    out.mkdir(parents=True, exist_ok=True)
    mp4 = out / f"{slug}.mp4"
    run(a.ffmpeg, "-f", "concat", "-safe", "0", "-i", str(listing), "-c", "copy", "-movflags", "+faststart", str(mp4))

    vtt = ["WEBVTT", ""]
    for n, (start, end, text) in enumerate(cues, start=1):
        vtt += [str(n), f"{vtt_time(start)} --> {vtt_time(end)}", text, ""]
    (out / f"{slug}.vtt").write_text("\n".join(vtt), encoding="utf-8")

    thumb = Image.open(work / "01.png")
    thumb.thumbnail((960, 540))
    thumb.save(out / f"{slug}.jpg", quality=85)
    if a.essai:
        print(f"essai : {mp4}")
        return

    guides = json.loads(MANIFEST.read_text(encoding="utf-8"))
    # Empreinte du fichier : l'application l'ajoute à l'adresse (?v=…) pour contourner le cache du navigateur.
    version = hashlib.sha256(mp4.read_bytes()).hexdigest()[:10]
    entry = {"slug": slug, "title": title, "durationSeconds": round(clock), "version": version, "chapters": chapters}
    guides = [g for g in guides if g["slug"] != slug] + [entry]
    guides.sort(key=lambda g: g["slug"])
    MANIFEST.write_text(json.dumps(guides, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    print(f"{mp4.name} : {clock:.1f} s, {len(scenes)} étapes")


if __name__ == "__main__":
    main()
