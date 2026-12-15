# Online Car Pooling System --- Agent Context and Build Rules

> **Purpose:** This file is the source of truth for AI coding assistants
> (including Antigravity) working on this project. Read it before
> creating or changing files. Follow it to reduce invented features,
> inconsistent code, and broken integrations.

## 1. Project identity

-   **Project name:** Online Car Pooling System
-   **Goal:** A web application where passengers can search for rides
    and request seats, drivers can publish rides and manage requests,
    and an administrator can manage users and platform activity.
-   **Required stack:**
    -   Frontend: HTML, Tailwind CSS, vanilla JavaScript
    -   Backend: PHP
    -   Database: MySQL (SQL)
    -   Local development: PHP-compatible local server and MySQL, for
        example XAMPP
-   **Do not silently replace** PHP with Node.js, Python, Java, Laravel,
    React, Vue, or another framework.
-   Use vanilla JavaScript unless the project owner explicitly approves
    a library.
-   Use MySQL-compatible SQL. Do not assume PostgreSQL-specific syntax.
-   This is a web application, not a native mobile application.

## 2. Source-of-truth and anti-hallucination rules

1.  **Inspect before editing.** First inspect the existing repository,
    folder structure, current files, database schema, and working
    routes. Do not assume the project is empty.
2.  **Preserve working code.** Do not overwrite or redesign existing
    files wholesale if a smaller, targeted change will solve the task.
3.  **Do not invent project facts.** Never claim that a page, table,
    function, API, environment variable, package, or feature exists
    until it has been found in the repository or explicitly approved by
    the owner.
4.  **Verify names.** Before using a PHP include, URL, SQL table/column,
    function, or asset, search for its actual name and confirm its path
    and spelling.
5.  **No fake completion.** Do not say a feature works merely because
    code was written. Run available checks and report what was actually
    tested and what remains untested.
6.  **No silent scope expansion.** Do not add payments, Google Maps,
    OTP, email delivery, live GPS, real-time chat, social login,
    ratings, or third-party APIs unless explicitly requested and
    configured.
7.  **No fabricated credentials or API keys.** Never insert real-looking
    secrets. Use configuration placeholders and explain what the owner
    must supply.
8.  **If a requirement is ambiguous,** inspect the repository first. If
    the ambiguity affects architecture, data integrity, security, cost,
    or user-visible behavior, ask the owner instead of guessing. For
    minor choices, choose the simplest solution and document the
    assumption.
9.  **Keep documentation honest.** Clearly distinguish implemented
    features, planned features, placeholders, and untested behavior.
10. **After each meaningful change,** summarize files changed, explain
    how to run/test the change, and list any known limitation.

## 3. User roles and permissions

### Guest

-   View the public home page.
-   Open registration and login pages.
-   Search results may be public only if that behavior is deliberately
    implemented; booking always requires authentication.

### Passenger

-   Search published rides using origin, destination, and travel date.
-   View ride and driver details.
-   Request one or more available seats.
-   View and cancel their own eligible bookings.
-   Edit their own profile.
-   Contact a driver only if messaging is implemented.

### Driver

-   Create and manage their own ride listings.
-   View requests for rides they own.
-   Accept or reject requests for their rides.
-   View passenger and booking details needed to coordinate the ride.
-   Drivers must not edit or manage rides owned by another driver.

### Administrator

-   Access a protected admin area.
-   View and manage users, rides, and bookings.
-   Admin-only actions must be authorized on the server, not merely
    hidden in the interface.

**Role handling:** Use the roles `passenger`, `driver`, and `admin`
consistently if the existing database does not already define another
compatible convention. Do not allow users to grant themselves the
`admin` role through public registration or profile editing.

## 4. Planned pages

Treat this list as the intended scope, not proof that files already
exist. Inspect the repository before creating files. Keep navigation and
links consistent with the actual filenames.

### Public pages

1.  `index.php` --- home page, project introduction, ride search form.
2.  `register.php` --- account registration and role selection for
    passenger/driver.
3.  `login.php` --- login form.
4.  Optional later: `about.php`, `contact.php`, `forgot-password.php`.

### Passenger and driver pages

5.  `dashboard.php` --- role-aware dashboard and useful shortcuts.
6.  `find-rides.php` --- search and filter published rides.
7.  `ride-details.php` --- details for one ride, identified by a
    validated ride ID.
8.  `book-ride.php` --- request seats on a ride.
9.  `my-bookings.php` --- the logged-in passenger's bookings and
    statuses.
10. `profile.php` --- view/update the logged-in user's own profile.
11. `offer-ride.php` --- create a ride listing for an authenticated
    driver.
12. `my-rides.php` --- rides owned by the logged-in driver.
13. `ride-requests.php` --- requests for rides owned by the logged-in
    driver.
14. `messages.php` --- optional messaging page; do not present it as
    functional until messaging is implemented.

### Admin pages

15. `admin/index.php` --- admin dashboard.
16. Optional separate pages for users, rides, and bookings if needed for
    a usable admin interface.

If the current repository uses different filenames or folders, prefer
its existing consistent structure and update this document only after
confirming the new convention.

## 5. Main user flows

### Registration and login

-   Validate required fields on the server, even if JavaScript
    validation also exists.
-   Hash passwords using PHP `password_hash()`.
-   Verify passwords using `password_verify()`.
-   Regenerate the session ID after successful login.
-   Store only necessary identity/role data in the session; never store
    a plaintext password.
-   Prevent duplicate accounts using a unique database constraint on
    normalized email.
-   Logout must end the session safely.

### Search rides

-   Search by origin, destination, and date.
-   Use parameterized SQL queries.
-   Do not show cancelled or unpublished rides as available.
-   Do not return rides whose departure time has already passed when the
    search date is today.
-   Do not claim that two locations are geographically close unless
    actual route/distance functionality exists.

### Offer a ride

-   The authenticated driver enters origin, destination, departure
    date/time, available seats, price per seat, and optional vehicle
    details.
-   Validate that the date/time is in the future, seats are positive,
    and price is non-negative.
-   Store the ride as published/active only after server-side
    validation.
-   A driver can update or cancel only their own ride, subject to
    booking-related rules.

### Request/book seats

-   A booking request must reference a real ride and an authenticated
    passenger.
-   Validate that requested seats are a positive integer and do not
    exceed available seats.
-   Calculate totals on the server; never trust a total sent by the
    browser.
-   Prevent overbooking under concurrent requests. Use a transaction and
    appropriate row locking or an equivalent safe atomic approach.
-   Do not reduce available seats twice. Define one consistent policy
    for when seats are reserved (for example, on acceptance) and apply
    it everywhere.
-   Use explicit booking states such as `pending`, `confirmed`,
    `rejected`, `cancelled`, and `completed`, with valid transitions.
-   A passenger can view/cancel only their own booking. A driver can
    process only requests for rides they own.
-   Cancellation must follow the same seat-count policy and must not
    restore seats twice.

### Admin

-   Check the admin role on every admin endpoint and action.
-   Do not rely on hiding an admin link as security.
-   Record and validate any status changes server-side.

## 6. Suggested database model

This is a **starting design only**. Before writing SQL, inspect existing
database files and tables. Reuse compatible existing schema instead of
creating conflicting duplicates. If no schema exists, propose and
implement a coherent schema based on the entities below.

### `users`

-   `id` --- primary key
-   `name`
-   `email` --- unique; normalize consistently
-   `phone` --- optional unless the UI requires it
-   `password_hash`
-   `role` --- `passenger`, `driver`, or `admin`
-   `created_at`

### `vehicles` (optional if vehicle details are required)

-   `id` --- primary key
-   `driver_id` --- foreign key to `users.id`
-   `make_model`
-   `registration_number` --- unique if collected
-   `color` --- optional
-   `seat_capacity`
-   `created_at`

### `rides`

-   `id` --- primary key
-   `driver_id` --- foreign key to `users.id`
-   `vehicle_id` --- nullable foreign key if vehicles are separate
-   `origin`
-   `destination`
-   `departure_at`
-   `available_seats` --- current remaining seats, with a consistent
    reservation policy
-   `total_seats` --- optional original capacity if useful
-   `price_per_seat`
-   `status` --- for example `published`, `cancelled`, `completed`
-   `created_at`

### `bookings`

-   `id` --- primary key
-   `ride_id` --- foreign key to `rides.id`
-   `passenger_id` --- foreign key to `users.id`
-   `seats_requested`
-   `price_per_seat_snapshot` --- optional, to preserve the agreed price
    at request time
-   `total_price`
-   `status` --- `pending`, `confirmed`, `rejected`, `cancelled`,
    `completed`
-   `created_at`
-   Apply the appropriate uniqueness rule only if it matches the chosen
    booking policy; do not prevent legitimate separate bookings
    accidentally.

### `messages` (optional feature)

-   `id` --- primary key
-   `booking_id` or another clearly defined conversation reference
-   `sender_id` --- foreign key to `users.id`
-   `message_body`
-   `created_at`
-   Add this table only when messaging is in scope.

### Database requirements

-   Use InnoDB and foreign keys where appropriate.
-   Use `utf8mb4`.
-   Use prepared statements with PDO or MySQLi; choose one approach and
    use it consistently throughout the project.
-   Use database constraints for uniqueness and referential integrity.
-   Add indexes for frequently searched fields such as ride origin,
    destination, departure time, status, and relevant foreign keys when
    appropriate.
-   Keep database connection settings outside publicly accessible source
    files where practical. Never commit production credentials.
-   Provide a SQL schema/import file if requested and ensure it matches
    the code exactly.

## 7. Security requirements (mandatory)

-   Use prepared statements for all user-influenced SQL values. Never
    concatenate raw input into SQL.
-   Escape user-provided text when rendering HTML, normally with
    `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')`.
-   Validate and normalize inputs on the server.
-   Use `password_hash()` and `password_verify()` for passwords.
-   Protect state-changing forms/actions with CSRF tokens.
-   Check authentication and resource ownership on every protected
    endpoint.
-   Check roles server-side for driver/admin operations.
-   Do not trust IDs, roles, prices, seat counts, totals, or booking
    statuses received from the browser.
-   Use POST for state-changing operations; do not cancel/delete/update
    records through GET links.
-   Validate uploaded files if profile photo uploads are implemented. Do
    not allow arbitrary executable uploads.
-   Show user-friendly errors without exposing SQL, stack traces,
    credentials, or filesystem paths.
-   Do not hardcode secrets in JavaScript or commit them to source
    control.
-   Use session cookie protections appropriate to the local/production
    environment.
-   Never store card details or claim to support online payment unless a
    real payment provider has been deliberately integrated.

## 8. UI and frontend rules

-   Use semantic HTML and accessible labels for form fields.
-   Use Tailwind CSS for styling and responsive layouts.
-   Before adding Tailwind, inspect how it is currently configured. If
    there is no build setup, ask/choose and document one approach rather
    than mixing incompatible methods.
-   Do not assume a CDN is suitable for production. A CDN can be used
    for a simple prototype only when its limitations are documented.
-   Keep a consistent visual language: clean white/light backgrounds,
    blue primary actions, readable contrast, consistent spacing,
    responsive cards and forms.
-   Include loading, empty, validation-error, success, and failure
    states where relevant.
-   Forms must submit to real PHP endpoints and show server responses.
    Do not leave important buttons as decorative placeholders.
-   Use JavaScript for convenience, not as a replacement for server
    validation.
-   Avoid adding fake map pins, fake live tracking, fake reviews, fake
    revenue, or fake user counts as if they were real data.
-   If sample/demo data is used, label it clearly as demo data.

## 9. File and code organization

-   Use reusable includes such as `includes/db.php`,
    `includes/header.php`, `includes/footer.php`, and
    `includes/auth.php` if they fit the existing project.
-   Avoid duplicating database connection logic in every page.
-   Keep authentication/authorization logic reusable but verify
    permissions in every protected request.
-   Use clear, consistent naming for files, tables, columns, and PHP
    variables.
-   Do not create a file merely because it appears in this plan; create
    it only when implementing the agreed feature.
-   Do not add Composer packages or other dependencies without checking
    whether Composer is installed and explaining why the package is
    needed.
-   Keep secrets/configuration out of version control. Provide a safe
    example configuration file if useful.

## 10. Definition of done for every feature

Before declaring a feature complete:

1.  Confirm the page and its includes exist at the expected paths.
2.  Confirm SQL table/column names match the actual schema.
3.  Confirm links/forms point to real routes and use the correct HTTP
    method.
4.  Test unauthenticated access to protected pages.
5.  Test role and ownership restrictions.
6.  Test valid input, invalid input, missing input, and database errors.
7.  For bookings, test insufficient seats and repeated/concurrent
    requests where feasible.
8.  Check responsive layout and form labels.
9.  Run PHP syntax checks if PHP is available; inspect browser/server
    errors if a local server is available.
10. State which checks were run. Do not claim tests passed if they were
    not run.

## 11. Working protocol for the AI assistant

For each task:

**Step A --- Inspect** - List relevant files and read their contents. -
Inspect the database schema or SQL import file. - Identify the current
conventions and any existing implementation.

**Step B --- Plan** - State the smallest set of files that need
changes. - Identify any schema change, security concern, or
assumption. - Ask before making a breaking architectural choice.

**Step C --- Implement** - Make focused edits. - Reuse existing code and
naming. - Keep all stack choices within PHP, HTML, Tailwind CSS, vanilla
JavaScript, and MySQL unless approved otherwise.

**Step D --- Verify** - Run available syntax checks/tests. - Review SQL
names, links, sessions, authorization, and edge cases. - Never fabricate
test results.

**Step E --- Report** - Summarize changes. - Give exact run/test
instructions. - List remaining work and limitations.

## 12. Current implementation status

-   Repository inspected: **Confirmed & Analyzed** (PHP, MySQL, Tailwind CSS, vanilla JS)
-   Database schema inspected: **Confirmed & Verified** (Tables `users`, `vehicles`, `rides`, `bookings`, `contact_messages` in MySQL `Carpooling` database)
-   Authentication tested: **Confirmed & Verified** (`register.php`, `login.php`, `logout.php`, CSRF tokens, `password_hash/verify`, timing-safe checks, duplicate email constraints)
-   Public & Dashboard UI tested: **Confirmed & Verified** (`index.php`, `about.php`, `contact.php`, `dashboard.php` with role-aware metrics)
-   Ride listings & search tested: **Confirmed & Verified** (`find-rides.php`, `offer-ride.php`, `my-rides.php`, `ride-details.php`)
-   Booking flow & concurrency tested: **Confirmed & Verified** (`book-ride.php`, `my-bookings.php`, `ride-requests.php`, `SELECT ... FOR UPDATE` row-locking, atomic seat reservation and restoration)
-   Profile & Admin permissions tested: **Confirmed & Verified** (`profile.php`, `admin/index.php`, `admin/users.php`, `admin/rides.php`, `admin/bookings.php`, 403 Forbidden enforcement on non-admin roles)


## 13. First task for the agent

When starting in the project repository:

1.  Read this file fully.
2.  Inspect the existing repository without changing files.
3.  Report the detected stack, current folder structure, existing pages,
    database schema files, and missing pieces.
4.  Identify conflicts between the repository and this document.
5.  Propose a short implementation plan.
6.  Do not generate the entire project in one unverified step. Build and
    verify one feature at a time.
