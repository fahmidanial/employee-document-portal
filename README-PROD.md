# Employee Document Portal

A full-stack document management system where employees can access company documents based on their role and department. Managers upload documents, employees search and download them, and administrators manage the entire system.

## 🌐 Live URLs

| Service | URL |
|---------|-----|
| Frontend | [employee-portal-web.vercel.app](https://employee-portal-web.vercel.app) |
| Backend API | [employee-portal-backend-black.vercel.app](https://employee-portal-backend-black.vercel.app) |

---

## 📐 Architecture

```
┌────────────┐       ┌──────────────────┐       ┌─────────────┐
│  Frontend  │  ───► │  Backend API     │  ───► │  Supabase   │
│  React     │       │  Laravel (PHP)   │       │  PostgreSQL │
│  Vite      │       │  Sanctum Auth    │       │             │
│  Vercel    │       │  Vercel          │       │             │
└────────────┘       └──────────────────┘       └─────────────┘
```

| Layer | Technology | Hosting |
|-------|-----------|---------|
| Frontend | React 19, Vite, Tailwind CSS, Axios | Vercel (Static) |
| Backend | Laravel 12, Sanctum, PHP 8.4 | Vercel (Serverless PHP) |
| Database | PostgreSQL | Supabase |
| CI/CD | GitHub Actions | Automatic on push to `main` |

---

## 🚀 Backend (Laravel 12)

The backend provides a secure REST API with RBAC, document management, and advanced search/filtering.

### 📦 Local Setup
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

> **Note:** Default database is SQLite. To use PostgreSQL, update `DB_CONNECTION` and `DB_*` fields in `.env`.

### 🔍 Testing with Bruno
We use **Bruno** for API testing. The collection is in `/bruno`.
1. Open `/bruno` in [Bruno](https://www.usebruno.com/)
2. Select the `Local` environment
3. Start with **Auth / Login Admin** to authenticate

### 🛣️ API Endpoints

#### Authentication
| Method | Endpoint | Description |
|:---|:---|:---|
| `POST` | `/api/v1/register` | Register new user |
| `POST` | `/api/v1/login` | Login and get token |
| `POST` | `/api/v1/logout` | Revoke current token |
| `GET` | `/api/v1/user` | Get authenticated user info |
| `PATCH` | `/api/v1/user/password` | Update password |

#### Documents
| Method | Endpoint | Description |
|:---|:---|:---|
| `GET` | `/api/v1/documents` | List docs (search, filter, sort, pagination) |
| `GET` | `/api/v1/documents/{id}` | Get document details |
| `POST` | `/api/v1/documents` | Upload/create document |
| `PATCH` | `/api/v1/documents/{id}` | Update metadata |
| `DELETE` | `/api/v1/documents/{id}` | Delete document |
| `GET` | `/api/v1/documents/{id}/download` | Download file |
| `GET` | `/api/v1/documents/{id}/preview` | Preview inline in browser |

#### Dashboard
| Method | Endpoint | Description |
|:---|:---|:---|
| `GET` | `/api/v1/dashboard/stats` | Document and download statistics |
| `GET` | `/api/v1/dashboard/activities` | Recent activity feed |

#### Master Data
| Method | Endpoint | Description |
|:---|:---|:---|
| `GET` | `/api/v1/departments` | List all departments |
| `GET` | `/api/v1/categories` | List document categories |

#### Admin
| Method | Endpoint | Description |
|:---|:---|:---|
| `GET` | `/api/v1/users` | List all users |
| `POST` | `/api/v1/users` | Create user |
| `PATCH` | `/api/v1/users/{id}` | Update user |
| `DELETE` | `/api/v1/users/{id}` | Delete user |

---

## 💻 Frontend (React + Vite)

A modern React SPA with Tailwind CSS styling and Axios for API communication.

### 📦 Local Setup
```bash
cd frontend
npm install
cp .env.example .env       # Set VITE_API_URL to your backend URL
npm run dev
```

### Pages
| Route | Access | Description |
|-------|--------|-------------|
| `/login` | Public | Login page |
| `/dashboard` | All roles | Stats and activity feed |
| `/documents` | All roles | Document list with search/filter |
| `/documents/upload` | Manager+ | Upload new document |
| `/documents/:id` | All roles | Document details and preview |
| `/profile` | All roles | Profile and password management |
| `/admin/users` | Admin only | User management |
| `/admin/categories` | Admin only | Category management |

---

## ✨ Core Features

- **RBAC** — Secure access for Admin, Manager, and Employee roles
- **Search & Filter** — Partial title/description search with metadata filtering
- **Secure Downloads** — Authorized file streaming with download counters
- **Document Preview** — Inline preview for PDF and image files
- **Dashboard** — Statistics charts and recent activity feed
- **Profile Management** — Password update for authenticated users
- **Sorting & Pagination** — Sort by name, date, downloads, size (20 per page)

---

## 🚢 Deployment

This project uses **automated CI/CD** via GitHub Actions. Every push to `main` triggers:

1. **Database Migration** → Supabase PostgreSQL
2. **Backend Deploy** → Vercel (Laravel PHP serverless)
3. **Frontend Deploy** → Vercel (React static files)

Backend and frontend deploy **in parallel** for faster pipelines.

👉 **Full deployment guide:** [DEPLOYMENT_GUIDE.md](./DEPLOYMENT_GUIDE.md)

### Quick Reference — GitHub Secrets Required

| Secret | Purpose |
|--------|---------|
| `VERCEL_TOKEN` | Vercel API authentication |
| `VERCEL_ORG_ID` | Vercel team/org identifier |
| `VERCEL_PROJECT_ID_BACKEND` | Vercel backend project ID |
| `VERCEL_PROJECT_ID_FRONTEND` | Vercel frontend project ID |
| `BACKEND_APP_KEY` | Laravel encryption key |
| `SUPABASE_DIRECT_URL` | PostgreSQL connection string |

---

## 🔐 Default Credentials

After seeding the database:

| Role | Email | Password |
|------|-------|----------|
| Admin | `admin@example.com` | `password` |
