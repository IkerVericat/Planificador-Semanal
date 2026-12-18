#!/usr/bin/env bash
# Añade al .env las claves VAPID de las notificaciones push si aún no están.
# Si ya hay claves no hace nada: cambiarlas obligaría a todos los dispositivos a volver a activar los avisos.
# Uso (desde cualquier sitio):  ./scripts/vapid-keys.sh   (también lo llaman `make up` y scripts/deploy.sh)
set -euo pipefail

cd "$(dirname "$0")/.."
ENV_FILE=.env

if [ ! -f "$ENV_FILE" ]; then
    echo "No existe $ENV_FILE: cópialo de .env.example primero." >&2
    exit 1
fi

if grep -qE '^VAPID_PUBLIC_KEY=.+' "$ENV_FILE" && grep -qE '^VAPID_PRIVATE_KEY=.+' "$ENV_FILE"; then
    echo "→ Claves VAPID: ya están en $ENV_FILE"
    exit 0
fi

echo "→ Generando claves VAPID para las notificaciones push"

# Par de claves P-256 en base64url (el formato de Web Push), con la imagen oficial de PHP: no hace falta nada instalado
keys=$(docker run --rm -i --quiet php:8.4-cli-alpine php <<'PHP'
<?php
$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$ec = openssl_pkey_get_details($key)['ec'];
$b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$pad = fn (string $s) => str_pad($s, 32, "\0", STR_PAD_LEFT);
echo 'VAPID_PUBLIC_KEY=', $b64("\x04".$pad($ec['x']).$pad($ec['y'])), "\n";
echo 'VAPID_PRIVATE_KEY=', $b64($pad($ec['d'])), "\n";
PHP
)

if ! printf '%s\n' "$keys" | grep -qE '^VAPID_PUBLIC_KEY=[A-Za-z0-9_-]{87}$'; then
    echo "No se han podido generar las claves VAPID." >&2
    exit 1
fi

# Quita las líneas vacías que vienen de .env.example y añade las nuevas al final
sed -i.bak -E '/^VAPID_(PUBLIC|PRIVATE)_KEY=[[:space:]]*$/d' "$ENV_FILE" && rm -f "$ENV_FILE.bak"
{
    echo ""
    echo "# Notificaciones push: claves generadas por scripts/vapid-keys.sh. NO las cambies."
    printf '%s\n' "$keys"
} >> "$ENV_FILE"

echo "  Añadidas a $ENV_FILE."
if ! grep -qE '^VAPID_SUBJECT=.+' "$ENV_FILE"; then
    echo "  Opcional: añade VAPID_SUBJECT=mailto:tu-correo (si no, se usa APP_URL o MAIL_FROM_ADDRESS)."
fi
