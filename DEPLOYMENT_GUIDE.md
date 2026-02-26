# Deployment Guide

This guide explains how to deploy the **Employee Document Portal** using **Supabase** (Database) and **Vercel** (Frontend).

---

## 🏗️ Architecture Overview

| Component | Platform | Role |
| :--- | :--- | :--- |
| **Database** | [Supabase](https://supabase.com) | PostgreSQL database with 500MB storage (Free). |
| **Backend API** | Choice of Hosting | Laravel PHP engine. Handles logic, auth, and PDF processing. |
| **Frontend UI** | [Vercel](https://vercel.com) | React static hosting. Fast, global CDN. |

---

## 🛠️ Step 1: Supabase Setup (Database)

1. **Create Project**: Sign in to [Supabase](https://supabase.com) and create a new project.
2. **Get Connection String**: 
   - Go to **Project Settings** > **Database**.
   - Copy the **URI** connection string.
   - It looks like: `postgres://postgres.[ID]:[PASSWORD]@aws-0-[REGION].pooler.supabase.com:5432/postgres`

---

## 💻 Step 2: Frontend Setup (Vercel)

1. **Import Repo**: Import this repository into Vercel.
2. **Environment Variables**:
   - Add `VITE_API_URL`: Your deployed backend URL.
3. **Build Settings**: Vercel will auto-detect Vite. The build command is `npm run build` and output directory is `dist`.

---

## 🛡️ Security & Reliability Best Practices

### 1. Secret Management
- **Never commit `.env` files**: Secrets stay local.
- **Use Platform Settings**: Always use the dashboard of your hosting provider for API keys and DB passwords.

### 2. Scalability
- **Supabase**: The free tier "pauses" if inactive for 7 days. If your backend starts throwing 500 errors after a break, log into Supabase to wake up the DB.
