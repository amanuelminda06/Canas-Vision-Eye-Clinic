# Deploying on Vercel (Container runtime)

Vercel has **no native PHP runtime**. This app is deployed through Vercel's
**Container runtime** instead: Vercel builds `Dockerfile.vercel`, runs it as a
Function, and routes all HTTP traffic to the container on port 80. All Laravel
code is unchanged.

> Container runtime is **Beta** on all Vercel plans. It has the normal Vercel
> Function limits (cold starts, request timeout, no persistent disk, no worker
> processes).

The same code still runs on Plesk; these files do not affect that deployment.

---

## 1. You still need an external MySQL 8 database

Vercel does not provide MySQL. The app requires MySQL 8 (`pdo_mysql`). Use a
managed MySQL reachable from the public internet:

- PlanetScale, Aiven, TiDB Cloud, AWS RDS/Aurora, Google Cloud SQL, etc.
- The Plesk database on `127.0.0.1` will **not** work from Vercel unless you
  expose it publicly (not recommended). Use a managed database.

Save: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.

If your provider requires TLS, check whether it allows non-TLS from Vercel or
add the CA to `config/database.php` (PDO MySQL `MYSQL_ATTR_SSL_CA`).

## 2. Import the repository into Vercel

1. Vercel → **Add New → Project** → import
   `amanuelminda06/Canas-Vision-Eye-Clinic`.
2. **Root Directory**: repository root (where `Dockerfile.vercel` lives).
   Do **not** point it at `public/`.
3. **Framework Preset**: `Container`. Vercel normally detects
   `Dockerfile.vercel`; if it picks Vite because of `package.json`, set the
   preset to Container manually, or run:

   ```bash
   vercel project update --framework container --yes
   ```

4. Vercel UI is just a file-fetcher: `public/build/` is already committed, so
   no Node build step is needed.

## 3. Environment variables

Set these in **Vercel → Project → Settings → Environment Variables** for
Production (and Preview if you use it).

| Variable | Value |
| --- | --- |
| `APP_NAME` | `Canas Vision Eye Clinic` |
| `APP_ENV` | `production` |
| `APP_KEY` | `base64:...` — generate with `php artisan key:generate --show` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://<your-project>.vercel.app` (or your custom domain) |
| `APP_TIMEZONE` | `UTC` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | managed MySQL host |
| `DB_PORT` | `3306` (or provider port) |
| `DB_DATABASE` | database name |
| `DB_USERNAME` | database user |
| `DB_PASSWORD` | database password |
| `SESSION_DRIVER` | `database` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `sync` |
| `SESSION_SECURE_COOKIE` | `true` |
| `LOG_CHANNEL` | `stderr` |
| `TRUSTED_PROXIES` | `*` (Vercel's proxy IPs are dynamic) |
| `LOGIN_SECRET_PATH` | random 8+ chars, `[A-Za-z0-9_-]` only |
| `OWNER_EMAIL` / `OWNER_PASSWORD` | first OWNER account (password 10+ chars) |
| `RECEPTION_EMAIL` / `RECEPTION_PASSWORD` | first RECEPTION account |
| `STAFF_EMAIL` / `STAFF_PASSWORD` | first STAFF/doctor account |
| `PUBLIC_BASE_URL` | same value as `APP_URL` |
| ~~`STORAGE_DRIVER`~~ | **Do not set.** Uploads are always database blobs; the container builder reads this name as its own Buildah storage driver and fails. |
| `CRON_SECRET` | random 16+ chars (authenticates the cron endpoint) |
| `MAIL_MAILER` | `log` (or a real mailer) |

Notes:

- `APP_KEY` must be set before the first deploy; without it cookies/sessions
  are broken.
- `LOGIN_SECRET_PATH` is required in production — the app refuses to serve
  without it.
- Uploads always live in the database (`stored_files`), which matters because
  Vercel's filesystem is read-only except `/tmp`. Never set `STORAGE_DRIVER`:
  the container builder inherits project env vars, and Buildah interprets that
  exact name as its own storage driver (`driver not supported`).
- Do **not** set `LOG_CHANNEL=stack`/`single`; the log directory is read-only.

## 4. First deploy + database schema

A fresh database needs the migrations and the production seed (settings,
doctor, six services, message templates, public-site copy, the three accounts
from the env vars).

**Option A — run once from your machine** (needs network access to the DB):

```bash
cd "1st 20 service providers/erp"

DB_CONNECTION=mysql \
DB_HOST=<host> DB_PORT=<port> DB_DATABASE=<db> \
DB_USERNAME=<user> DB_PASSWORD=<pass> \
php artisan migrate --force

DB_CONNECTION=mysql \
DB_HOST=<host> DB_PORT=<port> DB_DATABASE=<db> \
DB_USERNAME=<user> DB_PASSWORD=<pass> \
php artisan db:seed --force
```

**Option B — run inside the first Vercel deploy**: set
`RUN_MIGRATIONS=true` (and `RUN_SEEDERS=true` only for a brand-new database),
deploy once, then **remove both variables** and redeploy. Running migrations
on every cold start is not safe.

> Never run `migrate:fresh` against production.

## 5. Cron (message jobs)

`vercel.json` ships a **daily** cron hitting `GET /api/jobs/messages` at
03:00 UTC. That is the most frequent schedule Vercel **Hobby** allows — a
`*/5 * * * *` expression fails deployment on Hobby.

The app's message reminders are designed to run every five minutes. For that:

1. Upgrade the Vercel project to **Pro** (minimum cron interval: 1 minute).
2. Change `vercel.json` to:

   ```json
   { "crons": [ { "path": "/api/jobs/messages", "schedule": "*/5 * * * *" } ] }
   ```

Vercel sends `Authorization: Bearer <CRON_SECRET>` automatically when
`CRON_SECRET` is set in the project env vars. The endpoint now accepts both
`GET` (Vercel) and `POST` (manual/Plesk).

## 6. Rebrand for Canas Vision Eye

Deployment and rebranding are separate. Most clinic content lives in the
database, not in code:

- `APP_NAME`, `APP_URL`, `PUBLIC_BASE_URL` — env vars above.
- Clinic name, address, phones, hours, services, public-site copy — seeded by
  `database/seeders/SiteContentSeeder.php` and editable in the ERP
  **Website Content** screen after deployment.
- Logo / hero / service images — `public/images/` and the Website Content
  screen.
- Bilingual strings — `messages/{en,am}.json`, then
  `php scripts/convert-messages.php && ./vendor/bin/pint lang`.

Do not edit `lang/` by hand (it is generated).

## 7. What Vercel does *not* solve

- **Cold starts**: the container scales to zero after ~5 minutes idle.
- **No persistent disk**: only `/tmp` (per-instance, wiped). Uploads are safe
  because they are in MySQL.
- **No background workers**: `QUEUE_CONNECTION=sync`; there are no
  `ShouldQueue` jobs in this app.
- **Request duration/body limits**: large imports or PDF exports may hit the
  function timeout/body limits. Run big imports as an artisan command against
  the DB from your machine instead.
- **Database latency**: keep the Vercel region close to the database region.

## 8. Local Docker test (optional)

If you have Docker locally:

```bash
docker build -f Dockerfile.vercel -t canas-vision .
docker run --rm -p 8080:80 --env-file .env canas-vision
```

Open <http://localhost:8080>. The local `.env` must point at a reachable MySQL
database.
