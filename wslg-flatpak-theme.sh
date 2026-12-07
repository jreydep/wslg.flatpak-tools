#!/usr/bin/env bash
# ==============================================================================
# wslg-flatpak-theme.sh - Toggle dark/light theme for user Flatpak apps in WSLg
# - --  ---   ------------------------------------------------------------
# Cambia el esquema de color (oscuro o claro) de todas las aplicaciones Flatpak
# instaladas a nivel de usuario (--user) o de una aplicación en concreto.
#
# ¿Qué hace?
# 1. Configura las variables GTK_THEME y ADW_DEBUG_COLOR_SCHEME vía flatpak override.
# 2. Aplica el esquema en dconf/gsettings dentro del sandbox de cada aplicación.
#
# Author:  Jorge Antonio Rey de Piño <operador@gmail.com>
# Date:    07.12.2026 01:57 UTC
# Version: 1.0 - Bash 4+
# License: GNU General Public License v3.0
# ==============================================================================

set -euo pipefail

GREEN="\e[1;32m"
CYAN="\e[1;36m"
YELLOW="\e[1;33m"
RED="\e[1;31m"
RESET="\e[0m"

MODE="${1:-}"
TARGET_APP="${2:-}"

if ! command -v flatpak >/dev/null 2>&1; then
    echo -e "${RED}[ERROR] El comando 'flatpak' no está instalado o no se encuentra en el PATH.${RESET}"
    exit 1
fi

if [[ "$MODE" != "dark" && "$MODE" != "light" ]]; then
    echo -e "${YELLOW}Uso:${RESET} $(basename "$0") [dark|light] [app-id opcional]"
    exit 1
fi

if [[ "$MODE" == "dark" ]]; then
    GTK_VAL="Adwaita:dark"
    ADW_VAL="prefer-dark"
    LABEL="${CYAN}OSCURO (Dark)${RESET}"
else
    GTK_VAL="Adwaita"
    ADW_VAL="prefer-light"
    LABEL="${YELLOW}CLARO (Light)${RESET}"
fi

# Obtener lista de aplicaciones de usuario (o usar la especificada)
if [[ -n "$TARGET_APP" ]]; then
    APPS=("$TARGET_APP")
else
    mapfile -t APPS < <(flatpak list --user --app --columns=application | sed '/^$/d')
fi

if [[ ${#APPS[@]} -eq 0 ]]; then
    echo -e "${RED}No se encontraron aplicaciones Flatpak instaladas a nivel de usuario.${RESET}"
    exit 0
fi

echo -e "Aplicando tema $LABEL a las aplicaciones Flatpak...\n"

for app in "${APPS[@]}"; do
    [[ -z "$app" ]] && continue

    # 1. Aplicar variables de entorno en el override de usuario
    flatpak override --user \
        --env="GTK_THEME=${GTK_VAL}" \
        --env="ADW_DEBUG_COLOR_SCHEME=${ADW_VAL}" \
        "$app"

    # 2. Forzar gsettings dentro del sandbox (silenciando errores si la app no usa dconf)
    flatpak run --command=gsettings "$app" set org.gnome.desktop.interface color-scheme "$ADW_VAL" 2>/dev/null || true

    echo -e "  ${GREEN}✔ ${RESET} $app"
done

echo -e "\n${GREEN}¡Listo!${RESET} Si alguna aplicación estaba abierta, ciérrala y ábrela de nuevo para ver el cambio."
