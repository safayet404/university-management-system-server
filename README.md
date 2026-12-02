# UniCore UIMS — Backend API

<div align="center">

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-316192?style=for-the-badge&logo=postgresql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Ready-2496ED?style=for-the-badge&logo=docker&logoColor=white)

**A comprehensive University Information Management System REST API**

</div>

---

## 📋 Table of Contents
- [Overview](#overview)
- [Tech Stack](#tech-stack)
- [Features](#features)
- [Getting Started](#getting-started)
- [Environment Variables](#environment-variables)
- [API Endpoints](#api-endpoints)
- [Database Schema](#database-schema)
- [Docker Deployment](#docker-deployment)
- [Default Credentials](#default-credentials)
- [Institutions and the platform admin](#institutions-and-the-platform-admin)

---

## Overview

UniCore UIMS Backend is a RESTful API built with Laravel 12 that powers a full university management system. It handles everything from student admissions to graduation — including courses, enrollments, attendance, exams, grades, fees, library, and more.

---

## Tech Stack

| Technology | Version | Purpose |
|------------|---------|---------|
| PHP | 8.3 | Runtime |
| Laravel | 12 | Framework |
| PostgreSQL | 16 | Database |
| Laravel Sanctum | 4.x | API Authentication |
| Spatie Permission | 6.x | Roles & Permissions |
| Spatie Activity Log | 4.x | Audit Logging |
| Maatwebsite Excel | 3.x | Excel Export |
| DomPDF | 3.x | PDF Generation |
| Neon / Render | - | Hosting |

---

## Features

| Module | Description |
|--------|-------------|
| 🔐 **Authentication** | Token-based auth via Sanctum, login by email/employee ID/student ID |
| 👥 **Users & Roles** | 9 roles, 94 permissions, full RBAC |
| 🎓 **Students** | Profiles, CGPA tracking, academic status |
| 👨‍🏫 **Faculty** | Profiles, designations, research stats |
| 🏫 **Departments & Programs** | Academic structure management |
| 📚 **Courses** | Course catalog with faculty assignment |
| 📝 **Enrollments** | Student course registration with approval workflow |
| ✅ **Attendance** | Session-based attendance with P/A/L/E marking |
| 📄 **Exams** | Exam scheduling and result management |
| 📊 **Grades** | Grade entry, GPA calculation, CGPA updates |
| 💰 **Fee Management** | Invoice generation, payment collection, defaulters |
| 🎯 **Admissions** | Application pipeline from applied to enrolled |
| 📖 **Library** | Book catalog, issue/return, fine management |
| 🗓️ **Timetable** | Weekly schedule with conflict detection |
| 🔔 **Notifications** | In-app notifications with broadcast support |
| 📈 **Reports** | PDF reports for students, fees, attendance, grades |
| ⚙️ **Settings** | System-wide configuration management |
| 📋 **Activity Logs** | Full audit trail for all operations |

---

## Getting Started

### Prerequisites
- PHP 8.3+
- Composer
- PostgreSQL 15+
- Git

### Local Setup

```bash
# Clone the repository
git clone https://github.com/YOUR_USERNAME/unicore-backend.git
cd unicore-backend

# Install dependencies
composer install

# Copy environment file
cp .env.example .env

# Generate application key
php artisan key:generate

# Configure your database in .env
# DB_CONNECTION=pgsql
# DB_HOST=localhost
# DB_DATABASE=unicore
# DB_USERNAME=postgres
# DB_PASSWORD=your_password

# Run migrations and seed
php artisan migrate:fresh --seed

# Start development server
php artisan serve
```

The API will be available at `http://localhost:8000/api`

---

## Environment Variables

```env
APP_NAME=UniCore
APP_ENV=local
APP_KEY=base64:your-key-here
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=unicore
DB_USERNAME=postgres
DB_PASSWORD=your_password

# For Neon PostgreSQL
DB_SSLMODE=require

# CORS - set to your frontend URL
CORS_ALLOWED_ORIGINS=http://localhost:3000

# Seeding - password for all seeded accounts (must not be "password" in production)
SEED_USER_PASSWORD=password
# Docker only - seed an empty database on container start
SEED_DATABASE=false
# One-click read-only demo roles on the login page (empty = off)
DEMO_ROLES=admin,faculty,student

# Sanctum
SANCTUM_STATEFUL_DOMAINS=localhost:3000
```

---

## API Endpoints

### Authentication
```
POST   /api/auth/login
POST   /api/auth/logout
GET    /api/auth/me
PUT    /api/auth/profile
PUT    /api/auth/change-password
POST   /api/auth/avatar
```

### Academic
```
GET|POST          /api/students
GET|PUT|DELETE    /api/students/{id}
GET|POST          /api/faculty
GET|POST          /api/courses
GET|POST          /api/enrollments
PATCH             /api/enrollments/{id}/approve
PATCH             /api/enrollments/{id}/reject
```

### Operations
```
GET|POST          /api/attendance/sessions
POST              /api/attendance/mark
GET               /api/attendance/report
GET|POST          /api/exams
POST              /api/exams/{id}/results
GET|POST          /api/grades/course
POST              /api/grades/save
POST              /api/grades/publish
```

### Finance & Services
```
GET               /api/fees/invoices
POST              /api/fees/invoices/{id}/pay
GET|POST          /api/admissions
PATCH             /api/admissions/{id}/accept
POST              /api/admissions/{id}/enroll
GET               /api/timetable
GET               /api/reports/pdf/{type}
```

---

## Database Schema

The system uses **18 main tables**:

```
users                  → All system users
student_profiles       → Student-specific data
faculty_profiles       → Faculty-specific data
departments            → Academic departments
programs               → Degree programs
courses                → Course catalog
enrollments            → Student-course relationships
attendance_sessions    → Attendance class sessions
attendance_records     → Per-student attendance
exams                  → Exam schedules
exam_results           → Per-student exam marks
course_grades          → Final course grades
fee_structures         → Fee definitions
fee_invoices           → Student invoices
fee_payments           → Payment records
admissions             → Admission applications
timetable_slots        → Class schedule
notifications          → In-app notifications
settings               → System configuration
```

---

## Docker Deployment

```bash
# Build and run with Docker
docker build -f docker/Dockerfile -t unicore-backend .
docker run -p 8000:80 --env-file .env unicore-backend

# Or with docker-compose (from parent directory)
docker-compose up --build
```

---

## Default Credentials

The seeders create one demo account per role:

| Email | Role |
|-------|------|
| superadmin@unicore.edu | Super Admin |
| admin@unicore.edu | Admin |
| faculty@unicore.edu | Faculty |
| student@unicore.edu | Student |
| staff@unicore.edu | Staff |
| accountant@unicore.edu | Accountant |
| librarian@unicore.edu | Librarian |
| admission@unicore.edu | Admission Officer |

All of them get the password from `SEED_USER_PASSWORD`. Locally it defaults to `password`; in production the seeder refuses to run until you set a strong one. The Docker image only seeds when `SEED_DATABASE=true`.

### Read-only demo

Set `DEMO_ROLES` (e.g. `admin,faculty,student,accountant,librarian,admission-officer`) to show one-click demo buttons on the login page of institutions marked as demos. A demo session signs in as the first seeded account of that role without a password and is **read-only**: every non-GET request returns 403, so visitors can explore everything but cannot change data. `super-admin` is never offered, an empty `DEMO_ROLES` turns the demo off, and an institution that is not marked as a demo never offers it.

## Institutions and the platform admin

One deployment serves many universities, schools and coaching centres. Each institution has a **type** (university, school or coaching, fixed when it is created) and a **code** (e.g. `green-valley`) that its people enter on the sign-in page, or open directly with `/login?institution=green-valley`. Every row of data belongs to one institution (`institution_id`), and an institution only ever sees and changes its own rows; roles are per institution (Spatie permission teams), the permission list is shared.

A **platform admin** belongs to no institution. They sign in with their email (no code needed), see every institution at `/platform`, create new ones (with the standard roles, settings and, for schools and coaching centres, class levels and subjects, plus a first admin account with a temporary password), edit or suspend them, and give an institution's admin a new temporary password. Create one from the command line:

```bash
php artisan platform:admin you@example.com --name="Your Name"
```

With a single institution the sign-in page needs no code, so an existing one-institution deployment keeps working as before. The migration `2026_12_02_000001_make_the_app_multi_institution` moves an existing database into one institution named `APP_NAME` (or `INSTITUTION_NAME`) with the type `INSTITUTION_TYPE`.

The platform admin also keeps each institution's **subscription**: plan, monthly fee, paid-until date and the payments received (a payment extends the paid date without gaps). Admins see a reminder seven days before the paid date; after it, and `SUBSCRIPTION_GRACE_DAYS` more days (default 7), an institution with "lock when unpaid" can no longer sign in until a payment is recorded. No scheduler is needed: the state is worked out on every request.

## Files, notices, admissions and accounts

- **Files in the database.** Vercel has no writable disk, so logos, people's photos and notice attachments are kept in Postgres (`media`, `media_contents`), pictures made small first. Logos and photos are served at `/api/media/{token}` (an unguessable link); notice attachments only through the notice, to the people it is for. The logo appears on the sign-in page, the menu and every PDF; a student's photo on the ID and admit cards.
- **Notice board** (`notices.manage`): a notice for everyone, or for roles and sections/batches (their students and guardians), with a start and end time, an optional pop-up and up to five attachments. Readers see it at the top of the app and on the Notices page; posters see how many have read it.
- **Guardian logins**: from the guardian mobile number on student records (Guardian logins tab of a section or batch). Brothers and sisters share one login; the guardian picks a child in the header and sees that child's portal.
- **Online admission**: `/apply?institution=<code>` on the frontend, open while the admission office switches it on; applications arrive marked "Online", and applicants can check them with the application number and the guardian's mobile.
- **Income and expenses** (`accounts.read`, `accounts.manage`): salaries, rent, bills, donations and so on, besides student fees; the monthly statement (also as PDF) adds the fees collected.
---

## License

MIT License — feel free to use for educational purposes.