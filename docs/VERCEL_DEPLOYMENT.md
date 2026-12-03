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

## 1. External database (PostgreSQL/Neon or MySQL 8)

Vercel provides no database. The app supports **PostgreSQL 13+** and
**MySQL 8**; this deployment uses **Neon Postgres** (project
`vision-eye-clinic`, database `canas`, region `us-east-1`). The legacy Prisma
schema that also lives in that Neon project is untouched.

Save: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`,
`DB_PASSWORD`, and `DB_SSLMODE=require` for Neon.

- Use Neon's **pooled** host (`...-pooler...`). The dedicated host also works.
- A Plesk database on `127.0.0.1` will **not** work from Vercel unless exposed
  publicly (not recommended).
- Both container images install `pdo_pgsql` and `pdo_mysql`.
- PostgreSQL stores `stored_files.data` as base64 text (PDO `bytea` is
  unreliable); MySQL keeps `MEDIUMBLOB`. This is handled in code and the
  migration.
- **Pooled connections must use emulated prepares.** PgBouncer runs in
  transaction mode and renames protocol-level prepared statements, while
  `pdo_pgsql` frees each one with a SQL `DEALLOCATE`. That `DEALLOCATE` fails,
  Postgres aborts the enclosing transaction, and the next statement dies with
  `SQLSTATE[25P02]` — with no log line, because `pdo_pgsql` discards the
  deallocation error. This silently broke every multi-statement transaction
  (sale creation). `config/database.php` therefore sets `pooled` on the pgsql
  connection when `DB_HOST` looks like a Neon pooler host, which makes
  Laravel stamp `PDO::ATTR_EMULATE_PREPARES => true` and send plain queries.
  Override with `DB_POOLED=true|false`; the direct endpoint used for
  migrations is derived from the pooled host (strip `-pooler`) or set it
  explicitly with `DB_DIRECT_HOST`.
- The receipt counter uses `INSERT … ON CONFLICT … RETURNING` on PostgreSQL
  and `LAST_INSERT_ID` on MySQL.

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
| `DB_CONNECTION` | `pgsql` for Neon, or `mysql` |
| `DB_HOST` | Neon pooled host (or managed MySQL host) |
| `DB_PORT` | `5432` for Postgres, `3306` for MySQL |
| `DB_DATABASE` | `canas` (dedicated database; not the legacy `neondb`) |
| `DB_USERNAME` | `neondb_owner` |
| `DB_PASSWORD` | database password |
| `DB_POOLED` | optional — `true`/`false`; defaults to `true` when `DB_HOST` contains `-pooler.` and `neon.tech` |
| `DB_DIRECT_HOST` | optional — non-pooled Neon host for migrations; defaults to the pooled host with `-pooler.` stripped |
| `DB_SSLMODE` | `require` (Neon) |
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

DB_CONNECTION=pgsql DB_SSLMODE=require \
DB_HOST=<neon-pooled-host> DB_PORT=5432 DB_DATABASE=canas \
DB_USERNAME=neondb_owner DB_PASSWORD=<pass> \
php artisan migrate --force

DB_CONNECTION=pgsql DB_SSLMODE=require \
DB_HOST=<neon-pooled-host> DB_PORT=5432 DB_DATABASE=canas \
DB_USERNAME=neondb_owner DB_PASSWORD=<pass> \
OWNER_EMAIL=... OWNER_PASSWORD=... \
RECEPTION_EMAIL=... RECEPTION_PASSWORD=... \
STAFF_EMAIL=... STAFF_PASSWORD=... \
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
  because they live in the database.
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

Open <http://localhost:8080>. The local `.env` must point at a reachable
PostgreSQL or MySQL database.
