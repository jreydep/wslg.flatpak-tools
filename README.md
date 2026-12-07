# WSLg Flatpak Tools

![Language](https://img.shields.io/badge/Language-Python%20%7C%20PHP%20%7C%20Bash-blue.svg?style=flat-square)
![Year](https://img.shields.io/badge/Year-2026-lightgrey.svg?style=flat-square)
![License](https://img.shields.io/badge/License-GPLv3-green.svg?style=flat-square)

> _"Bridging user-level Flatpak apps and dark/light themes seamlessly with Windows 11 WSLg."_

Colección de utilidades ligeras para integrar aplicaciones **Flatpak** instaladas a nivel de usuario (`--user`) dentro de **WSLg (Windows Subsystem for Linux GUI)** en Windows 11: sincronización de accesos directos `.desktop` e iconos en el Menú Inicio de Windows y cambio rápido entre tema claro y oscuro.

---

## Estructura del repositorio

```text
wslg.flatpak-tools/
├── wslg-flatpak-sync.php
├── wslg-flatpak-sync.py
├── wslg-flatpak-theme.sh
├── LICENSE
└── README.md
```

---

## Uso

### 1. Sincronización de accesos directos e iconos (`wslg-flatpak-sync`)

Disponible en dos implementaciones equivalentes (**Python 3.9+** y **PHP CLI 8.0+**) para entornos donde uno de los dos intérpretes ya esté presente:

- Genera entradas `.desktop` minimalistas y localizadas según `$LANG` en `~/.local/share/applications/` para evitar que el parser de WSLg descarte archivos extensos.
- Exporta los iconos SVG/PNG de Flatpak a PNG `256x256` en `/usr/share/icons/hicolor/256x256/apps/` y crea enlaces simbólicos en `/usr/share/applications/`.

#### Requisitos

- **Python 3.9+** o **PHP CLI 8.0+**
- **`librsvg2-bin`** (`rsvg-convert`) para convertir iconos vectoriales SVG a PNG
- Permisos **`sudo`** para escribir en `/usr/share/`

#### Ejecución

```bash
# Usando la versión en Python
chmod +x wslg-flatpak-sync.py
./wslg-flatpak-sync.py

# O usando la versión en PHP
chmod +x wslg-flatpak-sync.php
./wslg-flatpak-sync.php
```

---

### 2. Cambio de tema claro/oscuro (`wslg-flatpak-theme.sh`)

Configura `GTK_THEME`, `ADW_DEBUG_COLOR_SCHEME` y `org.gnome.desktop.interface color-scheme` dentro del _sandbox_ de Flatpak para forzar el modo oscuro o claro en WSLg.

#### Ejecución

```bash
chmod +x wslg-flatpak-theme.sh

# Aplicar tema oscuro o claro a todas las apps Flatpak de usuario
./wslg-flatpak-theme.sh dark
./wslg-flatpak-theme.sh light

# Aplicar tema solo a una aplicación concreta
./wslg-flatpak-theme.sh dark org.gnome.Nautilus
```

---

## Autoría y Licencia

Desarrollado por **Jorge Antonio Rey de Piño** en 2026.  
Distribuido bajo la licencia **[GNU General Public License v3.0 (GPL-3.0)](LICENSE)**.
