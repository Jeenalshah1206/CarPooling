# RideShare — Online Car Pooling System

A web application connecting drivers and passengers for shared rides.

## Tech Stack

| Layer      | Technology              |
|------------|-------------------------|
| Frontend   | HTML5, Tailwind CSS, Vanilla JS |
| Backend    | PHP 8.3 (Core PHP)      |
| Database   | MySQL 8.0 (InnoDB)      |
| Local dev  | PHP built-in server     |

---

## Local Development Setup

### Prerequisites
- PHP 8.x (CLI + PDO MySQL extension)
- MySQL 8.x running locally
- `tailwindcss.exe` in project root (downloaded separately — see below)

### 1. Clone / place files

Place all project files in a single directory, e.g.:

```
C:\Users\YourName\Music\car pooling system\
```

### 2. Database

```sql
-- The database must already exist:
CREATE DATABASE IF NOT EXISTS Carpooling
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then apply the schema (safe, additive — will not drop data):

```bash
php database/migrate.php
```

### 3. Database credentials (local)

Edit `includes/db.php` constants:

```php
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'Carpooling');
define('DB_USER', 'root');
define('DB_PASS', 'root');   // your local MySQL root password
```

> ⚠️ Never commit real passwords to version control.

### 4. Build CSS

Download the Tailwind CLI binary for Windows:

```powershell
Invoke-WebRequest -Uri "https://github.com/tailwindlabs/tailwindcss/releases/latest/download/tailwindcss-windows-x64.exe" -OutFile tailwindcss.exe
```

Then build:

```bash
# One-time build
.\tailwindcss.exe -i assets/css/app.src.css -o assets/css/app.css

# Watch mode (auto-rebuild while developing)
.\tailwindcss.exe -i assets/css/app.src.css -o assets/css/app.css --watch
```

### 5. Start the PHP server

From the project root:

```bash
php -S localhost:8000
```

Open **http://localhost:8000** in your browser.

---

## First Admin Account

Register a normal user account, then promote them to admin via SQL:

```sql
UPDATE users SET role = 'admin' WHERE email = 'your@email.com';
```

---

## Implementation Status

| Phase | Feature              | Status     |
|-------|----------------------|------------|
| 0     | Inspection & plan    | ✅ Complete |
| 1     | Foundation / schema  | ✅ Complete |
| 2     | Authentication       | 🔲 Planned  |
| 3     | Public UI + Dashboard| 🔲 Planned  |
| 4     | Ride management      | 🔲 Planned  |
| 5     | Booking system       | 🔲 Planned  |
| 6     | Profile              | 🔲 Planned  |
| 7     | Admin panel          | 🔲 Planned  |
| 8     | Polish & verification| 🔲 Planned  |

---

## Folder Structure

```
├── index.php               ← Landing page (Phase 3)
├── register.php            ← Registration (Phase 2)
├── login.php               ← Login (Phase 2)
├── logout.php              ← Logout (Phase 2)
├── dashboard.php           ← Role-aware dashboard (Phase 3)
├── find-rides.php          ← Ride search (Phase 4)
├── ride-details.php        ← Ride detail page (Phase 4)
├── book-ride.php           ← Booking request (Phase 5)
├── my-bookings.php         ← Passenger bookings (Phase 5)
├── profile.php             ← Profile management (Phase 6)
├── offer-ride.php          ← Driver creates ride (Phase 4)
├── my-rides.php            ← Driver's rides (Phase 4)
├── ride-requests.php       ← Driver accepts/rejects (Phase 5)
├── about.php               ← About page (Phase 3)
├── contact.php             ← Contact page (Phase 3)
├── admin/
│   ├── index.php           ← Admin dashboard (Phase 7)
│   ├── users.php           ← User management (Phase 7)
│   ├── rides.php           ← Ride management (Phase 7)
│   └── bookings.php        ← Booking management (Phase 7)
├── includes/
│   ├── db.php              ← Database connection ✅
│   ├── auth.php            ← Auth helpers ✅
│   ├── csrf.php            ← CSRF protection ✅
│   ├── functions.php       ← Utility functions ✅
│   ├── header.php          ← Site header ✅
│   └── footer.php          ← Site footer ✅
├── assets/
│   ├── css/
│   │   ├── app.src.css     ← Tailwind source ✅
│   │   └── app.css         ← Compiled CSS (generated) ✅
│   ├── js/
│   │   └── app.js          ← Global JS ✅
│   └── images/
├── database/
│   ├── schema.sql          ← Safe additive schema ✅
│   └── migrate.php         ← Schema runner ✅
├── tailwind.config.js      ← Tailwind config ✅
├── .gitignore              ✅
├── AGENTS.md               ← Project rules ✅
└── README.md               ← This file ✅
```
