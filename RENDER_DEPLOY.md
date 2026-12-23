# Deploying Sales CRM to Render

This repository is pre-configured for **1-click Render deployment** using Docker (`Dockerfile`) and a Render Blueprint (`render.yaml`).

## Option 1 — Blueprint Deploy (Recommended, 1-Click)

1. Push your latest code to GitHub (`01aymenkhan-hub/Sales-CRM`).
2. In the **Render Dashboard**, click **New + -> Blueprint**.
3. Select the `Sales-CRM` repository. Render automatically detects `render.yaml` and creates:
   - **`sales-crm-db`** — Managed PostgreSQL database
   - **`sales-crm`** — Docker Web Service (PHP 8.3 + Apache + Vite production build + embedded queue worker & scheduler)
4. When prompted for secret environment variables during Blueprint creation:
   - **`APP_KEY`** (Required): Generate locally with `php artisan key:generate --show` (starts with `base64:...`) and paste it.
   - **`APP_URL`** (Optional): Leave blank on first deploy (automatically defaults to `RENDER_EXTERNAL_URL`), or set to `https://<your-service>.onrender.com`.
   - **Optional Integrations:** Paste `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`, `CLICKUP_CLIENT_ID` / `CLICKUP_CLIENT_SECRET`, `ZOOM_*`, and `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` (`php artisan notifications:generate-vapid-keys`) whenever you want them active.
5. Click **Apply** and wait for the Docker build and `/up` health check to turn green.

> **Important Security Step After First Login:**
> `RUN_SEEDER=true` creates the initial roles, pipeline stages, settings, achievements, and starter accounts (`admin@crm.test`, `booker@crm.test`, `closer@crm.test` with password `Password123!`). Immediately change those passwords after signing in, then set `RUN_SEEDER=false` in Render Environment Variables.

---

## Option 2 — Using an External MySQL Database Instead of Render PostgreSQL

If you already host MySQL externally (e.g., Aiven, Railway, TiDB Cloud, PlanetScale, or DigitalOcean):

1. In Render Web Service -> **Environment**, update:
   - `DB_CONNECTION=mysql`
   - Set either `DB_URL=mysql://user:password@host:3306/sales_crm` **OR** individual `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
   - Remove `DB_SSLMODE` (only used for PostgreSQL). If your MySQL host requires TLS CA verification, set `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt`.
2. Redeploy — `entrypoint.sh` automatically runs `php artisan migrate --force`.

---

## Updating OAuth Redirect URIs for Production

Once Render assigns your live HTTPS URL (for example `https://sales-crm.onrender.com`), register these exact Redirect URIs in your developer consoles:

- **Google Cloud Console (Google Calendar OAuth):**
  `https://<your-render-domain>/integrations/google/callback`
- **ClickUp App Settings (ClickUp OAuth 2.0):**
  `https://<your-render-domain>/integrations/clickup/callback`

> You do **not** need to set `GOOGLE_REDIRECT_URI` or `CLICKUP_REDIRECT_URI` manually unless you use a custom domain — they automatically derive from `APP_URL` / `RENDER_EXTERNAL_URL`.

---

## Persistent File Uploads (Documents & User Avatars)

Render's free tier filesystem is ephemeral (uploaded documents/avatars reset on redeploy). For production file persistence:

1. Upgrade the Web Service to a paid Render plan (Starter or above).
2. Add a **Render Persistent Disk** mounted at:
   `/var/www/html/storage` (e.g., 10 GB).
3. `docker/entrypoint.sh` automatically recreates required `storage/*` subdirectories and permissions on boot.

---

## Scaling Queue Workers & Scheduler (Optional)

By default, `RUN_EMBEDDED_WORKER=true` runs Laravel's queue worker and 10-minute CRM scheduler inside the Web Service so Web Push notifications, ClickUp syncs, and meeting reminders work on a single service.

When scaling to multiple web instances, set `RUN_EMBEDDED_WORKER=false` on the Web Service and add two Render services using the same Docker image:
- **Background Worker Start Command:** `php artisan queue:work --sleep=3 --tries=3 --timeout=90`
- **Cron Job (`*/10 * * * *`) Command:** `php artisan crm:process-schedules`
