# 🚀 Deployment Guide — Employee Document Portal

This guide explains how the entire deployment pipeline works, from code push to live production, covering every technology involved.

## Architecture Overview

```
┌──────────────┐     git push main     ┌─────────────────┐
│  Developer   │ ──────────────────►   │  GitHub Actions  │
│  (Local PC)  │                       │  (CI/CD Runner)  │
└──────────────┘                       └────────┬────────┘
                                                │
                          ┌─────────────────────┼─────────────────────┐
                          │                     │                     │
                          ▼                     ▼                     ▼
                   ┌─────────────┐    ┌──────────────────┐   ┌──────────────────┐
                   │  Supabase   │    │  Vercel Backend   │   │  Vercel Frontend  │
                   │ (PostgreSQL)│    │  (Laravel PHP)    │   │  (React + Vite)   │
                   └─────────────┘    └──────────────────┘   └──────────────────┘
```

| Layer | Technology | URL |
|-------|-----------|-----|
| Database | Supabase (PostgreSQL) | Supabase Dashboard |
| Backend API | Vercel Serverless (PHP via `vercel-php`) | https://employee-portal-backend-black.vercel.app |
| Frontend | Vercel Static (React + Vite) | https://employee-portal-web.vercel.app |
| CI/CD | GitHub Actions | `.github/workflows/deploy-production.yml` |

---

## How the CI/CD Pipeline Works

When code is pushed to `main` (or manually triggered), GitHub Actions runs 4 jobs:

```
                    ┌──────────────────────┐
                    │  1. Migrate Supabase │
                    │  (PHP + Composer)    │
                    └──────────┬───────────┘
                               │
                 ┌─────────────┴─────────────┐
                 │                           │
                 ▼                           ▼
    ┌────────────────────────┐  ┌────────────────────────┐
    │ 2. Deploy Backend      │  │ 3. Deploy Frontend     │
    │ (Vercel PHP)           │  │ (Vercel Vite)          │
    └────────────┬───────────┘  └────────────┬───────────┘
                 │                           │
                 └─────────────┬─────────────┘
                               ▼
                  ┌────────────────────────┐
                  │ 4. Publish Deploy URLs │
                  └────────────────────────┘
```

### Job 1: Migrate Supabase

**What it does:** Runs Laravel database migrations against your Supabase PostgreSQL database.

**How it works:**
1. Checks out the code
2. Installs PHP 8.4 and Composer
3. Runs `composer install` in `backend/`
4. Runs `php artisan migrate --force` with the `SUPABASE_DIRECT_URL` connection string

**Why:** Ensures your database schema is always up to date before deploying new code.

### Job 2: Deploy Backend (Vercel)

**What it does:** Deploys the Laravel API as a PHP serverless function on Vercel.

**How it works:**
1. Checks out the code
2. Installs PHP + Composer, then runs `composer install` in `backend/` (creates `vendor/`)
3. Installs Node.js + Vercel CLI
4. `vercel pull` — downloads Vercel project settings (env vars, config)
5. `vercel build --prod` — builds the project using `vercel-php@0.9.0` runtime:
   - Bundles `api/index.php` as the serverless function entry point
   - Includes all files (`includeFiles: **`) including `vendor/`
   - The catch-all route `/(.*) → /api/index` sends every request to Laravel
6. `vercel deploy --prebuilt --prod` — uploads the built output to Vercel's edge network

**Key files:**
| File | Purpose |
|------|---------|
| `backend/vercel.json` | Defines the PHP runtime, routes, and env vars |
| `backend/api/index.php` | Serverless entry point — bootstraps Laravel, uses `/tmp/storage` for writable dirs |
| `backend/bootstrap/app.php` | Removes `/api` prefix when `VERCEL` env is set (line 17) |
| `backend/.vercelignore` | Excludes unnecessary files from the deployment bundle |

**How Laravel runs on Vercel (Serverless PHP):**
- Vercel doesn't have a traditional PHP server — instead, each request invokes `api/index.php` as a serverless function
- The function boots Laravel, handles the request, and returns a response
- Since Vercel's filesystem is **read-only**, writable paths (sessions, cache, views, logs) are redirected to `/tmp/storage`
- Session uses `cookie` driver, cache uses `database` driver (no filesystem writes needed)

### Job 3: Deploy Frontend (Vercel)

**What it does:** Builds and deploys the React SPA as static files on Vercel.

**How it works:**
1. Checks out the code
2. Installs Node.js + Vercel CLI
3. `vercel pull` → downloads project settings
4. `vercel build --prod` → runs `npm install` + `npm run build` (Vite compiles React to static HTML/JS/CSS in `dist/`)
5. `vercel deploy --prebuilt --prod` → uploads `dist/` to Vercel CDN

**Key files:**
| File | Purpose |
|------|---------|
| `frontend/vercel.json` | Build commands, framework (`vite`), output dir (`dist`), SPA rewrites |
| `frontend/.env.production` | `VITE_API_URL` — the backend API base URL, baked into the JS bundle at build time |
| `frontend/vite.config.js` | Vite config — injects `VITE_API_URL` into the app |

**SPA Rewrite rule:**
```json
"rewrites": [{ "source": "/(.*)", "destination": "/index.html" }]
```
This is critical — without it, navigating to `/dashboard` or `/documents` would return 404 because those paths don't exist as physical files. The rewrite sends all routes to `index.html`, where React Router handles the routing client-side.

### Job 4: Publish Deploy URLs

**What it does:** Prints the deployment URLs in the GitHub Actions summary for easy reference.

---

## First-Time Setup (One-Time Steps)

### 1. Create Supabase Database

1. Go to [supabase.com](https://supabase.com) → create a new project
2. Save your database password
3. Go to **Settings → Database → Connection string**
4. Copy the **Direct URL** (port 5432, used for migrations):
   ```
   postgresql://postgres.[PROJECT_ID]:[PASSWORD]@aws-0-[REGION].pooler.supabase.com:5432/postgres
   ```

### 2. Create Vercel Projects

You need **two** separate Vercel projects (one repo, two projects):

#### Backend Project
1. Vercel → **Add New → Project** → import repo
2. **Root Directory:** `backend`
3. **Framework Preset:** `Other`
4. Add environment variables:

| Variable | Value |
|----------|-------|
| `APP_KEY` | Run `php artisan key:generate --show` in `backend/` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://employee-portal-backend-black.vercel.app` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Your Supabase Direct URL |
| `CORS_ALLOWED_ORIGINS` | `https://employee-portal-web.vercel.app` |
| `SESSION_DRIVER` | `cookie` |
| `QUEUE_CONNECTION` | `sync` |
| `CACHE_STORE` | `database` |
| `LOG_CHANNEL` | `stderr` |

#### Frontend Project
1. Vercel → **Add New → Project** → import same repo
2. **Root Directory:** `frontend`
3. **Framework Preset:** `Vite`
4. Add environment variable:

| Variable | Value |
|----------|-------|
| `VITE_API_URL` | `https://employee-portal-backend-black.vercel.app/v1` |

### 3. Add GitHub Secrets

Go to GitHub repo → **Settings → Secrets and variables → Actions** → add:

| Secret | Where to find it |
|--------|-----------------|
| `VERCEL_TOKEN` | [vercel.com/account/tokens](https://vercel.com/account/tokens) |
| `VERCEL_ORG_ID` | `backend/.vercel/project.json` → `orgId` |
| `VERCEL_PROJECT_ID_BACKEND` | `backend/.vercel/project.json` → `projectId` |
| `VERCEL_PROJECT_ID_FRONTEND` | `frontend/.vercel/project.json` → `projectId` |
| `BACKEND_APP_KEY` | Your Laravel `APP_KEY` (starts with `base64:...`) |
| `SUPABASE_DIRECT_URL` | Supabase → Settings → Database → Direct URL |

### 4. Seed Initial Data (One-Time)

From your local machine:

```bash
cd backend
composer install
```

Set your Supabase connection and run seeder:

```powershell
# PowerShell
$env:DB_CONNECTION="pgsql"
$env:DB_URL="your_supabase_direct_url_here"
php artisan migrate --seed --force
```

Default admin credentials after seeding:
- **Email:** `admin@example.com`
- **Password:** `password`

---

## How Each Deployment Triggers

| Trigger | What happens |
|---------|-------------|
| `git push origin main` | CI runs automatically (migration → parallel deploy backend + frontend) |
| GitHub Actions → **Run workflow** | Manual trigger, same pipeline |

---

## Troubleshooting

| Problem | Cause | Fix |
|---------|-------|-----|
| CI shows `--token=` (empty) | `VERCEL_TOKEN` secret not set | Add it in GitHub repo settings |
| Migration fails with `127.0.0.1` | `SUPABASE_DIRECT_URL` secret not set | Add it in GitHub repo settings |
| Frontend shows 404 on `/dashboard` | Missing SPA rewrite in `vercel.json` | Add `rewrites` rule (see above) |
| Backend returns 500 | `vendor/` not bundled | Ensure `.vercelignore` doesn't exclude `vendor` |
| CORS errors on frontend | `CORS_ALLOWED_ORIGINS` wrong | Update in Vercel backend env vars, redeploy |
| `vercel-php` build crash (GLIBC) | Outdated runtime version | Update to `vercel-php@0.9.0` in `backend/vercel.json` |

## ⚠️ Important Notes

- **File Uploads:** Vercel serverless has a read-only filesystem. Uploaded files stored via `FILESYSTEM_DISK=local` are temporary and may disappear between invocations. For persistent storage, use Supabase Storage (S3-compatible) and set `FILESYSTEM_DISK=s3`.
- **Cold Starts:** Serverless PHP functions may have a ~1-2s cold start on first request after inactivity.
- **Env Vars:** Frontend env vars starting with `VITE_` are baked into the JS bundle at build time — you must **redeploy** after changing them.
