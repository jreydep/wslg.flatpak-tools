#!/usr/bin/env python3
"""
wslg-flatpak-sync.py - Synchronize user Flatpak apps with Windows 11 WSLg
 - --  ---   ------------------------------------------------------------
Sincroniza aplicaciones Flatpak instaladas a nivel de usuario (--user) con
el generador de accesos directos de WSLg en Windows 11.

¿Qué resuelve?
1. WSLg rechaza o ignora archivos .desktop de Flatpak demasiado extensos
   (con decenas de traducciones o bloques [Desktop Action]) o rutas de iconos
   dentro de ~/.local/share/flatpak/.
2. Convierte iconos SVG a PNG (256x256) o copia los PNG existentes a
   /usr/share/icons/hicolor/256x256/apps/ para que WSLg los renderice
   correctamente en el Menú Inicio de Windows.
3. Genera entradas .desktop minimalistas y localizadas según la variable $LANG
   en ~/.local/share/applications/ y crea enlaces simbólicos limpios en
   /usr/share/applications/.

Author:  Jorge Antonio Rey de Piño <operador@gmail.com>
Date:    07.12.2026 01:46 UTC
Version: 1.0 - Python 3.9+
License: GNU General Public License v3.0
"""

import os
import shutil
import subprocess
from pathlib import Path

HOME = Path.home()
FLATPAK_APPS = HOME / ".local/share/flatpak/exports/share/applications"
FLATPAK_ICONS = HOME / ".local/share/flatpak/exports/share/icons/hicolor"
USER_APPS = HOME / ".local/share/applications"
SYS_ICONS = Path("/usr/share/icons/hicolor/256x256/apps")
SYS_APPS = Path("/usr/share/applications")


# - --  ---   ------------------------------------------------------------
def get_lang_candidates() -> list[str]:
    """Obtiene los códigos de idioma activos desde $LANG (ej. ['es_ES', 'es'])."""
    lang = os.environ.get("LANG", "").split(".")[0]
    candidates = []
    if lang:
        candidates.append(lang)
        if "_" in lang:
            candidates.append(lang.split("_")[0])
    return candidates


# - --  ---   ------------------------------------------------------------
def parse_desktop(filepath: Path) -> dict[str, str]:
    """Lee únicamente la sección principal [Desktop Entry] de un archivo .desktop."""
    data: dict[str, str] = {}
    in_main_section = False

    for raw_line in filepath.read_text(encoding="utf-8", errors="ignore").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#"):
            continue
        if line.startswith("["):
            in_main_section = line == "[Desktop Entry]"
            continue
        if not in_main_section or "=" not in line:
            continue

        key, val = line.split("=", 1)
        key = key.strip()
        if key not in data:
            data[key] = val.strip()

    return data


# - --  ---   ------------------------------------------------------------
def get_localized(
    data: dict[str, str], key: str, langs: list[str], fallback: str = ""
) -> str:
    """Devuelve el valor traducido según los candidatos de idioma o el valor base."""
    for lang in langs:
        loc_key = f"{key}[{lang}]"
        if data.get(loc_key):
            return data[loc_key]
    return data.get(key, fallback)


# - --  ---   ------------------------------------------------------------
def prepare_icon(icon_name: str, app_id: str) -> str:
    """Exporta el icono de la app a PNG 256x256 en el directorio global hicolor."""
    dest_png = SYS_ICONS / f"{app_id}.png"
    svg_src = FLATPAK_ICONS / f"scalable/apps/{icon_name}.svg"
    png_256 = FLATPAK_ICONS / f"256x256/apps/{icon_name}.png"
    png_128 = FLATPAK_ICONS / f"128x128/apps/{icon_name}.png"

    if svg_src.exists() and shutil.which("rsvg-convert"):
        subprocess.run(
            [
                "sudo",
                "rsvg-convert",
                "-w",
                "256",
                "-h",
                "256",
                str(svg_src),
                "-o",
                str(dest_png),
            ],
            check=True,
        )
        return str(dest_png)

    for png_src in (png_256, png_128):
        if png_src.exists():
            subprocess.run(
                ["sudo", "cp", "-f", str(png_src), str(dest_png)], check=True
            )
            return str(dest_png)

    return icon_name


# - --  ---   ------------------------------------------------------------
def main() -> None:
    """Procesa todos los archivos .desktop de usuario y los enlaza en /usr/share."""
    if not FLATPAK_APPS.exists():
        print(
            f"\x1b[1;31mNo se encontró el directorio de aplicaciones Flatpak de usuario.\x1b[0m"
        )
        return

    desktop_files = sorted(FLATPAK_APPS.glob("*.desktop"))
    if not desktop_files:
        print(
            f"\x1b[1;31mNo hay aplicaciones Flatpak instaladas a nivel de usuario.\x1b[0m"
        )
        return

    USER_APPS.mkdir(parents=True, exist_ok=True)
    subprocess.run(["sudo", "mkdir", "-p", str(SYS_ICONS)], check=True)

    langs = get_lang_candidates()

    for df in desktop_files:
        info = parse_desktop(df)
        if info.get("NoDisplay", "").lower() == "true":
            continue

        app_id = df.stem
        raw_name = info.get("Name", app_id)
        safe_filename = (
            "".join(c for c in raw_name if c.isalnum() or c in (" ", "-", "_"))
            .strip()
            .replace(" ", "_")
        )

        display_name = get_localized(info, "Name", langs, raw_name)
        comment = get_localized(info, "Comment", langs, "")
        exec_cmd = info.get("Exec", "")
        categories = info.get("Categories", "Utility;")
        icon_raw = info.get("Icon", app_id)

        icon_path = prepare_icon(icon_raw, app_id)

        clean_content = (
            "[Desktop Entry]\n"
            "Type=Application\n"
            f"Name={display_name}\n"
            f"Comment={comment}\n"
            f"Exec={exec_cmd}\n"
            f"Icon={icon_path}\n"
            "Terminal=false\n"
            f"Categories={categories}\n"
        )

        local_desktop = USER_APPS / f"{safe_filename}.desktop"
        local_desktop.write_text(clean_content, encoding="utf-8")

        sys_link = SYS_APPS / f"{safe_filename}.desktop"
        subprocess.run(
            ["sudo", "ln", "-sf", str(local_desktop), str(sys_link)], check=True
        )
        subprocess.run(["sudo", "touch", "-h", str(sys_link)], check=True)
        print(
            f"  ✔  Sincronizado \x1b[1;32m{display_name}\x1b[0m creando \x1b[1;36m{sys_link}\x1b[0m"
        )


# - --  ---   ------------------------------------------------------------
if __name__ == "__main__":
    main()
