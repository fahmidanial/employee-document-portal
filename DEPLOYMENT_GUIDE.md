# Employee Document Portal Deployment Guide

This guide deploys:
- Database: Supabase (PostgreSQL)
- Backend API: Vercel (Laravel in `backend/`)
- Frontend: Vercel (Vite in `frontend/`)

## Prerequisites

- GitHub repo is up to date
- Supabase account
- Vercel account
- Local machine with PHP + Composer (for running migrations once)

## Phase 1: Create Supabase Database

1. Go to [Supabase](https://supabase.com) and create a new project.
2. Save your database password.
3. Open `Settings -> Database -> Connection string -> URI`.
4. Copy the URI and replace `[YOUR-PASSWORD]` with your real password.

Example:
`postgresql://postgres.[PROJECT_ID]:[PASSWORD]@aws-0-[REGION].pooler.supabase.com:6543/postgres?sslmode=require`

## Phase 2: Run Migrations and Seed Data (One Time, Local)

From your local machine:

```powershell
cd backend
composer install
$env:DB_CONNECTION="pgsql"; $env:DB_URL="your_supabase_uri_here"; php artisan migrate --seed --force
```

Seeded admin credentials:
- Email: `admin@example.com`
- Password: `password`

## Phase 3: Deploy Backend to Vercel

1. In Vercel, click `Add New -> Project`.
2. Import this repository.
3. Configure:
- Project Name: `employee-portal-backend` (or your preferred name)
- Framework Preset: `Other`
- Root Directory: `backend`
4. Add environment variables:
- `APP_KEY` = output of `php artisan key:generate --show` (run in `backend/`)
- `APP_ENV` = `production`
- `APP_DEBUG` = `false`
- `APP_URL` = `https://your-backend-name.vercel.app`
- `DB_CONNECTION` = `pgsql`
- `DB_URL` = your Supabase URI
- `CORS_ALLOWED_ORIGINS` = `https://your-frontend-name.vercel.app` (update after frontend deploy)
- `SESSION_DRIVER` = `cookie`
- `QUEUE_CONNECTION` = `sync`
- `CACHE_STORE` = `database`
- `LOG_CHANNEL` = `stderr`
5. Deploy and copy the backend URL.

## Phase 4: Deploy Frontend to Vercel

1. In Vercel, click `Add New -> Project`.
2. Import the same repository.
3. Configure:
- Project Name: `employee-portal-web` (or your preferred name)
- Framework Preset: `Vite`
- Root Directory: `frontend`
4. Add environment variable:
- `VITE_API_URL` = `https://your-backend-name.vercel.app/api/v1`
5. Deploy and copy the frontend URL.

## Phase 5: Finalize CORS

1. Open the backend project in Vercel.
2. Go to `Settings -> Environment Variables`.
3. Set:
- `CORS_ALLOWED_ORIGINS` = your frontend URL (for multiple URLs, separate by commas)
4. Redeploy backend so the new value is applied.

## Done

Open the frontend URL and log in with:
- Email: `admin@example.com`
- Password: `password`

## Important Storage Note

Current uploads use local disk (`FILESYSTEM_DISK=local`). On Vercel serverless, local files are temporary and can disappear between invocations.

For durable production storage, switch to object storage (for example Supabase Storage via S3-compatible settings) and configure `FILESYSTEM_DISK=s3` with `AWS_*` environment variables.
