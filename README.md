# License Control Plane

Laravel 13 application for the license service described in `document/`. It is a separate control plane; it does not connect to or modify customer GMS databases.

After signing in, open `/admin/guide` or choose **คู่มือภาษาไทย** from the admin sidebar for the tabbed Thai field-by-field usage guide.

## Target platform

- PHP 8.3 or newer, with Laravel's required extensions plus `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `fileinfo`, and `intl` recommended.
- MariaDB 11.8.9, InnoDB, `utf8mb4`. The supplied phpMyAdmin image reports MariaDB 11.8.9 and shows InnoDB as the default engine. Confirm the actual hosting database before deployment.
- Node.js is needed only to build frontend assets. Production serves the generated files from `public/build`.
- The schema uses Laravel UUID columns stored as `CHAR(36)` to keep application identifiers straightforward. The design document proposes `BINARY(16)`; this is an explicit implementation deviation and should be revisited before a production data migration if compact binary IDs are mandatory.

## Local setup

1. Create an empty MariaDB database and a least-privilege application user. Confirm the database uses InnoDB and `utf8mb4`.
2. Install PHP dependencies with `composer install --no-dev --optimize-autoloader` for a production package, or `composer install` for development.
3. Copy `.env.example` to `.env`. Set `APP_ENV`, `APP_URL`, database, SMTP, and the secret values below. Never commit `.env`.
4. Generate the Laravel key with `php artisan key:generate`.
5. Build assets using `npm ci && npm run build`.
6. Run the schema with `php artisan migrate --force` after confirming the target database is the intended empty application database.
7. Create the first platform owner interactively with `php artisan app:bootstrap-root admin@example.com "Platform Owner"`. The command prompts for a password and displays the TOTP enrollment URI once; enroll it immediately.
8. Generate an Ed25519 signing pair using `php artisan app:license-keypair`. Store the private key and all peppers in a secret manager or hosting environment configuration, not source control. Add the public key to the customer verifier configuration.

## Docker test environment

Docker Compose provides an isolated test stack on `http://localhost:8050` with MariaDB 11.8.9. Mailpit captures test email at `http://localhost:8025`. The stack builds the frontend and PHP image, creates a local-only application key and signing/pepper values, and runs migrations when the app container starts. It does not use or modify a host `.env` file.

When the local GMS Auth Docker network `gms-system-monorepo_auth-master` exists, start the
optional network overlay so Auth containers can reach the License API by Docker DNS instead
of their own `localhost`:

```sh
docker compose -f docker-compose.test.yml -f docker-compose.test-auth.yml up --build -d
```

Set the License API base URL in the Auth container environment to `http://license-control-plane`
(container port 80). This overlay changes only the License app's network attachment. For this
container-to-container route, leave an instance's Allowed IP blank unless the caller has a
stable source IP mapped for that instance.

```sh
docker compose -f docker-compose.test.yml up --build -d
docker compose -f docker-compose.test.yml logs -f app
docker compose -f docker-compose.test.yml exec app php artisan test
```

Create the first admin interactively and then open the site:

```sh
docker compose -f docker-compose.test.yml exec app php artisan app:bootstrap-root admin@example.com "Platform Owner"
```

The command prompts for a password and prints the one-time MFA enrollment URI. Enable activation email in Security settings to capture test messages in Mailpit. Stop with `docker compose -f docker-compose.test.yml down`; add `-v` only when you intend to erase the test database and uploaded files. All credentials in this Compose file are test-only and must never be reused in production.

## Required production configuration

Set unique, randomly generated values of at least 32 characters for `LICENSE_KEY_PEPPER`, `INSTANCE_CREDENTIAL_PEPPER`, `IDEMPOTENCY_PEPPER`, `LICENSE_RATE_LIMIT_PEPPER`, `PROOF_FINGERPRINT_PEPPER`, and `BANK_REFERENCE_PEPPER`. Configure `LICENSE_SIGNING_KID` and `LICENSE_ED25519_SECRET_KEY`; protect and back up the signing key. Configure trusted GMS assertion issuer, audience, public key, portal origin, and SSO start URL before enabling tenant portal access. Configure SMTP for activation-key delivery.

Each managed instance may have an optional exact IPv4/IPv6 `Allowed IP` mapping. When set, all instance API calls must originate from that address; leave it blank to allow any source with a valid API key. If the app runs behind a reverse proxy, set `TRUSTED_PROXIES` to the proxy's actual IPs/CIDRs so the application can safely determine the client IP. Do not trust forwarded IP headers from unconfigured proxies.

For production use `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, and `SESSION_SECURE_COOKIE=true`. Keep Laravel's session encryption enabled. Use a database account restricted to this schema. Ensure `storage/` and `bootstrap/cache/` are writable by PHP, and ensure private proof uploads stay outside the public web root.

The uploaded payment evidence remains private and quarantined. A malware scanning and finance-review/download workflow is not yet integrated. Do not treat an uploaded proof as settlement confirmation: a reviewer must verify the actual cleared bank settlement and reference before seats are granted.

## Shared hosting (including Hostinger)

Hosting capabilities vary by plan. Confirm PHP 8.3+, required PHP extensions, MariaDB version, SSH/Composer availability, cron support, and document-root control first. Build assets and install production Composer dependencies locally or in CI when the plan has no Node.js/Composer.

Preferred layout: keep the project, `.env`, `vendor/`, and `storage/` outside `public_html`, then point the domain document root at the project's `public/` directory. If the plan cannot change the document root, deploy only the contents of `public/` to the served directory and update its `index.php` paths to the private application directory; never expose the project root, `.env`, `vendor`, `storage`, or database backups through the web server. Check file permissions and HTTPS after upload.

After uploading the release and configuring environment values, run (via SSH/panel terminal when available):

```sh
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Use the hosting panel or cron to schedule Laravel's scheduler if scheduled maintenance is enabled. This application currently expects the queue to run synchronously unless a queue worker is configured. Do not run migrations against an existing production database until its backup and migration plan are reviewed.

## Integration decisions still required

- The customer GMS must issue signed Ed25519 actor assertions and consume license tokens; that GMS code is outside this repository.
- The payment gateway provider and webhook contract are not selected. Gateway payment requests are rejected until a provider adapter and signature/idempotency handling are implemented.
- Refunds, chargebacks, proof malware scanning/review UI, automated mail delivery verification, and tenant self-service administrator invitations need completion before enabling those operational workflows.

## Current implementation verification

The Docker test stack uses PHP 8.3, Laravel 13, and MariaDB 11.8.9. It was built and started locally; all migrations completed, all application/config/migration/test PHP files passed `php -l`, Blade views compiled with `php artisan view:cache`, the `/v1` routes were listed, and `/login` and `/up` returned HTTP 200. `php artisan test` passed (2 tests, 3 assertions), and `composer audit` reported no security advisories for the locked PHP dependencies at build time. The host itself has no PHP/Composer installation; runtime checks are inside Docker. This does not establish production readiness or guarantee future dependency releases are CVE-free; review Composer/NPM advisories when dependencies are updated.
