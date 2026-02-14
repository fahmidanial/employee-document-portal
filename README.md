# Employee Document Portal

Build a full-stack document management system where employees can access company documents based on their role and department. The system enables managers to upload documents, employees to search and download them, and administrators to manage the entire system.

# Business Context

ABC Corporation has 200+ employees across 5 departments experiencing:
1. Security risks from improper document access
2. Time wasted searching for documents
3. Version confusion from scattered files
4. No audit trail of document access
Your solution will centralize document management with proper access control and searchability.

# 🚀 Backend (Laravel 12)

The backend provides a secure REST API with RBAC, document management, and advanced search/filtering.

### 🛠️ Tech Stack
- **Framework:** Laravel 12
- **Authentication:** Laravel Sanctum
- **Database:** PostgreSQL
- **Data Seeding:** Custom localized data using [Faker](https://fakerphp.org/).
- **Dummy Files:** Dummy files are stored in the `storage/app/public` directory. You can use [File Examples](https://file-examples.com/) to generate dummy files.
- **Server:** Recommended to use [Laravel Herd](https://herd.laravel.com/).

### 📦 Setup & Installation
1. `cd backend`
2. `composer install`
3. `cp .env.example .env` (Configure your database)
4. `php artisan migrate --seed`
5. `php artisan key:generate`
5. Serve using Laravel Herd or `php artisan serve`.

### 🔍 Testing with Bruno
We use **Bruno** for API testing. The collection is located in `/bruno`.
1. Open the `/bruno` folder in [Bruno](https://www.usebruno.com/).
2. Select the `Local` environment.
3. Start with **Auth / Login Admin** to authenticate.

### 🛣️ API Endpoints

#### Authentication
| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `POST` | `/api/v1/register` | Register new user |
| `POST` | `/api/v1/login` | Login and get token |
| `POST` | `/api/v1/logout` | Revoke current token |
| `GET` | `/api/v1/user` | Get authenticated user info |
| `PATCH` | `/api/v1/user/password` | Update authenticated user password |

#### Documents
| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/documents` | List docs (Search, Filter, Sort & Pagination) |
| `GET` | `/api/v1/documents/{id}` | Get document details |
| `POST` | `/api/v1/documents` | Upload/Create document |
| `PATCH` | `/api/v1/documents/{id}` | Update metadata |
| `DELETE` | `/api/v1/documents/{id}` | Delete document |
| `GET` | `/api/v1/documents/{id}/download` | Download file & inc counter |
| `GET` | `/api/v1/documents/{id}/preview` | Preview supported documents inline in browser |

#### Dashboard
| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/dashboard/stats` | Get document and download statistics |
| `GET` | `/api/v1/dashboard/activities` | Get recent document activity feed |

#### Master Data
| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/departments` | List all departments |
| `GET` | `/api/v1/categories` | List document categories |

---

# 💻 Frontend (React + Vite)

A modern React application built with Vite and Tailwind CSS.

### 🛠️ Tech Stack
- **Framework:** ReactJS
- **Build Tool:** Vite
- **Styling:** Tailwind CSS
- **API Client:** Axios

### 📦 Setup & Installation
1. `cd frontend`
2. `npm install`
3. Convert `.env.example` to `.env`:
   ```bash
   cp .env.example .env
   ```
4. Update `VITE_API_URL` in `.env` if your backend URL is different (e.g., `https://backend.test/api/v1`).
5. `npm run dev`

---

# ✨ Core Features
- **RBAC:** Secure access for Admin, Manager, and Employee.
- **Search & Filter:** Combined AND logic for partial title/desc search and metadata filtering.
- **Secure Downloads:** Incrementing counters and authorized file streaming.
- **Enhanced UX:** Document preview, dashboard insights, profile/password management, sorting, and pagination.

## 🏆 Bonus Features

### Level 1 (+5 points each)
1. Document preview in browser
2. Download statistics dashboard with charts
3. Recent activity feed on dashboard
4. User profile page with password update
5. Sort documents by name, date, downloads, size
6. Pagination (20 documents per page)


