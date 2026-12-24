# Deploying SalesCRM ArtxPro (Day-Shift Edition) to Render

This repository (`01aymenkhan-hub/Sales-CRM-Artxpro`) is pre-configured for **1-click Render Blueprint deployment** using Docker (`Dockerfile`) and `render.yaml`, with **Auto-Deploy enabled on the `main` branch** (every GitHub push automatically rebuilds and updates your live Render site).

---

## Step 1 — 1-Click Blueprint Deploy on Render (Recommended)

1. Open your **Render Dashboard** → click **New +** → **Blueprint**.
2. Connect / select the GitHub repository **`01aymenkhan-hub/Sales-CRM-Artxpro`** (branch: `main`).
3. Render automatically reads `render.yaml` and creates two completely isolated resources:
   - **`salescrm-artxpro-db`** — Managed PostgreSQL database (`salescrm_artxpro`)
   - **`salescrm-artxpro`** — Docker Web Service (PHP 8.3 + Apache + Vite production build + embedded queue worker & scheduler)
4. Enter the required **`APP_KEY`** when prompted:
   - Generate locally with `php artisan key:generate --show` (format: `base64:...`) and paste it.
   - All optional integration keys (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `SLACK_WEBHOOK_URL`, `GOOGLE_MAPS_API_KEY`, `WHATSAPP_*`) can be left blank now and added later via Render Environment or inside **Sales Head → Integrations**. (Unified Google OAuth powers both **Google Calendar** and **Google Meet**.)
5. Click **Apply** and wait for the Docker build & `/up` health check to turn **Live**.

---

## Step 2 — Continuous Auto-Deploy (GitHub → Render)

Because `branch: main` and `autoDeploy: true` are set in `render.yaml`:
- Every time you commit and push changes to `main` on `01aymenkhan-hub/Sales-CRM-Artxpro`, Render **automatically pulls, rebuilds the Docker image, runs any new migrations (`RUN_MIGRATIONS=true`), and deploys zero-touch**.

---

## Step 3 — Starter Logins & Removing Demo Data Later

On first boot, `RUN_SEEDER=true` creates the 2 Day-Shift profiles and starter accounts (password: `Password123!`):
- **Sales Head:** `head@artxpro.com`
- **Sales Person 1:** `sales@artxpro.com`
- **Sales Person 2:** `ayesha@artxpro.com`

`RUN_DEMO_SEEDER=true` also loads the showcase demo dataset idempotently (safe across redeploys — will never duplicate records).

### When ready to switch from Demo Data to Real Production Data:
1. In Render Web Service → **Environment**, set **`RUN_DEMO_SEEDER=false`** (and change the default user passwords after signing in).
2. In Render Web Service → **Shell**, run:
   ```bash
   php artisan migrate:fresh --seed --force
   ```
3. Optionally set **`RUN_SEEDER=false`** afterwards so starter users aren't re-created if you rename/delete them.

---

## Step 4 — Production Webhook & OAuth URLs

Once Render assigns your live HTTPS URL (e.g. `https://salescrm-artxpro.onrender.com`), configure these endpoints whenever you connect each integration:

- **Unified Google Calendar & Google Meet OAuth Redirect URI:**
  `https://<your-render-domain>/integrations/google/callback`
- **Official Meta WhatsApp Cloud API Webhook:**
  `https://<your-render-domain>/webhooks/whatsapp`
- **Meta Facebook / Instagram Lead Ads Webhook:**
  `https://<your-render-domain>/webhooks/leads/meta`
- **Google Ads Lead Form Webhook:**
  `https://<your-render-domain>/webhooks/leads/google`
- **Generic Website / Zapier Lead Webhook:**
  `https://<your-render-domain>/webhooks/leads/generic`

---

## Persistent File Storage (Payment Receipts, Documents & WhatsApp Media)

Render's free plan uses an ephemeral filesystem (uploaded files reset on redeploy). For production file persistence:
1. Upgrade `salescrm-artxpro` to a paid Render plan (Starter or above).
2. Add a **Render Persistent Disk** mounted at `/var/www/html/storage`.
3. `docker/entrypoint.sh` automatically initializes all required `storage/*` subdirectories and `www-data` permissions on boot.
