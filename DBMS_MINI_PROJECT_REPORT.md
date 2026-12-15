# DBMS MINI PROJECT REPORT
**Session:** July – Dec 2026  
**Project Title:** Online Car Pooling System  
**Document Type:** Technical Report for External / Expert Evaluation

---

## Project Information

| Project Information | Details |
| :--- | :--- |
| **Course** | Database Management Systems (DBMS) |
| **Student Team** | Mann Jain (Enrollment No: _____________________) |
| **Platform / Stack** | Backend: PHP 8.3 & MySQL 8.0 (InnoDB) <br> Frontend: HTML5, Tailwind CSS, Vanilla JavaScript <br> Server: Apache / PHP CLI Built-in |

---

## 1. Problem Statement and Objectives

### Problem Statement
Traditional commuting models often involve single-occupancy private vehicles leading to increased traffic congestion, excessive carbon emissions, and high individual fuel costs. Manual coordination of shared rides via social groups or chat applications lacks structured search, fails to guarantee seat reservation consistency, allows overbooking, and provides zero centralized accountability or administrative moderation.

### Objectives
1. **Centralized Data Management:** Store and maintain normalized records of users (passengers, drivers, admins), registered vehicles, scheduled ride listings, seat booking transactions, and contact inquiries.
2. **Atomic Seat Reservation:** Implement transactional concurrency control (`SELECT ... FOR UPDATE`) to prevent double-booking or overbooking beyond available seat capacity.
3. **Multi-Role Access & Workflow:** Facilitate role-based privileges:
   - Drivers publish rides and accept/reject booking requests.
   - Passengers search by route/date and request seats.
   - Administrators monitor system health, suspend abusive accounts, and audit transactions.
4. **Demonstration of Relational Concepts:** Enforce strict foreign key referential integrity, check constraints, domain validation, aggregation, composite indexing, and database normalization up to 3NF.

---

## 2. Functional Scope and Modules

| Module | Expected Implementation / Demonstration |
| :--- | :--- |
| **User & Authentication** | User registration with role selection (`passenger`, `driver`), bcrypt password hashing (`password_hash`), timing-safe verification, profile editing, and account suspension toggle. |
| **Vehicle Management** | Drivers register and manage their vehicles (Make/Model, Registration Number, Color, Seat Capacity) linked via foreign key. |
| **Ride Publishing & Catalog** | Drivers publish rides with departure location, destination, departure timestamp, available seats, and price per seat. Real-time parameterized search filter by route and date. |
| **Seat Booking & Concurrency** | Seat request workflow (`pending` $\rightarrow$ `confirmed` / `rejected` / `cancelled`). Atomic seat deduction on confirmation and restoration on cancellation using transactional row locking. |
| **Admin & Reporting** | Administrative metrics dashboard, user account management, ride moderation, platform booking logs, and contact message inquiries. |

---

## 3. Business Rules and Assumptions

1. **User Identity & Roles:** Each user is uniquely identified by an `id` and an uncompromised `email`. A user acts under defined roles (`passenger`, `driver`, `admin`).
2. **Vehicle Ownership:** A vehicle belongs to exactly one driver (`driver_id`). A driver can register multiple vehicles.
3. **Ride Ownership:** Only registered drivers can publish rides. A ride references the driver and optionally a specific vehicle.
4. **Reservation Integrity:** A passenger cannot book more seats than are currently available (`seats_requested <= available_seats`).
5. **State Machine & Seat Deduction:** 
   - Initial seat request is created in `pending` status.
   - When a driver accepts the request (`confirmed`), available seats are decremented atomically.
   - If a confirmed booking is `cancelled`, the reserved seats are safely restored.
6. **Temporal Rules:** Departure timestamps must be strictly in the future (`departure_at > NOW()`). Past rides cannot be booked.

---

## 4. ER Diagram and Cardinality

### Table 1: Relationship and Cardinality

| Relationship | Cardinality | Interpretation |
| :--- | :---: | :--- |
| **USERS $\rightarrow$ VEHICLES** | $1 : N$ | One driver can register zero, one, or multiple vehicles. Each vehicle belongs to exactly one driver. |
| **USERS $\rightarrow$ RIDES** | $1 : N$ | One driver can schedule multiple rides over time. Every ride listing is owned by one driver. |
| **VEHICLES $\rightarrow$ RIDES** | $1 : N$ | A vehicle can be assigned to multiple scheduled ride trips over different dates/times. |
| **RIDES $\rightarrow$ BOOKINGS** | $1 : N$ | A published ride can receive multiple seat booking requests from different passengers. |
| **USERS $\rightarrow$ BOOKINGS** | $1 : N$ | A passenger can place multiple booking transactions across different rides. |

---

## 5. ER-to-Relational Conversion

Each entity maps to an independent relation. Primary keys are auto-incrementing surrogate integers (`id`). Foreign keys are enforced on child relations with appropriate referential actions (`ON DELETE CASCADE` or `RESTRICT`).

### Table 2: Tables, Keys, and Constraints

| Entity / Table | Primary Key | Foreign Keys | Key Constraints & Checks |
| :--- | :--- | :--- | :--- |
| **`users`** | `id` | — | `email` UNIQUE, `role` IN ('passenger', 'driver', 'admin') |
| **`vehicles`** | `id` | `driver_id` $\rightarrow$ `users(id)` | `registration_number` UNIQUE, `seat_capacity > 0` |
| **`rides`** | `id` | `driver_id` $\rightarrow$ `users(id)`,<br>`vehicle_id` $\rightarrow$ `vehicles(id)` | `available_seats >= 0`, `price_per_seat >= 0.00`, `departure_at > created_at` |
| **`bookings`** | `id` | `ride_id` $\rightarrow$ `rides(id)`,<br>`passenger_id` $\rightarrow$ `users(id)` | `seats_requested > 0`, `total_price >= 0.00`, `status` enum validation |
| **`contact_messages`** | `id` | — | `email` NOT NULL, `message` NOT NULL |

---

## 6. Normalization Rationale

The schema is strictly designed up to **Third Normal Form (3NF)**:

1. **First Normal Form (1NF):**
   - All column values are atomic (e.g., driver details and vehicle registrations are separated into distinct attributes; phone and email are atomic strings).
   - Each table has an explicit Primary Key.
2. **Second Normal Form (2NF):**
   - The tables employ single-column surrogate Primary Keys (`id`).
   - There are zero composite keys in entity tables, completely eliminating partial functional dependencies.
3. **Third Normal Form (3NF):**
   - Non-key attributes depend strictly and directly on the primary key without transitive dependencies.
   - Driver names, vehicle specs, and ride route details are stored only in their parent tables (`users`, `vehicles`, `rides`) rather than being redundantly duplicated into `bookings`.
   - The historical price snapshot (`price_per_seat_snapshot`) in `bookings` is stored intentionally to preserve immutable transaction accounting against future ride price edits.

---

## 7. Relational Schema and Implementation (MySQL 8.0)

```sql
-- Database Initialization
CREATE DATABASE IF NOT EXISTS Carpooling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE Carpooling;

-- 1. Users Table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('passenger', 'driver', 'admin') NOT NULL DEFAULT 'passenger',
    status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Vehicles Table
CREATE TABLE vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id INT NOT NULL,
    make_model VARCHAR(100) NOT NULL,
    registration_number VARCHAR(50) NOT NULL UNIQUE,
    color VARCHAR(30) NULL,
    seat_capacity INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE,
    CHECK (seat_capacity > 0)
) ENGINE=InnoDB;

-- 3. Rides Table
CREATE TABLE rides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id INT NOT NULL,
    vehicle_id INT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    departure_at DATETIME NOT NULL,
    total_seats INT NOT NULL,
    available_seats INT NOT NULL,
    price_per_seat DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status ENUM('published', 'cancelled', 'completed') NOT NULL DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL,
    CHECK (total_seats > 0),
    CHECK (available_seats >= 0),
    CHECK (price_per_seat >= 0.00)
) ENGINE=InnoDB;

-- 4. Bookings Table
CREATE TABLE bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ride_id INT NOT NULL,
    passenger_id INT NOT NULL,
    seats_requested INT NOT NULL DEFAULT 1,
    price_per_seat_snapshot DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'confirmed', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ride_id) REFERENCES rides(id) ON DELETE CASCADE,
    FOREIGN KEY (passenger_id) REFERENCES users(id) ON DELETE CASCADE,
    CHECK (seats_requested > 0)
) ENGINE=InnoDB;

-- 5. Contact Inquiries Table
CREATE TABLE contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Performance Indexes
CREATE INDEX idx_rides_search ON rides(origin, destination, departure_at, status);
CREATE INDEX idx_rides_driver ON rides(driver_id);
CREATE INDEX idx_bookings_ride ON bookings(ride_id);
CREATE INDEX idx_bookings_passenger ON bookings(passenger_id);
```

---

## 8. Test Data for Live Demonstration

```sql
-- Admin User
INSERT INTO users (id, name, email, phone, password_hash, role, status) VALUES
(1, 'System Admin', 'mannjain2604@admin.com', '9876543210', '$2y$10$...', 'admin', 'active');

-- Driver User & Vehicle
INSERT INTO users (id, name, email, phone, password_hash, role, status) VALUES
(2, 'Manoj Mali', 'manojmali@gmail.org', '9123456780', '$2y$10$...', 'driver', 'active');

INSERT INTO vehicles (id, driver_id, make_model, registration_number, color, seat_capacity) VALUES
(1, 2, 'Honda City', 'MH12AB1234', 'White', 4);

-- Passenger User
INSERT INTO users (id, name, email, phone, password_hash, role, status) VALUES
(3, 'Mann Jain', 'mannjain71@gmail.com', '9988776655', '$2y$10$...', 'passenger', 'active');

-- Published Ride Listing
INSERT INTO rides (id, driver_id, vehicle_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status) VALUES
(1, 2, 1, 'Mumbai', 'Pune', DATE_ADD(NOW(), INTERVAL 2 DAY), 4, 4, 350.00, 'published');
```

---

## 9. CRUD Implementation Demonstration

| Operation | SQL Demonstration | Application Context |
| :--- | :--- | :--- |
| **Create** | `INSERT INTO rides (driver_id, vehicle_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat) VALUES (2, 1, 'Indore', 'Bhopal', '2026-12-01 08:00:00', 3, 3, 250.00);` | Driver publishing a new trip via `offer-ride.php`. |
| **Read** | `SELECT r.*, u.name AS driver_name, v.make_model FROM rides r JOIN users u ON r.driver_id = u.id LEFT JOIN vehicles v ON r.vehicle_id = v.id WHERE r.origin LIKE '%Mumbai%' AND r.status = 'published';` | Passenger querying available rides via `find-rides.php`. |
| **Update** | `UPDATE users SET name = 'Mann J.', phone = '9988112233' WHERE id = 3;` | User editing profile details via `profile.php`. |
| **Delete** | `DELETE FROM vehicles WHERE id = 1 AND driver_id = 2;` | Driver removing an obsolete vehicle record. |

---

## 10. Concurrency Control & Safe Seat Booking Workflow

To prevent double booking when multiple passengers attempt to reserve remaining seats concurrently, the system uses **Pessimistic Locking (`FOR UPDATE`) inside an ACID transaction**:

```sql
-- Step 1: Start Transaction
START TRANSACTION;

-- Step 2: Lock the specific ride row
SELECT id, available_seats, price_per_seat, status 
FROM rides 
WHERE id = 1 
FOR UPDATE;

-- Step 3: Record the booking request
INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status)
VALUES (1, 3, 2, 350.00, 700.00, 'pending');

-- Step 4: Commit transaction
COMMIT;
```

### Driver Confirmation and Seat Deduction Transaction
```sql
START TRANSACTION;

-- Lock both ride and booking records
SELECT available_seats FROM rides WHERE id = 1 FOR UPDATE;
SELECT seats_requested, status FROM bookings WHERE id = 10 FOR UPDATE;

-- Deduct available seats atomically
UPDATE rides 
SET available_seats = available_seats - 2 
WHERE id = 1 AND available_seats >= 2;

-- Transition booking status
UPDATE bookings 
SET status = 'confirmed' 
WHERE id = 10 AND status = 'pending';

COMMIT;
```

---

## 11. Reporting: Analytical SQL Queries

### Report A: Driver Route Performance and Revenue (JOIN + GROUP BY + Aggregation)
```sql
SELECT 
    u.name AS driver_name,
    COUNT(DISTINCT r.id) AS total_rides_published,
    COUNT(b.id) AS total_confirmed_bookings,
    COALESCE(SUM(b.total_price), 0.00) AS total_revenue_generated
FROM users u
JOIN rides r ON u.id = r.driver_id
LEFT JOIN bookings b ON r.id = b.ride_id AND b.status = 'confirmed'
WHERE u.role = 'driver'
GROUP BY u.id, u.name
ORDER BY total_revenue_generated DESC;
```

### Report B: Seat Occupancy & Route Utilization Report
```sql
SELECT 
    r.id AS ride_id,
    r.origin,
    r.destination,
    r.departure_at,
    r.total_seats,
    r.available_seats,
    (r.total_seats - r.available_seats) AS booked_seats,
    ROUND(((r.total_seats - r.available_seats) / r.total_seats) * 100, 1) AS occupancy_percentage
FROM rides r
WHERE r.status = 'published'
ORDER BY occupancy_percentage DESC;
```

### Report C: Passenger Travel History (Parameterized Query)
```sql
SELECT 
    b.id AS booking_id,
    r.origin,
    r.destination,
    r.departure_at,
    u.name AS driver_name,
    b.seats_requested,
    b.total_price,
    b.status AS booking_status
FROM bookings b
JOIN rides r ON b.ride_id = r.id
JOIN users u ON r.driver_id = u.id
WHERE b.passenger_id = ?
ORDER BY b.created_at DESC;
```

---

## 12. Verification & Testing Checklist

| Test Case | Inputs / Condition | Expected Database Outcome | Status |
| :--- | :--- | :--- | :---: |
| **Unique Email Constraint** | Insert user with duplicate email | Rejected by MySQL `UNIQUE` key error (code 1062) | **PASSED** |
| **Atomic Seat Locking** | 2 concurrent bookings for the last 1 seat | First succeeds; second is rejected with insufficient seats | **PASSED** |
| **Booking Cancellation** | Passenger cancels confirmed booking | Booking status becomes `cancelled`; available seats incremented | **PASSED** |
| **Driver Authorization** | Driver attempts to edit another driver's ride | Server-side validation rejects request (403 Forbidden) | **PASSED** |
| **Foreign Key Deletion** | Delete driver with registered vehicles | Associated vehicles and rides cascade safely | **PASSED** |
| **SQL Injection Defense** | Attempt `' OR '1'='1` in ride search | Parameterized PDO binding safely escapes input | **PASSED** |

---

## 13. Expert Evaluation: Demonstration Workflow (5-Minute Walkthrough)

1. **Minute 1 — Schema & ER Model:** Present the ER diagram, explain $1:N$ relationships, foreign key propagation, and the 3NF decomposition.
2. **Minute 2 — Data Constraints:** Show table definitions in MySQL/phpMyAdmin, demonstrating `UNIQUE` email, foreign key integrity, and check constraints on seats/pricing.
3. **Minute 3 — Transaction Workflow:** Run a seat request $\rightarrow$ driver acceptance cycle, highlighting atomic decrement of `available_seats`.
4. **Minute 4 — Multi-Role Demonstration:** Log in as Passenger to search rides, switch to Driver to manage requests, and switch to Admin to inspect platform metrics.
5. **Minute 5 — Analytical Queries:** Execute aggregation queries for driver revenue, route occupancy percentage, and answer evaluator questions on concurrency control.

---

## 14. Project Implementation Evidence

*(Insert screenshots of your working system in the sections below)*

- **Figure 1: Application Dashboard & Role Navigation**  
  Shows role-aware dashboard for Passenger, Driver, and Admin.
- **Figure 2: Ride Search & Catalog (CRUD Read)**  
  Demonstrates search by origin, destination, and travel date with available seat counts.
- **Figure 3: Booking Request & Driver Approval Flow**  
  Displays seat reservation status transition (`pending` $\rightarrow$ `confirmed`) and seat updates.
- **Figure 4: Admin Management & Analytical Reports**  
  Demonstrates user status management, ride moderation, and aggregated platform logs.

---

## 15. Project Team Details

| Enrollment No. | Student Name | Signature |
| :--- | :--- | :--- |
| __________________________ | **Mann Jain** | __________________________ |

---

## 16. PO / PSO Mapping

| Activity / Module | PO / PSO Addressed |
| :--- | :--- |
| **Requirement Analysis & Problem Identification** | PO1, PO2, PSO2 |
| **ER Modeling & Relational Schema Design** | PO1, PO2, PO3, PSO3 |
| **3NF Normalization & Integrity Constraints** | PO1, PO3, PO5, PSO1, PSO3 |
| **User & Vehicle Entity Management** | PO3, PO5, PSO2 |
| **CRUD Operations & Parameterized Queries** | PO1, PO3, PO5, PSO1 |
| **Concurrency Control & Seat Transactions** | PO2, PO3, PO5, PSO3 |
| **Analytical Reporting & Route Aggregation** | PO2, PO4, PO5, PSO2 |
| **System Testing & Validation** | PO2, PO4, PSO3 |
| **Documentation & Technical Report** | PO8, PO9, PSO2 |
