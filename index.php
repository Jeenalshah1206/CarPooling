<?php
/**
 * index.php — Public landing page
 * Shows Pine & Cream hero section, master search widget, key corridors, live stats, benefits.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// ── Live stats from DB ─────────────────────────────────────────
$pdo = db();
$stat_users  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();
$stat_rides  = (int)$pdo->query("SELECT COUNT(*) FROM rides  WHERE status='published'")->fetchColumn();
$stat_trips  = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='completed'")->fetchColumn();

$page_title       = 'RideShare — Share Rides, Save Money Together';
$page_description = 'India’s trusted community carpooling platform. Connect with daily commuters between Indore–Bhopal, Mumbai–Pune, and key regional corridors.';
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<!-- ── Hero Section ─────────────────────────────────────────────── -->
<section class="relative overflow-hidden bg-gradient-to-b from-[#0B2E25] via-[#0F3D2E] to-[#164D3B] text-[#FAF6EE] py-16 lg:py-24">
  <!-- Organic ambient glow rings -->
  <div class="absolute inset-0 pointer-events-none opacity-20">
    <div class="absolute top-0 right-1/4 w-[500px] h-[500px] bg-[#FFC531] rounded-full blur-3xl"></div>
    <div class="absolute -bottom-20 left-10 w-[400px] h-[400px] bg-[#FF6B4A] rounded-full blur-3xl"></div>
  </div>

  <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="grid lg:grid-cols-12 gap-12 items-center">

      <!-- Left Column: Compelling Brand Copy -->
      <div class="lg:col-span-7 space-y-6">
        <div class="inline-flex items-center gap-2.5 bg-[#164D3B] border border-[#0F3D2E] text-[#FFC531] text-xs font-semibold px-4 py-1.5 rounded-full shadow-sm">
          <span class="w-2 h-2 rounded-full bg-[#FF6B4A] animate-ping"></span>
          Daily Commuter & Student Corridors Across India
        </div>
        
        <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-[1.15] font-['Sora'] text-[#FAF6EE]">
          Share rides,<br>
          <span class="text-[#FFC531] relative">
            save money
            <svg class="absolute -bottom-2 left-0 w-full h-3 text-[#FF6B4A]" viewBox="0 0 200 12" fill="none"><path d="M2 9C50 3 150 3 198 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
          </span><br>
          together.
        </h1>

        <p class="text-base sm:text-lg text-[#E5DFD1] max-w-xl leading-relaxed">
          Cut your daily intercity travel costs by splitting fuel with fellow commuters. Registered members, clear pricing, and zero platform commission.
        </p>

        <!-- Quick Corridor Pill Badges -->
        <div class="pt-2">
          <p class="text-xs uppercase tracking-wider text-[#FFC531] font-bold mb-2 font-['Sora']">Popular Daily Routes:</p>
          <div class="flex flex-wrap gap-2">
            <a href="/find-rides.php?origin=Indore&destination=Bhopal" 
               class="inline-flex items-center gap-1.5 bg-[#0B2E25] hover:bg-[#164D3B] border border-[#164D3B] hover:border-[#FFC531] px-3 py-1.5 rounded-lg text-xs font-medium text-[#FAF6EE] transition-all">
              <span>Indore ➔ Bhopal</span>
              <span class="text-[#FFC531] font-bold">₹250</span>
            </a>
            <a href="/find-rides.php?origin=Mumbai&destination=Pune" 
               class="inline-flex items-center gap-1.5 bg-[#0B2E25] hover:bg-[#164D3B] border border-[#164D3B] hover:border-[#FFC531] px-3 py-1.5 rounded-lg text-xs font-medium text-[#FAF6EE] transition-all">
              <span>Mumbai ➔ Pune</span>
              <span class="text-[#FFC531] font-bold">₹350</span>
            </a>
            <a href="/find-rides.php?origin=Ahmedabad&destination=Vadodara" 
               class="inline-flex items-center gap-1.5 bg-[#0B2E25] hover:bg-[#164D3B] border border-[#164D3B] hover:border-[#FFC531] px-3 py-1.5 rounded-lg text-xs font-medium text-[#FAF6EE] transition-all">
              <span>Ahmedabad ➔ Vadodara</span>
              <span class="text-[#FFC531] font-bold">₹200</span>
            </a>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-4 pt-4">
          <a href="/find-rides.php" class="btn-primary py-3 px-6 text-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
            Find a Ride Now
          </a>
          <?php if (!is_logged_in()): ?>
            <a href="/register.php" class="btn-secondary py-3 px-6 text-sm bg-transparent text-[#FAF6EE] border-[#E5DFD1] hover:bg-[#164D3B] hover:text-[#FAF6EE]">
              Join Free Today
            </a>
          <?php elseif (is_driver()): ?>
            <a href="/offer-ride.php" class="btn-secondary py-3 px-6 text-sm bg-[#FFC531] text-[#0B2E25] border-transparent hover:bg-yellow-300 font-bold font-['Sora']">
              + Publish Your Ride
            </a>
          <?php endif; ?>
        </div>
      </div>

      <!-- Right Column: Tactile Search Widget Card -->
      <div class="lg:col-span-5">
        <div class="bg-white rounded-3xl shadow-2xl p-6 sm:p-8 text-[#1A2421] border border-[#E5DFD1] relative">
          <div class="flex items-center justify-between mb-6 pb-4 border-b border-[#E5DFD1]">
            <div class="flex items-center gap-2">
              <div class="p-2 rounded-xl bg-[#FFF6DB] text-[#0F3D2E]">
                <svg class="w-5 h-5 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
                </svg>
              </div>
              <h2 class="text-xl font-bold font-['Sora'] text-[#0B2E25]">Search Shared Rides</h2>
            </div>
            <span class="badge-payment-cash">💵 Direct UPI/Cash</span>
          </div>

          <form method="GET" action="/find-rides.php" id="heroSearchForm" class="space-y-4">
            <!-- Origin -->
            <div>
              <label for="h_origin" class="form-label">Leaving From</label>
              <div class="relative">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-[#7A8D86]">
                  <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </span>
                <input type="text" id="h_origin" name="origin" class="form-input pl-10"
                       placeholder="e.g. Indore, Mumbai, Delhi" maxlength="100">
              </div>
            </div>

            <!-- Destination -->
            <div>
              <label for="h_destination" class="form-label">Heading To</label>
              <div class="relative">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-[#7A8D86]">
                  <svg class="w-4 h-4 text-[#FF6B4A]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"/></svg>
                </span>
                <input type="text" id="h_destination" name="destination" class="form-input pl-10"
                       placeholder="e.g. Bhopal, Pune, Jaipur" maxlength="100">
              </div>
            </div>

            <!-- Travel Date & Seats Needed Split -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label for="h_date" class="form-label">Travel Date</label>
                <input type="date" id="h_date" name="date" class="form-input"
                       min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
              </div>
              <div>
                <label for="h_seats" class="form-label">Seats Needed</label>
                <select id="h_seats" name="seats" class="form-input bg-white">
                  <option value="1">1 Seat</option>
                  <option value="2">2 Seats</option>
                  <option value="3">3 Seats</option>
                  <option value="4">4 Seats</option>
                </select>
              </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn-primary w-full py-3.5 text-base mt-2">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
              </svg>
              Find Matching Rides
            </button>
          </form>
        </div>
      </div>

    </div>
  </div>
</section>

<!-- ── Live Impact Metrics Strip ────────────────────────────────── -->
<section class="bg-white border-b border-[#E5DFD1] py-8">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-8 text-center divide-y sm:divide-y-0 sm:divide-x divide-[#E5DFD1]">
      <div class="pt-4 sm:pt-0">
        <p class="text-3xl lg:text-4xl font-extrabold text-[#0F3D2E] font-['Sora'] tabular-nums"><?= number_format($stat_users ?: 0) ?></p>
        <p class="text-xs uppercase tracking-wider font-semibold text-[#4A5A54] mt-1">Active Registered Commuters</p>
      </div>
      <div class="pt-4 sm:pt-0">
        <p class="text-3xl lg:text-4xl font-extrabold text-[#0F3D2E] font-['Sora'] tabular-nums"><?= number_format($stat_rides ?: 0) ?></p>
        <p class="text-xs uppercase tracking-wider font-semibold text-[#4A5A54] mt-1">Available Scheduled Rides</p>
      </div>
      <div class="pt-4 sm:pt-0">
        <p class="text-3xl lg:text-4xl font-extrabold text-[#0F3D2E] font-['Sora'] tabular-nums"><?= number_format($stat_trips ?: 0) ?></p>
        <p class="text-xs uppercase tracking-wider font-semibold text-[#4A5A54] mt-1">Completed Shared Journeys</p>
      </div>
    </div>
  </div>
</section>

<!-- ── How RideShare Works (Tabbed & Sequential) ────────────────── -->
<section class="py-20 bg-[#FAF6EE]">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="text-center max-w-2xl mx-auto mb-16">
      <span class="text-xs font-bold uppercase tracking-widest text-[#FF6B4A] font-['Sora']">Seamless Process</span>
      <h2 class="text-3xl sm:text-4xl font-extrabold text-[#0B2E25] mt-1">How RideShare Works</h2>
      <p class="mt-3 text-sm sm:text-base text-[#4A5A54]">Three simple steps to connect, travel safely, and split fuel costs without headaches.</p>
    </div>

    <div class="grid md:grid-cols-3 gap-8">
      <!-- Step 1 -->
      <div class="card p-8 text-center relative group">
        <div class="w-14 h-14 bg-[#FFF6DB] border border-[#FFE699] rounded-2xl flex items-center justify-center mx-auto mb-6 text-[#0F3D2E] shadow-sm group-hover:scale-110 transition-transform">
          <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
          </svg>
        </div>
        <span class="inline-block px-3 py-1 bg-[#0F3D2E] text-[#FAF6EE] text-xs font-bold rounded-full font-['Sora'] mb-3">STEP 01</span>
        <h3 class="text-lg font-bold text-[#0B2E25] mb-2 font-['Sora']">Create Your Profile</h3>
        <p class="text-sm text-[#4A5A54] leading-relaxed">
          Sign up with your phone number and email as a passenger or register your vehicle to offer seats as a driver.
        </p>
      </div>

      <!-- Step 2 -->
      <div class="card p-8 text-center relative group">
        <div class="w-14 h-14 bg-[#E8F5E9] border border-[#C8E6C9] rounded-2xl flex items-center justify-center mx-auto mb-6 text-[#1B5E20] shadow-sm group-hover:scale-110 transition-transform">
          <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
          </svg>
        </div>
        <span class="inline-block px-3 py-1 bg-[#0F3D2E] text-[#FAF6EE] text-xs font-bold rounded-full font-['Sora'] mb-3">STEP 02</span>
        <h3 class="text-lg font-bold text-[#0B2E25] mb-2 font-['Sora']">Search or List Trips</h3>
        <p class="text-sm text-[#4A5A54] leading-relaxed">
          Filter rides by exact departure time and fare. Drivers set transparent per-seat pricing and route timings.
        </p>
      </div>

      <!-- Step 3 -->
      <div class="card p-8 text-center relative group">
        <div class="w-14 h-14 bg-[#F2EDE0] border border-[#E5DFD1] rounded-2xl flex items-center justify-center mx-auto mb-6 text-[#FF6B4A] shadow-sm group-hover:scale-110 transition-transform">
          <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
        </div>
        <span class="inline-block px-3 py-1 bg-[#0F3D2E] text-[#FAF6EE] text-xs font-bold rounded-full font-['Sora'] mb-3">STEP 03</span>
        <h3 class="text-lg font-bold text-[#0B2E25] mb-2 font-['Sora']">Book &amp; Travel Together</h3>
        <p class="text-sm text-[#4A5A54] leading-relaxed">
          Receive confirmation, meet at the pickup point, and settle payments smoothly via cash or UPI directly with the driver.
        </p>
      </div>
    </div>
  </div>
</section>

<!-- ── Why Choose RideShare (Value Proposition) ────────────────── -->
<section class="py-20 bg-white border-t border-[#E5DFD1]">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="text-center max-w-2xl mx-auto mb-16">
      <span class="text-xs font-bold uppercase tracking-widest text-[#0F3D2E] font-['Sora']">Platform Advantages</span>
      <h2 class="text-3xl sm:text-4xl font-extrabold text-[#0B2E25] mt-1">Built for Daily Indian Commuters</h2>
      <p class="mt-3 text-sm sm:text-base text-[#4A5A54]">Smart economic sense combined with accountable profiles and environmental responsibility.</p>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
      <!-- 1 -->
      <div class="card">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-[#FFF6DB] text-[#0F3D2E] flex items-center justify-center shrink-0 font-bold text-lg font-['Sora']">
            ₹
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] mb-1 font-['Sora']">Save Up to 70% Travel Cost</h3>
            <p class="text-xs text-[#4A5A54] leading-relaxed">
              Why pay private taxi surges? Split highway toll and fuel expenses for genuine savings every single week.
            </p>
          </div>
        </div>
      </div>

      <!-- 2 -->
      <div class="card">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-[#E8F5E9] text-[#1B5E20] flex items-center justify-center shrink-0">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] mb-1 font-['Sora']">Eco-Friendly Shared Mobility</h3>
            <p class="text-xs text-[#4A5A54] leading-relaxed">
              Every shared car removes multiple single-occupancy vehicles from crowded highway corridors, reducing CO₂ output.
            </p>
          </div>
        </div>
      </div>

      <!-- 3 -->
      <div class="card">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-[#F2EDE0] text-[#0F3D2E] flex items-center justify-center shrink-0">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] mb-1 font-['Sora']">Registered Community Profiles</h3>
            <p class="text-xs text-[#4A5A54] leading-relaxed">
              Registered emails, phones, and driver vehicle registration data are strictly recorded for platform accountability.
            </p>
          </div>
        </div>
      </div>

      <!-- 4 -->
      <div class="card">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-[#FFF6DB] text-[#FF6B4A] flex items-center justify-center shrink-0">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] mb-1 font-['Sora']">Cash &amp; Direct UPI</h3>
            <p class="text-xs text-[#4A5A54] leading-relaxed">
              Zero payment gateway fees. Pay your driver directly at boarding via Google Pay, PhonePe, Paytm, or cash.
            </p>
          </div>
        </div>
      </div>

      <!-- 5 -->
      <div class="card">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-[#E8F5E9] text-[#0F3D2E] flex items-center justify-center shrink-0">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] mb-1 font-['Sora']">Flexible Departure Timings</h3>
            <p class="text-xs text-[#4A5A54] leading-relaxed">
              Morning and evening slots to match student batches and office shifts between twin cities.
            </p>
          </div>
        </div>
      </div>

      <!-- 6 -->
      <div class="card">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-[#F2EDE0] text-[#0B2E25] flex items-center justify-center shrink-0">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] mb-1 font-['Sora']">Atomic Seat Guarantee</h3>
            <p class="text-xs text-[#4A5A54] leading-relaxed">
              ACID transactional row-locking guarantees that once confirmed, your seat can never be double-booked.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ── Call-to-Action Banner ────────────────────────────────────── -->
<section class="bg-gradient-to-r from-[#0F3D2E] to-[#0B2E25] text-[#FAF6EE] py-16 border-t border-[#164D3B]">
  <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center space-y-6">
    <h2 class="text-3xl sm:text-4xl font-extrabold font-['Sora'] text-[#FAF6EE]">Ready to Travel Smarter &amp; Cheaper?</h2>
    <p class="text-[#E5DFD1] text-base max-w-xl mx-auto">
      Join registered daily commuters across your region today. Registration takes less than 60 seconds.
    </p>
    <div class="flex flex-wrap gap-4 justify-center pt-2">
      <?php if (!is_logged_in()): ?>
        <a href="/register.php" class="btn-primary py-3.5 px-8 text-sm">
          Create Free Account
        </a>
        <a href="/find-rides.php" class="btn-secondary py-3.5 px-8 text-sm bg-transparent text-[#FAF6EE] border-[#E5DFD1] hover:bg-[#164D3B] hover:text-[#FAF6EE]">
          Explore Active Rides
        </a>
      <?php else: ?>
        <a href="/dashboard.php" class="btn-primary py-3.5 px-8 text-sm">
          Go to Your Dashboard ➔
        </a>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
