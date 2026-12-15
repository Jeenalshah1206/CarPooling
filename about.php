<?php
/**
 * about.php — About RideShare platform
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$page_title = 'About Us';
$page_description = 'Learn more about RideShare, our mission, safety standards, and how our carpooling community works.';
require_once __DIR__ . '/includes/header.php';
?>

<div class="py-12 bg-white">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <!-- Header Section -->
    <div class="text-center max-w-3xl mx-auto mb-16">
      <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200 mb-4">
        Our Mission &amp; Story
      </span>
      <h1 class="text-3xl sm:text-4xl font-extrabold text-gray-900 tracking-tight">
        Making Daily Commutes Smarter, Greener &amp; Affordable
      </h1>
      <p class="mt-4 text-lg text-gray-600 leading-relaxed">
        RideShare connects drivers with empty seats to commuters heading the same way. By sharing trips, we reduce traffic congestion, slash carbon emissions, and make intercity and daily travel affordable for everyone.
      </p>
    </div>

    <!-- Core Values Grid -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-20">
      <div class="p-8 rounded-2xl bg-gray-50 border border-gray-100 shadow-sm hover:shadow-md transition-shadow">
        <div class="w-12 h-12 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center mb-6">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </div>
        <h3 class="text-xl font-bold text-gray-900 mb-2">Cost Efficient</h3>
        <p class="text-gray-600 text-sm leading-relaxed">
          Splitting travel costs means fuel and toll expenses are shared fairly between driver and passengers. Travel for a fraction of traditional train or taxi costs.
        </p>
      </div>

      <div class="p-8 rounded-2xl bg-gray-50 border border-gray-100 shadow-sm hover:shadow-md transition-shadow">
        <div class="w-12 h-12 rounded-xl bg-green-100 text-green-600 flex items-center justify-center mb-6">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </div>
        <h3 class="text-xl font-bold text-gray-900 mb-2">Eco-Conscious</h3>
        <p class="text-gray-600 text-sm leading-relaxed">
          Fewer single-occupancy vehicles on the road translates directly to less CO₂ emitted into our atmosphere. One shared car can take 3 cars off congested highways.
        </p>
      </div>

      <div class="p-8 rounded-2xl bg-gray-50 border border-gray-100 shadow-sm hover:shadow-md transition-shadow">
        <div class="w-12 h-12 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center mb-6">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
          </svg>
        </div>
        <h3 class="text-xl font-bold text-[#0B2E25] font-['Sora'] mb-2">Accountable Community</h3>
        <p class="text-[#4A5A54] text-sm leading-relaxed">
          Every driver and passenger creates a registered profile. Detailed ride listings, clear pickup points, and transparent seat limits keep your journey organized and predictable.
        </p>
      </div>
    </div>

    <!-- How Trust & Safety Works -->
    <div class="bg-blue-50/60 rounded-3xl p-8 sm:p-12 border border-blue-100 mb-16">
      <div class="max-w-3xl">
        <h2 class="text-2xl sm:text-3xl font-extrabold text-gray-900 mb-4">
          Built with Trust &amp; Community First
        </h2>
        <p class="text-gray-600 leading-relaxed mb-6">
          Whether you are driving across cities or taking a routine university commute, RideShare prioritizes accountability and transparency:
        </p>
        <ul class="space-y-3 text-gray-700">
          <li class="flex items-start gap-3">
            <span class="text-blue-600 font-bold">✓</span>
            <span><strong>Transparent Pricing:</strong> Drivers set fair, per-seat contribution rates with zero hidden surge fees.</span>
          </li>
          <li class="flex items-start gap-3">
            <span class="text-blue-600 font-bold">✓</span>
            <span><strong>Direct Booking Workflow:</strong> Drivers review passenger seat requests before approving to ensure route compatibility.</span>
          </li>
          <li class="flex items-start gap-3">
            <span class="text-blue-600 font-bold">✓</span>
            <span><strong>Seat Availability Protection:</strong> Automated seat tracking prevents double bookings and concurrent over-subscription.</span>
          </li>
        </ul>
      </div>
    </div>

    <!-- Call to Action Banner -->
    <div class="text-center bg-gray-900 text-white rounded-3xl py-12 px-6">
      <h2 class="text-2xl sm:text-3xl font-extrabold mb-4">Ready to start your journey?</h2>
      <p class="text-gray-300 max-w-xl mx-auto mb-8">
        Join hundreds of daily commuters saving money and making new friends along the way.
      </p>
      <div class="flex flex-wrap justify-center gap-4">
        <a href="/find-rides.php" class="px-6 py-3 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors shadow">
          Find a Ride
        </a>
        <a href="/register.php" class="px-6 py-3 rounded-xl bg-white/10 text-white font-semibold hover:bg-white/20 transition-colors border border-white/20">
          Sign Up Now
        </a>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
