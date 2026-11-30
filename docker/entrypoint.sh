#!/bin/sh
set -eu

STATE_DIR=/var/www/html/storage/app/docker-test
ENV_FILE="$STATE_DIR/.env"
mkdir -p "$STATE_DIR" /var/www/html/storage/framework/cache/data /var/www/html/storage/framework/sessions /var/www/html/storage/framework/views /var/www/html/storage/logs /var/www/html/bootstrap/cache
ln -sfn "$ENV_FILE" /var/www/html/.env

if [ ! -f "$ENV_FILE" ]; then
    app_key="base64:$(openssl rand -base64 32 | tr -d '\n')"
    signing_key="$(php -r '$pair = sodium_crypto_sign_keypair(); echo base64_encode(sodium_crypto_sign_secretkey($pair));')"
    cat > "$ENV_FILE" <<EOF
APP_NAME="License Control Plane Test"
APP_ENV=local
APP_KEY=$app_key
APP_DEBUG=true
APP_URL=http://localhost:8050
APP_TIMEZONE=UTC
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=debug
DB_CONNECTION=mariadb
DB_HOST=db
DB_PORT=3306
DB_DATABASE=license_control_test
DB_USERNAME=license_test
DB_PASSWORD=local-test-only-password
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_bin
DB_ENGINE=InnoDB
SESSION_DRIVER=database
SESSION_LIFETIME=30
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=false
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
LICENSE_TOKEN_ISSUER=http://localhost:8050
LICENSE_TOKEN_AUDIENCE=GMS-LICENSE-CUSTOMER
LICENSE_SIGNING_KID=local-test
LICENSE_ED25519_SECRET_KEY=$signing_key
LICENSE_KEY_PEPPER=$(openssl rand -hex 32)
INSTANCE_CREDENTIAL_PEPPER=$(openssl rand -hex 32)
IDEMPOTENCY_PEPPER=$(openssl rand -hex 32)
LICENSE_RATE_LIMIT_PEPPER=$(openssl rand -hex 32)
PROOF_FINGERPRINT_PEPPER=$(openssl rand -hex 32)
BANK_REFERENCE_PEPPER=$(openssl rand -hex 32)
EOF
    chmod 640 "$ENV_FILE"
fi

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
php artisan migrate --force
exec apache2-foreground
