#!/usr/bin/env php
<?php
/**
 * wslg-flatpak-sync.php - Synchronize user Flatpak apps with Windows 11 WSLg
 * - --  ---   ------------------------------------------------------------
 * Sincroniza aplicaciones Flatpak instaladas a nivel de usuario (--user) con
 * el generador de accesos directos de WSLg en Windows 11.
 *
 * ¿Qué resuelve?
 * 1. Genera archivos .desktop minimalistas y localizados según $LANG en
 *    ~/.local/share/applications/ evitando desbordamientos del parser de WSLg.
 * 2. Convierte iconos SVG a PNG (256x256) o copia los PNG existentes a
 *    /usr/share/icons/hicolor/256x256/apps/ para que Windows genere los .ico.
 * 3. Crea y refresca los enlaces simbólicos en /usr/share/applications/.
 *
 * Author:  Jorge Antonio Rey de Piño <operador@gmail.com>
 * Date:    07.12.2026 02:20 UTC
 * Version: 1.0 - PHP CLI 8.0+
 * License: GNU General Public License v3.0
 */

declare(strict_types=1);

$home = getenv("HOME") ?: "";
$flatpakApps = "$home/.local/share/flatpak/exports/share/applications";
$flatpakIcons = "$home/.local/share/flatpak/exports/share/icons/hicolor";
$userApps = "$home/.local/share/applications";
$sysIcons = "/usr/share/icons/hicolor/256x256/apps";
$sysApps = "/usr/share/applications";

/**
 * Obtiene los códigos de idioma activos desde $LANG (ej. ['es_ES', 'es']).
 *
 * @return string[]
 */
function getLangCandidates(): array
{
    $lang = explode(".", getenv("LANG") ?: "")[0];
    $candidates = [];

    if ($lang !== "") {
        $candidates[] = $lang;
        if (str_contains($lang, "_")) {
            $candidates[] = explode("_", $lang)[0];
        }
    }

    return $candidates;
}
// - --  ---   ------------------------------------------------------------

/**
 * Lee únicamente la sección principal [Desktop Entry] de un archivo .desktop.
 *
 * @return array<string, string>
 */
function parseDesktop(string $filepath): array
{
    $data = [];
    $inMain = false;

    foreach (
        file($filepath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []
        as $raw
    ) {
        $line = trim($raw);
        if ($line === "" || str_starts_with($line, "#")) {
            continue;
        }
        if (str_starts_with($line, "[")) {
            $inMain = $line === "[Desktop Entry]";
            continue;
        }
        if (!$inMain || !str_contains($line, "=")) {
            continue;
        }

        [$key, $val] = explode("=", $line, 2);
        $key = trim($key);
        if (!isset($data[$key])) {
            $data[$key] = trim($val);
        }
    }

    return $data;
}
// - --  ---   ------------------------------------------------------------

/**
 * Devuelve el valor traducido según los candidatos de idioma o el valor base.
 *
 * @param array<string, string> $data
 * @param string[] $langs
 */
function getLocalized(
    array $data,
    string $key,
    array $langs,
    string $fallback = "",
): string {
    foreach ($langs as $lang) {
        $locKey = "{$key}[{$lang}]";
        if (!empty($data[$locKey])) {
            return $data[$locKey];
        }
    }

    return $data[$key] ?? $fallback;
}
// - --  ---   ------------------------------------------------------------

/**
 * Exporta el icono de la app a PNG 256x256 en el directorio global hicolor.
 */
function prepareIcon(
    string $iconName,
    string $appId,
    string $flatpakIcons,
    string $sysIcons,
): string {
    $destPng = "$sysIcons/$appId.png";
    $svgSrc = "$flatpakIcons/scalable/apps/$iconName.svg";
    $png256 = "$flatpakIcons/256x256/apps/$iconName.png";
    $png128 = "$flatpakIcons/128x128/apps/$iconName.png";

    $hasRsvg = trim((string) shell_exec("command -v rsvg-convert")) !== "";

    if (file_exists($svgSrc) && $hasRsvg) {
        exec(
            sprintf(
                "sudo rsvg-convert -w 256 -h 256 %s -o %s",
                escapeshellarg($svgSrc),
                escapeshellarg($destPng),
            ),
        );
        return $destPng;
    }

    foreach ([$png256, $png128] as $pngSrc) {
        if (file_exists($pngSrc)) {
            exec(
                sprintf(
                    "sudo cp -f %s %s",
                    escapeshellarg($pngSrc),
                    escapeshellarg($destPng),
                ),
            );
            return $destPng;
        }
    }

    return $iconName;
}
// - --  ---   ------------------------------------------------------------

if (!is_dir($flatpakApps)) {
    echo "\e[1;31mNo se encontró el directorio de aplicaciones Flatpak de usuario.\e[0m\n";
    exit(0);
}

$files = glob("$flatpakApps/*.desktop") ?: [];
sort($files);

if (empty($files)) {
    echo "\e[1;31mNo hay aplicaciones Flatpak instaladas a nivel de usuario.\e[0m\n";
    exit(0);
}

if (!is_dir($userApps)) {
    mkdir($userApps, 0755, true);
}
exec("sudo mkdir -p " . escapeshellarg($sysIcons));

$langs = getLangCandidates();

foreach ($files as $df) {
    $info = parseDesktop($df);
    if (strtolower($info["NoDisplay"] ?? "") === "true") {
        continue;
    }

    $appId = pathinfo($df, PATHINFO_FILENAME);
    $rawName = $info["Name"] ?? $appId;
    $safeFilename = str_replace(
        " ",
        "_",
        trim((string) preg_replace("/[^\p{L}\p{N} \-_]/u", "", $rawName)),
    );

    $displayName = getLocalized($info, "Name", $langs, $rawName);
    $comment = getLocalized($info, "Comment", $langs, "");
    $execCmd = $info["Exec"] ?? "";
    $categories = $info["Categories"] ?? "Utility;";
    $iconRaw = $info["Icon"] ?? $appId;

    $iconPath = prepareIcon($iconRaw, $appId, $flatpakIcons, $sysIcons);

    $cleanContent = implode("\n", [
        "[Desktop Entry]",
        "Type=Application",
        "Name=$displayName",
        "Comment=$comment",
        "Exec=$execCmd",
        "Icon=$iconPath",
        "Terminal=false",
        "Categories=$categories",
        "",
    ]);

    $localDesktop = "$userApps/$safeFilename.desktop";
    file_put_contents($localDesktop, $cleanContent);

    $sysLink = "$sysApps/$safeFilename.desktop";
    exec(
        sprintf(
            "sudo ln -sf %s %s && sudo touch -h %s",
            escapeshellarg($localDesktop),
            escapeshellarg($sysLink),
            escapeshellarg($sysLink),
        ),
    );

    echo "  ✔  Sincronizado \e[1;32m$displayName\e[0m creando \e[1;36m$sysLink\e[0m";
}

