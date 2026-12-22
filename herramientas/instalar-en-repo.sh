#!/usr/bin/env bash
# Pone (o actualiza) el CMS liviano en la carpeta de un sitio, para que tenga módulos instalables y Site Control.
# Uso: herramientas/instalar-en-repo.sh <carpeta-web-del-sitio> <central_id> "<Nombre>" <dominio> [git]
#   git = el sitio se publica desde GitHub: el botón ⟳ queda apagado (update_repo vacío) y el CMS se actualiza
#         volviendo a correr este script en el repo del sitio.
# Copia el código de cms/ (sin data/ ni uploads/ ni claves). Si el sitio ya tiene cms/config.php, no lo pisa.
# El secreto de Site Control va en cms/config.local.php, SOLO en el servidor.
set -euo pipefail
DEST="${1:?carpeta}"; ID="${2:?central_id}"; NOMBRE="${3:?nombre}"; DOM="${4:?dominio}"; MODO="${5:-}"
SRC="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$DEST/cms"
(cd "$SRC" && git ls-files cms | grep -vE '^cms/(config\.php|data/.+|uploads/.+)$') | while read -r f; do
  mkdir -p "$DEST/$(dirname "$f")"; cp "$SRC/$f" "$DEST/$f"
done
for d in data uploads; do mkdir -p "$DEST/cms/$d"; cp "$SRC/cms/$d/.htaccess" "$SRC/cms/$d/.gitignore" "$DEST/cms/$d/" 2>/dev/null || true; done
if [ ! -f "$DEST/cms/config.php" ]; then
  REPO="juanlanzos/cms"; [ "$MODO" = "git" ] && REPO=""
  cat > "$DEST/cms/config.php" <<PHP
<?php
/* CMS liviano de $NOMBRE. Las claves (central_secreto, update_token, git_token, setup_code) van en
   cms/config.local.php, que existe SOLO en el servidor. Ver docs/MODULOS.md de juanlanzos/cms. */
return [
    'site_name'     => '$NOMBRE',
    'setup_code'    => '',
    'update_repo'   => '$REPO',   // vacío = se actualiza desde el repo del sitio, no con el botón
    'update_branch' => 'main',
    'update_token'  => '',
    'git_repo'      => '',
    'git_branch'    => 'contenido',
    'git_path'      => '',
    'git_token'     => '',
    'central_id'      => '$ID',
    'central_secreto' => '',
    'site_domains'    => ['$DOM'],
];
PHP
fi
echo "CMS $(cat "$SRC/cms/VERSION") en $DEST/cms (id $ID)"
