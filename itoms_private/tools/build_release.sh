#!/usr/bin/env bash
# Builds the two release archives into dist/:
#   itoms-infinityfree-vX.zip  -> upload the contents of its htdocs/ folder to InfinityFree
#   itoms-github-repo-vX.zip   -> the clean source tree to push to GitHub
# Usage: bash tools/build_release.sh
set -euo pipefail
cd "$(dirname "$0")/.."
VER=$(grep -oP "ITOMS_VERSION = '\K[^']+" config/constants.php)
OUT=dist; rm -rf "$OUT"; mkdir -p "$OUT/stage"
EXCL=(--exclude='config/local.php' --exclude='.env' --exclude='dist' --exclude='node_modules' --exclude='storage/installed.lock' --exclude='storage/sessions' --exclude='storage/logs/*.log' --exclude='storage/backups/*' --exclude='storage/private_uploads/*' --exclude='public/uploads/*' --exclude='*.zip' --exclude='.DS_Store')

# ---- 1. GitHub source archive ----
mkdir -p "$OUT/stage/gh/it-operations-management-system"
rsync -a "${EXCL[@]}" ./ "$OUT/stage/gh/it-operations-management-system/"
for d in storage/logs storage/backups storage/private_uploads public/uploads; do mkdir -p "$OUT/stage/gh/it-operations-management-system/$d"; touch "$OUT/stage/gh/it-operations-management-system/$d/.gitkeep"; done
cp public/uploads/.htaccess "$OUT/stage/gh/it-operations-management-system/public/uploads/.htaccess"
(cd "$OUT/stage/gh" && zip -qr "../../itoms-github-repo-v$VER.zip" it-operations-management-system)

# ---- 2. InfinityFree package ----
P="$OUT/stage/if/itoms-infinityfree"; mkdir -p "$P/htdocs/itoms_private"
rsync -a "${EXCL[@]}" --exclude='uploads/.gitkeep' public/ "$P/htdocs/"
for d in app config lib routes tools; do rsync -a "${EXCL[@]}" "$d" "$P/htdocs/itoms_private/"; done
mkdir -p "$P/htdocs/itoms_private/database/seeds"; cp database/schema.sql "$P/htdocs/itoms_private/database/"; cp database/seeds/BaseSeeder.php "$P/htdocs/itoms_private/database/seeds/"; cp -r database/migrations "$P/htdocs/itoms_private/database/"
mkdir -p "$P/htdocs/itoms_private/storage/"{logs,backups,private_uploads,sessions}; for d in logs backups private_uploads sessions; do touch "$P/htdocs/itoms_private/storage/$d/.gitkeep"; done
cp storage/.htaccess "$P/htdocs/itoms_private/storage/.htaccess"
# One deny-all at the private root plus per-folder copies (belt and braces)
cp storage/.htaccess "$P/htdocs/itoms_private/.htaccess"
rm -f "$P/htdocs/itoms_private/tools/seed_demo.php"            # demo data must never reach production
rm -rf "$P/htdocs/itoms_private/config/local.php"
mkdir -p "$P/htdocs/uploads"; cp public/uploads/.htaccess "$P/htdocs/uploads/.htaccess"
cp docs/INFINITYFREE_DEPLOYMENT.md "$P/UPLOAD-INSTRUCTIONS.md"; cp docs/INSTALLATION.md "$P/INSTALLATION.md"; cp LICENSE "$P/LICENSE"
cp database/schema.sql "$P/database-schema-for-phpmyadmin.sql"
(cd "$OUT/stage/if" && zip -qr "../../itoms-infinityfree-v$VER.zip" itoms-infinityfree)
rm -rf "$OUT/stage"; (cd "$OUT" && sha256sum *.zip > SHA256SUMS.txt)
echo "Built:"; ls -la "$OUT"
