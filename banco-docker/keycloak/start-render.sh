#!/bin/sh
set -eu

# One-time recovery for an existing master realm, using the configured DB.
if [ "${KC_RECOVERY_MODE:-false}" = "true" ]; then
    : "${KC_BOOTSTRAP_ADMIN_USERNAME:?Falta KC_BOOTSTRAP_ADMIN_USERNAME en Render}"
    : "${KC_BOOTSTRAP_ADMIN_PASSWORD:?Falta KC_BOOTSTRAP_ADMIN_PASSWORD en Render}"
    echo 'Ejecutando la recuperación administrativa sobre la base configurada.'
    /opt/keycloak/bin/kc.sh bootstrap-admin user \
        --username "$KC_BOOTSTRAP_ADMIN_USERNAME" \
        --password:env KC_BOOTSTRAP_ADMIN_PASSWORD \
        --no-prompt
fi

realm_file="${KEYCLOAK_REALM_FILE:-banco-public-realm.json}"
case "$realm_file" in
    banco-public-realm.json) ;;
    *) echo "KEYCLOAK_REALM_FILE no válido: $realm_file" >&2; exit 1 ;;
esac
cp "/opt/keycloak/data/realm-templates/$realm_file" /opt/keycloak/data/import/banco-digital-realm.json

case "${KC_START_MODE:-development}" in
    production)
        : "${KC_HOSTNAME:?Falta KC_HOSTNAME en modo de producción}"
        exec /opt/keycloak/bin/kc.sh start --import-realm \
            --http-host=0.0.0.0 --http-port="${PORT:-8080}" "$@"
        ;;
    development)
        exec /opt/keycloak/bin/kc.sh start-dev --import-realm \
            --http-host=0.0.0.0 --http-port="${PORT:-8080}" "$@"
        ;;
    *)
        echo "KC_START_MODE debe ser development o production." >&2
        exit 1
        ;;
esac
