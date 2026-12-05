# TrabaGo — Region 7 (Central Visayas) Employment & Skills Facilitation Platform

> **Official Integrated Digital Platform for the Department of Manpower Development and Placement (DMDP) & Public Employment Service Office (PESO) — Region 7 (Central Visayas)**

---

## 📌 Project Overview

**TrabaGo** is an enterprise-grade, multi-role web platform and cross-platform mobile application designed to modernize public employment facilitation, vocational skills certification, employer accreditation, and workforce placement analytics across **Region 7 (Central Visayas — Cebu, Bohol, Negros Oriental, and Siquijor)**.

Built with an **Emerald Green** design system, TrabaGo bridges jobseekers with accredited corporate employers through position- and skill-based AI matching, DOLE NSRP compliance, automated OCR ID verification, self-paced vocational training, enterprise upload/XSS security, and transparent PESO/JPO coordination.

---

## 🏗️ System Architecture & Access Model

The TrabaGo ecosystem consists of two synchronized client interfaces connected to a unified Laravel REST API backend and a dedicated Python OCR microservice:

```mermaid
graph TD
    subgraph Clients
        Web["💻 Web Portal (Blade + Tailwind + Alpine.js)<br/>Admin, Trainer, JPO, Employer, Jobseeker"]
        Mobile["📱 Mobile App (React Native + Expo / Android APK)<br/>Exclusively for Jobseekers"]
    end

    subgraph Backend["⚙️ TrabaGo Core Backend (Laravel 12)"]
        Security["Global Security Middleware<br/>XSS Sanitization, .exe Block, PDF JS Strip"]
        Sanctum["Auth Guard & Sanctum Token Engine"]
        API["REST API (/api/*) & Web Routes"]
        Reverb["Realtime WebSockets (Laravel Reverb :8080)"]
        OCR["Python PaddleOCR + Flask Service (:5000)"]
    end

    subgraph Storage["🗄️ Persistence Layer"]
        DB[("Database (SQLite / MySQL / SQL Server)<br/>AES-256 Encrypted PII & Soft Deletes")]
        Disk[("Storage Disk (Document Hub & Certs)")]
    end

    Web --> Security
    Mobile --> Sanctum --> Security
    Security --> API
    API --> DB
    API --> Disk
    API --> OCR
    API --> Reverb
    Reverb -. Realtime Events .-> Web
    Reverb -. Push Updates .-> Mobile
```

> [!IMPORTANT]
> **Mobile Access Policy**: The mobile application is **strictly reserved for Jobseekers**. Administrative, verification, and facilitation roles (**Admin**, **Trainer**, **JPO**, and **Employer**) access their portals via the **Web Application**.

---

## 🆕 What's New (`jimmy-v2`)

### 1. 🤖 OCR Government ID Verification & Auto-Fill
- **Automatic Field Extraction**: Uploads of valid Philippine government IDs are scanned via PaddleOCR (`app/scripts/ocr_server.py` + `IdDocumentVerificationService`) to automatically extract and pre-fill First Name, Middle Name, Last Name, Birth Date, and Sex during jobseeker registration.
- **File Replacement & Removal**: Jobseekers can replace or remove uploaded IDs directly during OCR verification.

### 2. 🎯 Position-Based Job Matching & Streamlined Registration
- **Preferred Position Priority**: `SkillMatchingService` prioritizes jobseekers' preferred occupations (`occupation1`, `occupation2`) over listed skills so qualified candidates still receive accurate match scores even without listing extra skills.
- **Optional 21st-Century Skills**: Jobseeker registration and requirement checks no longer block applicants who leave optional skills blank.

### 3. 🏢 Employer Bulk CSV Job Posting & Hired Applicants Tracking
- **Bulk CSV Import**: Accredited employers can upload a CSV file (`employer.job-postings.bulk_csv`) to generate multiple job postings at once, with automatic per-row AI screening and strict HTTPS validation on `application_link`.
- **Preferred Positions & Hired Applicants Table**: The Employer Referred Jobseekers portal now displays each candidate's preferred positions alongside a dedicated **Hired Applicants** summary table.

### 4. 🔐 Enterprise Security, AES-256 Encryption & AI Submission Screening
- **AES-256 Encryption at Rest**: Custom Eloquent casts (`SafeEncrypted` and `SafeEncryptedArray`) encrypt sensitive jobseeker PII (such as residential addresses and 4Ps household IDs) in the database while remaining backwards-compatible with existing plaintext rows.
- **Global Input & Upload Security Middleware (`SanitizeAndSecureInputs` + `SecurityUploadService`)**:
  - Strips `<script>`, `<iframe>`, inline `on*` event handlers, and `javascript:` payloads across form inputs.
  - Blocks executable/script uploads (`.exe`, `.bat`, `.msi`, `.php`, `.sh`, etc.) by extension, double-extension (e.g. `resume.exe.pdf`), MIME type, and binary magic bytes (`MZ`).
  - Detects and neutralizes embedded JavaScript actions (`/JavaScript`, `/JS`, `/OpenAction`, `/Launch`, etc.) inside uploaded PDF documents.
  - Enforces security response headers (`X-Content-Type-Options`, `X-Frame-Options`, `X-XSS-Protection`, `Referrer-Policy`).
- **Strict HTTPS Link Validation (`SecureHttpsUrl`)**: Rejects insecure `http://` or script-scheme URLs on portfolios and external job application links.
- **AI Submission Screening (`SubmissionScreeningService`)**: Automatically screens registrations and job postings for fraudulent recruitment language, XSS payloads, anomalies, and insecure URLs, storing `ai_screening_status` and `ai_screening_notes`.

### 5. 🗄️ Automated 1–2 Year Data Retention Policy (Soft Deletes)
- Added soft-delete support (`deleted_at`) on `users` and `jobseekers` via migration `2026_12_04_000001_add_soft_deletes_and_security_columns`.
- Added scheduled Artisan command `php artisan jobseekers:prune-unhired` (runs daily via `routes/console.php`, configurable via `--years=1|2`, `--dry-run`, or `TRABAGO_RETENTION_YEARS`) to soft-delete unhired jobseekers after 1–2 years while preserving employed/hired records and logging audit trails.

### 6. 📱 Mobile App Overhaul, TrabaGo Branding & Android APK Distribution
- **Official TrabaGo App Icons & Splash Screen**: Replaced default Expo icons with custom TrabaGo brand assets (`icon.png`, Android adaptive foreground/background, Android 13+ Material You monochrome icon, `splash-icon.png`, and `favicon.png`).
- **EAS Android APK Builds (`mobile/eas.json`)**: Pre-configured `preview` and `production` APK build profiles for direct sideloading on Android devices.
- **In-App Server Settings**: Users and testers can switch the backend API URL directly from the mobile Login screen without rebuilding the APK.
- **UI/UX Enhancements**: Added `ExpandableText` and `SkeletonLoader` components in mobile, `<x-truncated-text>` ("See more / See less") component on web, and refreshed mobile flows across Jobs, Applications, Training, Profile, Credentials Vault, and Registration.

---

## ✨ Core Platform Capabilities

- **User Demographics & Region 7 Inclusions (PSIC / NSRP)**: Supports LGBTQ+, Senior Citizens, PWD, and Immigrant Worker demographics across Cebu, Bohol, Negros Oriental, and Siquijor.
- **Jobseeker Privacy & Formal Offer Acceptance**: Current employment status remains private from employers; candidates explicitly **Accept** or **Decline** formal job offers before transitioning to **Hired**.
- **Employer Accreditation & HR Recovery**: Dual corporate emails, official Certificates of Accreditation (`DMDP-EMP-YYYY-XXXXX`), JPO rejection/resubmission loop, and Admin credential recovery ("Update Email/Pass").
- **Vocational Training & Digital Certificates**: Course modules, trainer-authored quizzes & practical assessments, and verifiable certificates (`DMDP-CERT-YYYY-XXXXXX`).
- **Document Vault & Monthly Placement Reports**: Multi-document storage with previews plus Employer → JPO → Admin monthly placement reporting workflow.

---

## 🛠️ Technology Stack

| Layer | Technology |
| :--- | :--- |
| **Backend Framework** | Laravel 12 (PHP 8.2+) |
| **Database** | SQLite / MySQL / Microsoft SQL Server |
| **Authentication** | Laravel Session Guards & Laravel Sanctum Tokens |
| **Realtime WebSockets** | Laravel Reverb (Port 8080) |
| **ID OCR Microservice** | Python 3.12, Flask, PaddleOCR (Port 5000) |
| **Web Frontend** | Blade Components, TailwindCSS, Alpine.js, Vite |
| **Mobile Application** | React Native, Expo SDK, Expo Router, EAS Build |
| **Testing Suite** | PHPUnit Feature & Unit Tests |

---

## 🚀 Setup & Installation Guide

### Prerequisites
- **PHP 8.2+** (`pdo`, `mbstring`, `openssl`, `curl`, `fileinfo`, `sqlite3` / `pdo_mysql`)
- **Composer** (v2+)
- **Node.js** (v18+) & **npm**
- **Python 3.12** with `flask` and `paddleocr` installed (for automatic ID OCR verification)
- **Git**

---

### Step 1: Clone & Checkout `jimmy-v2`

```bash
git clone https://github.com/lenoj1111/TrabaGo.git
cd TrabaGo
git checkout jimmy-v2
```

---

### Step 2: Install Dependencies

```bash
# 1. Backend PHP dependencies
composer install

# 2. Web frontend dependencies
npm install

# 3. Mobile app dependencies (optional, if running or building mobile)
cd mobile
npm install
cd ..
```

---

### Step 3: Environment Configuration

```bash
# Copy root .env file
cp .env.example .env

# Generate application encryption key (also powers AES-256 PII casts)
php artisan key:generate
```

Verify key settings in `.env`:
```env
APP_NAME=TrabaGo
APP_ENV=local
APP_KEY=base64:...
APP_DEBUG=true
APP_URL=http://localhost:8000

# Database (SQLite default, or switch to mysql)
DB_CONNECTION=sqlite

# Laravel Reverb (WebSockets)
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=trabago-app
REVERB_APP_KEY=ckzj1ifqrv7u8cszy3tq
REVERB_APP_SECRET=reverb-secret-key
REVERB_HOST="localhost"
REVERB_PORT=8080
REVERB_SCHEME="http"

# Python OCR Service
OCR_SERVER_URL=http://127.0.0.1:5000

# Unhired Jobseeker Retention Period (1 or 2 years)
TRABAGO_RETENTION_YEARS=1
```

If running the mobile app, also configure `mobile/.env`:
```bash
cp mobile/.env.example mobile/.env
```
Update `EXPO_PUBLIC_REVERB_HOST` (and optionally `EXPO_PUBLIC_API_URL`) in `mobile/.env` to your computer's LAN IPv4 address (check via `ipconfig` on Windows or `ifconfig` on macOS/Linux).

---

### Step 4: Database Migrations, Seeding & Storage Link

```bash
# Run all migrations (including soft deletes & AI screening columns) and seed default accounts
php artisan migrate --seed

# Create storage symbolic link (required for documents, logos, and certificates)
php artisan storage:link
```

---

## 🖥️ How to Run the Full System

Open separate terminal windows for each service:

### Terminal 1: Laravel Web & REST API Server
```bash
php artisan serve --host=0.0.0.0 --port=8000
```
- **Web Portal:** `http://localhost:8000`
- **REST API Base:** `http://localhost:8000/api`
- Using `--host=0.0.0.0` allows physical phones on the same Wi-Fi to reach the API via `http://<YOUR_LAN_IP>:8000/api`.

### Terminal 2: Web Frontend Assets (Vite)
```bash
npm run dev
# Or build static assets once for production:
# npm run build
```

### Terminal 3: Realtime WebSockets (Laravel Reverb)
```bash
php artisan reverb:start --host=0.0.0.0 --port=8080
```

### Terminal 4: ID OCR Microservice (Required for Automatic ID Verification)
```powershell
py -3.12 app\scripts\ocr_server.py
```
Wait for **`Models loaded! Server is ready.`** before uploading IDs. The service listens on `127.0.0.1:5000`.

### Terminal 5: Mobile App (Optional — Expo Go or Android APK)

**Option A — Run in Development with Expo Go:**
```bash
cd mobile
npx expo start -c
```
- Press **`w`** for web browser preview (`http://localhost:8081`).
- Scan the QR code with **Expo Go** on your phone (make sure phone & PC are on the same Wi-Fi).

**Option B — Build & Share a Standalone Android APK (EAS Build):**
```bash
cd mobile
eas login
eas build --platform android --profile preview
```
- Once finished, share the generated `.apk` download link (or QR code from Expo) with team members.
- Teammates on a different network or local server can change the API URL directly inside the APK using the **Server Settings** button on the mobile Login screen.

### Optional: Data Retention Scheduler
To run scheduled jobs locally (such as the daily unhired jobseeker soft-delete retention job):
```bash
# Run Laravel scheduler continuously
php artisan schedule:work

# Or preview / execute the retention policy manually
php artisan jobseekers:prune-unhired --years=1 --dry-run
php artisan jobseekers:prune-unhired --years=1
```

---

## 👥 Official Seeded Accounts

All default seeded accounts use the password: **`password123`**

| Role | Email Address | Default Password | Portal URL |
| :--- | :--- | :--- | :--- |
| 🛡️ **System Administrator** | `admin@trabago.com` | `password123` | `/admin/dashboard` |
| 🎓 **Skills Trainer** | `trainer@trabago.com` | `password123` | `/trainer/dashboard` |
| 👔 **Job Placement Officer (JPO)** | `jpo@trabago.com` | `password123` | `/jpo/dashboard` |
| 🏢 **Employer** | *Self-registered / Seeded* | *User defined* | `/employer/home` |
| 💼 **Jobseeker** | *Self-registered* | *User defined* | `/jobseeker/home` or Mobile |

---

## 🧪 Testing & Verification

```bash
# Run full PHPUnit test suite
php artisan test

# Run Panelist Enhancements tests (OCR, matching, AES-256, CSV, security, retention)
php artisan test --filter=PanelistEnhancementsTest

# Run Admin Accreditation & Security tests
php artisan test --filter=AdminAccreditationAndSecurityTest

# Verify Mobile TypeScript types
cd mobile && npx tsc --noEmit
```

---

## 📤 How to Push Code to `jimmy-v2`

> **Tip:** Avoid committing large Word documents (`*.docx`) or Python cache folders (`app/scripts/__pycache__/`).

### Recommended: Commit & Push Directly to `origin/jimmy-v2`
Works even if you are currently on another branch (such as `zel-main`):
```bash
# 1. Stage project changes (excluding .docx files)
git add app bootstrap config database mobile public resources routes tests README.md package.json package-lock.json

# 2. Ensure Python cache is not staged
git reset -- app/scripts/__pycache__

# 3. Commit your changes
git commit -m "feat: panelist security/AI enhancements, TrabaGo app icons, EAS APK config, and README updates"

# 4. Push directly to remote jimmy-v2
git push origin HEAD:jimmy-v2

# 5. (Optional) Sync your local jimmy-v2 branch to the new commit
git branch -f jimmy-v2 HEAD
```

### Standard Flow (When Already Checked Out on `jimmy-v2`)
```bash
git checkout jimmy-v2
git add app bootstrap config database mobile public resources routes tests README.md package.json package-lock.json
git reset -- app/scripts/__pycache__
git commit -m "your commit message"
git push origin jimmy-v2
```

---

## 📄 License & Credits
- **Project**: TrabaGo
- **Agency**: Department of Manpower Development and Placement (DMDP) / Public Employment Service Office (PESO) — Region 7
- **License**: Open-source under the [MIT License](LICENSE)
