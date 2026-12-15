# RideShare (Carpooling) — Invigilator & Viva Explanation Guide

This document explains the **Schema**, **Database Design**, **UI/UX**, and **Reporting** architecture of the RideShare Carpooling web application (`PHP 8.3` + `MySQL 8.0 InnoDB` + `Tailwind CSS`).

---

## 1. Database Schema

The `Carpooling` database (`database/schema.sql`) uses **InnoDB** with `utf8mb4_unicode_ci` and consists of **7 relational tables**:

```mermaid
erDiagram
    users ||--o{ vehicles : "owns (CASCADE)"
    users ||--o{ rides : "drives (RESTRICT)"
    vehicles ||--o{ rides : "used_in (SET NULL)"
    rides ||--o{ bookings : "receives (RESTRICT)"
    users ||--o{ bookings : "books (RESTRICT)"
    bookings ||--o| driver_reviews : "rated_by (CASCADE)"
    rides ||--o{ driver_reviews : "for_ride (CASCADE)"
    users ||--o{ driver_reviews : "driver_or_passenger (CASCADE)"

    users {
        INT id PK
        VARCHAR name
        VARCHAR email UK
        VARCHAR phone
        ENUM gender "male, female, other"
        VARCHAR password_hash
        ENUM role "passenger, driver, admin"
        ENUM status "active, suspended"
        DATETIME created_at
    }

    vehicles {
        INT id PK
        INT driver_id FK
        ENUM vehicle_category "two_wheeler, three_wheeler, four_wheeler"
        VARCHAR make_model
        VARCHAR registration_number UK
        VARCHAR color
        TINYINT seat_capacity
        DATETIME created_at
    }

    rides {
        INT id PK
        INT driver_id FK
        INT vehicle_id FK
        VARCHAR origin
        VARCHAR destination
        DATETIME departure_at
        TINYINT total_seats
        TINYINT available_seats
        DECIMAL price_per_seat
        ENUM status "published, cancelled, completed"
        ENUM gender_preference "any, male, female"
        DATETIME urgent_until
        TEXT notes
        DATETIME created_at
    }

    bookings {
        INT id PK
        INT ride_id FK
        INT passenger_id FK
        TINYINT seats_requested
        DECIMAL price_per_seat_snapshot
        DECIMAL total_price
        ENUM status "pending, confirmed, rejected, cancelled, completed"
        DATETIME passenger_confirmed_at
        TEXT message
        DECIMAL pickup_lat "CHECK -90..90"
        DECIMAL pickup_lng "CHECK -180..180"
        VARCHAR pickup_maps_url "https Google Maps"
        VARCHAR pickup_address
        DATETIME created_at
    }

    driver_reviews {
        INT id PK
        INT booking_id UK
        INT ride_id FK
        INT driver_id FK
        INT passenger_id FK
        TINYINT rating
        TEXT review_text
        DATETIME created_at
    }

    activity_logs {
        BIGINT id PK
        INT actor_id
        ENUM actor_role "passenger, driver, admin, system"
        VARCHAR action
        VARCHAR entity_type
        INT entity_id
        VARCHAR description
        TIMESTAMP created_at
    }

    contact_messages {
        INT id PK
        VARCHAR name
        VARCHAR email
        VARCHAR subject
        TEXT message
        TINYINT is_read
        DATETIME created_at
    }
```

### Table Summary

| Table | Purpose | Key Constraints & Indexes |
|---|---|---|
| `users` | Stores passengers, drivers, and admins | `PRIMARY KEY (id)`, `UNIQUE KEY uq_email (email)` |
| `vehicles` | Stores driver vehicles (`two_wheeler`, `three_wheeler`, `four_wheeler`) | `UNIQUE KEY uq_reg (registration_number)`, `KEY idx_driver (driver_id)`, FK `driver_id` (`ON DELETE CASCADE`) |
| `rides` | Stores published, completed, and cancelled trips | Indexes on `origin(50)`, `destination(50)`, `departure_at`, `status`, `driver_id`, `urgent_until`; FKs `driver_id` (`RESTRICT`), `vehicle_id` (`SET NULL`) |
| `bookings` | Stores seat requests, confirmations, cancellations, exact pickup location, and completion confirmations | Indexes on `passenger_id`, `ride_id`, `status`; FKs `ride_id` (`RESTRICT`), `passenger_id` (`RESTRICT`); `CHECK` constraints on `pickup_lat` (`-90..90`) & `pickup_lng` (`-180..180`) |
| `driver_reviews` | Stores 1–5 star ratings and reviews after ride completion | `UNIQUE KEY uq_booking_review (booking_id)` (1 review per booking), `KEY idx_driver_rating (driver_id)` |
| `activity_logs` | Immutable audit trail of user, driver, and admin actions | `BIGINT UNSIGNED`, indexes on `created_at`, `actor_id`, `action` |
| `contact_messages` | Public contact form inquiries for admin review | `KEY idx_email (email)` |

---

## 2. Database Design & Engineering Decisions

1. **Third Normal Form (3NF) & Separation of Concerns**:
   - **Users vs. Vehicles vs. Rides**: Vehicles are normalized into their own `vehicles` table so drivers can reuse a vehicle across multiple rides without duplicating model, category, color, or registration number.
   - **Unified `users` Table**: Passengers, drivers, and admins share one `users` table differentiated by `role` and moderated via `status` (`active` / `suspended`), avoiding duplicate authentication tables.

2. **ACID Transactions & Pessimistic Row Locking (`SELECT ... FOR UPDATE`)**:
   - In `book-ride.php`, `ride-requests.php`, `offer-ride.php`, and `my-bookings.php`, critical state transitions run inside `beginTransaction()` / `commit()` with `FOR UPDATE` row locks.
   - **Prevents Overbooking**: When accepting a booking (`ride-requests.php`), the ride row is locked with `FOR UPDATE`, ensuring two concurrent acceptances cannot push `available_seats` below `0`.
   - **Single Active Ride / Booking Enforcement**:
     - `offer-ride.php` locks the driver's user row and checks `rides` for an existing `status = 'published'` row—a driver can only list **1 active ride at a time** until it is completed or cancelled.
     - `book-ride.php` locks the passenger's user row and checks `bookings` JOIN `rides` for any `pending` or `confirmed` booking on a `published` ride—a passenger can only hold **1 active booking at a time**.

3. **Referential Integrity Policies (`RESTRICT`, `CASCADE`, `SET NULL`)**:
   - `rides.driver_id`, `bookings.ride_id`, and `bookings.passenger_id` use **`ON DELETE RESTRICT`** so historical trips, bookings, and income records can never be accidentally wiped by deleting a user or ride.
   - `vehicles.driver_id` uses **`ON DELETE CASCADE`** (a driver's unused vehicles belong only to them), while `rides.vehicle_id` uses **`ON DELETE SET NULL`** so past ride records stay intact if a vehicle is removed.

4. **Price Snapshots (`price_per_seat_snapshot`, `total_price`)**:
   - `bookings` stores the exact per-seat price and total price at booking time. Even if ride prices change later, historical passenger receipts and driver income reports remain accurate.

5. **Two-Step Ride Completion & Review Integrity**:
   - The driver marks a ride `completed` (`my-rides.php`), then the passenger confirms completion (`bookings.passenger_confirmed_at` in `my-bookings.php`).
   - Only after `passenger_confirmed_at` is set can the passenger submit a review, and `UNIQUE KEY uq_booking_review (booking_id)` prevents duplicate reviews at the database level.

6. **Last-Minute Cancellation Priority (`urgent_until`)**:
   - When a confirmed booking is cancelled close to departure, `rides.urgent_until` is set so `find-rides.php` highlights and sorts urgent seats first.

7. **Decoupled Audit Log (`activity_logs`)**:
   - Intentionally omits foreign keys so audit entries persist permanently even if underlying records change, with `BIGINT UNSIGNED` primary keys and indexes on `created_at`, `actor_id`, and `action`.

8. **Exact Pickup Location Integrity & Open-Redirect Prevention**:
   - `bookings` stores nullable `pickup_lat`, `pickup_lng`, `pickup_maps_url`, and `pickup_address` so legacy bookings remain valid while new bookings enforce either valid coordinates (`CHECK` `-90..90` / `-180..180`) or an `https://` Google Maps URL (`maps.app.goo.gl`, `google.com/maps`, `maps.google.com`, `goo.gl/maps`).

---

## 3. UI/UX Design & Workflows

1. **Consistent Visual System**:
   - **Color Palette**: Pine Green (`#0F3D2E`), Deep Forest (`#0B2E25`), Warm Cream (`#FAF6EE`), Sand Border (`#E5DFD1`), and Coral Accent (`#FF6B4A`).
   - **Typography**: `Sora` headings with clean tabular numbers (`tabular-nums`) for prices, dates, seats, and counts.
   - **Responsive Layout**: Built with Tailwind CSS (`assets/css/app.css`) for desktop and mobile viewports.

2. **Role-Based Navigation & Guardrails**:
   - **Passenger**: Browse rides (`find-rides.php`), inspect trip/driver/vehicle details (`ride-details.php`), request seats (`book-ride.php`), manage bookings, confirm completion, and rate drivers (`my-bookings.php`). If an active booking already exists, `ride-details.php` clearly informs the passenger and links to `my-bookings.php`.
   - **Driver**: Publish rides (`offer-ride.php`) with a searchable Indian vehicle catalog (`includes/vehicle_catalog.php`), manage active/completed/cancelled trips (`my-rides.php`), accept/reject requests (`ride-requests.php`), and review daily income/logs (`driver-logs.php`). If an active ride is already published, `offer-ride.php` displays an **Active Ride Limit** card with a direct link to `my-rides.php`.
   - **Admin**: Platform overview (`admin/index.php`), user management & live suspension (`admin/users.php`), ride/booking oversight (`admin/rides.php`, `admin/bookings.php`), audit logs (`admin/logs.php`), and support inbox (`admin/messages.php`).

3. **Trust, Safety & Direct Coordination**:
   - **Gender Preference & Vehicle Badges**: Clear visual badges on `find-rides.php` and `ride-details.php` (`Female passengers only`, `Two-wheeler` / `Three-wheeler` / `Four-wheeler`, `URGENT`).
   - **Driver & Passenger Contact & Pickup Privacy**:
     - Passengers see the **driver's name** on `find-rides.php`, `ride-details.php`, and `my-bookings.php`, plus driver phone/email once booked (`pending`, `confirmed`, `completed`).
     - Passengers share their exact pickup location on `book-ride.php` via browser GPS (`navigator.geolocation.getCurrentPosition`) with a `"View on Maps"` preview or by pasting a Google Maps link, and can update it on `my-bookings.php` before departure.
     - Drivers see the **passenger's name and phone number** on `ride-requests.php`, `driver-logs.php`, and `ride-details.php` (including on **cancelled trips**, via the **Passenger Details** card). Exact pickup coordinates/links stay hidden on `pending` requests and public pages, and unlock a **"Navigate to Pickup"** button (`https://www.google.com/maps/dir/?api=1&destination=<lat>,<lng>&travelmode=driving`) only to the ride's driver after acceptance.
   - **Live Session Security**: CSRF tokens on all POST forms (`includes/csrf.php`), prepared PDO statements throughout, XSS escaping via `e()`, and immediate session invalidation if an admin suspends a user.

---

## 4. Reporting & Analytics

1. **Driver Trip & Pickup Logs (`driver-logs.php`)**:
   - **Filters**: Filter by **Specific Day** (`day`), **Today** quick-filter button, **Departure From / To** date range, and **Status** (`All`, `Confirmed`, `Completed`, `Cancelled`), with pagination.
   - **Daily Summary Cards**:
     - **Total Income**: Sum of `total_price` for `confirmed` and `completed` bookings (excludes `cancelled` so cancelled trips never inflate earnings).
     - **Total Rides**: Count of distinct active/completed rides for the selected day/range (plus total active passenger bookings).
     - **Cancelled**: Count of cancelled bookings for the selected day/range.
   - **Per-Row Details**: Booking ID, passenger name & phone, route (`origin -> destination`), departure time, seats, fare, booking status, passenger completion confirmation status, and passenger star rating/review.

2. **Admin Audit Logs & Exports (`admin/logs.php`)**:
   - **Multi-Criteria Filtering**: Filter `activity_logs` by date range, actor role, and action type.
   - **Excel / CSV Export (`?export=csv`)**: Streams UTF-8 CSV (`rideshare-logs-YYYYMMDD.csv`) with headers `ID, Date & Time, Actor, Role, Action, Entity Type, Entity ID, Description`.
   - **Print-Ready PDF View (`?export=pdf`)**: Renders a clean `@media print` report table that opens the browser's Print / Save as PDF dialog.

3. **Admin Dashboard KPIs (`admin/index.php`)**:
   - Displays live aggregate counts for total users (drivers & passengers), total/published rides, total/confirmed bookings, and unread contact messages alongside recent activity feeds.

---

## 5. Quick Invigilator / Viva Q&A

- **Q: How do you prevent two passengers from booking the last seat at the same time?**  
  **A:** Both `book-ride.php` and `ride-requests.php` use InnoDB transactions with `SELECT ... FOR UPDATE` on the `rides` row, locking the row until the seat check and `available_seats` deduction commit.
- **Q: Why does `bookings` store `price_per_seat_snapshot` instead of just reading `rides.price_per_seat`?**  
  **A:** Storing a price snapshot preserves the exact fare agreed at booking time so future edits or reporting queries remain historically accurate.
- **Q: How is cancelled-trip income handled in Driver Reports?**  
  **A:** `driver-logs.php` uses `SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN b.total_price ELSE 0 END)`, so cancelled bookings are tracked in the **Cancelled** card and table without inflating **Total Income**.
- **Q: How do you enforce 1 active ride per driver and 1 active booking per passenger?**  
  **A:** `offer-ride.php` and `book-ride.php` lock the user row (`FOR UPDATE`) inside a transaction and verify no other `published` ride (for drivers) or `pending`/`confirmed` booking on a `published` ride (for passengers) exists before inserting.
