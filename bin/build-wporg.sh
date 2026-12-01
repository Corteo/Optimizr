#!/usr/bin/env bash
# Construit la version WordPress.org d'Optimizr : dist/<slug>/ et dist/<slug>-<version>.zip.
#
# Différences avec la version GitHub :
#   - fichiers listés dans .distignore retirés (fichiers de développement) ;
#   - traductions retirées (languages/ ne garde que le .pot) : translate.wordpress.org les fournit ;
#   - lignes marquées « build:github-only » retirées des fichiers PHP (chargement des traductions fournies) ;
#   - en-tête « Update URI » retiré d'optimizr.php : il désigne GitHub comme source des mises à jour, ce que
#     WordPress.org refuse (sur WordPress.org, les mises à jour viennent de WordPress.org).
#
# Usage : bin/build-wporg.sh [slug]   (slug par défaut : optimizr)
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
slug="${1:-optimizr}"
version="$(sed -n 's/^ \* Version: *//p' "$root/optimizr.php")"
out="$root/dist/$slug"

rm -rf "$out" "$root/dist/$slug-$version.zip"
mkdir -p "$out"

# Copie de l'arborescence suivie par git, moins les exclusions de .distignore
excludes=()
while IFS= read -r line; do
    line="${line%%#*}"
    line="$(echo "$line" | xargs)"
    [ -n "$line" ] && excludes+=("$line")
done < "$root/.distignore"

cd "$root"
git ls-files -z | while IFS= read -r -d '' file; do
    for pattern in "${excludes[@]}"; do
        case "$file" in
            "$pattern" | "$pattern"/*) continue 2 ;;
        esac
    done
    mkdir -p "$out/$(dirname "$file")"
    cp "$file" "$out/$file"
done

# Traductions : WordPress.org les fournit par translate.wordpress.org. Seul le modèle (.pot) reste dans le zip.
find "$out/languages" -type f ! -name '*.pot' -delete

# Retrait des lignes propres à la version GitHub
{ grep -rl 'build:github-only' "$out" --include='*.php' || true; } | while IFS= read -r file; do
    sed -i.bak '/build:github-only/d' "$file" && rm -f "$file.bak"
done

# Retrait de l'en-tête « Update URI » (version GitHub seulement)
sed -i.bak '/^ \* Update URI:/d' "$out/optimizr.php" && rm -f "$out/optimizr.php.bak"
if grep -rqi 'Update URI:' "$out" --include='*.php'; then
    echo "Erreur : un en-tête « Update URI » subsiste dans $out" >&2
    exit 1
fi

# Garde-fous : readme.txt complété, aucun système de mise à jour hors WordPress.org (Plugin Update Checker, retiré en 6.0.0 ; releases GitHub, functions/github-updates.php)
if grep -rqE 'plugin-update-checker|PucFactory|token\.php|haptic_get_github_token|api\.github\.com|github-updates\.php' "$out"; then
    echo "Erreur : du code de mise à jour GitHub subsiste dans $out" >&2
    grep -rnE 'plugin-update-checker|PucFactory|token\.php|haptic_get_github_token|api\.github\.com|github-updates\.php' "$out" >&2
    exit 1
fi
hidden="$(find "$out" -mindepth 1 -name '.*')"
if [ -n "$hidden" ]; then
    echo "Erreur : fichiers cachés refusés par WordPress.org (à ajouter dans .distignore) :" >&2
    echo "$hidden" >&2
    exit 1
fi
if grep -q 'REPLACE_WITH_WPORG_USERNAME' "$out/readme.txt"; then
    echo "Erreur : renseignez l'identifiant WordPress.org dans « Contributors » (readme.txt)" >&2
    exit 1
fi
if command -v php >/dev/null; then
    find "$out" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
fi

(cd "$root/dist" && zip -qr "$slug-$version.zip" "$slug")
echo "Version WordPress.org $version : dist/$slug-$version.zip"
