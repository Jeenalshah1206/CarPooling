<?php
/**
 * Site-wide footer.
 * Closes the <main> opened in header.php.
 */
$site_name = 'RideShare';
$current_year = date('Y');
?>
</main><!-- /.flex-1 main -->

<!-- ── Footer ──────────────────────────────────────────────────── -->
<footer class="bg-[#0B2E25] text-[#FAF6EE] border-t border-[#164D3B] mt-20">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10">

      <!-- Brand Column -->
      <div class="lg:col-span-2 space-y-4">
        <a href="/index.php" class="flex items-center gap-3">
          <img src="/assets/images/logo-mark.svg" alt="RideShare" class="w-10 h-10">
          <span class="font-extrabold text-2xl tracking-tight text-[#FAF6EE] font-['Sora']">
            Ride<span class="text-[#FF6B4A]">Share</span><span class="text-[#FFC531]">.</span>
          </span>
        </a>
        <p class="text-sm text-[#E5DFD1] leading-relaxed max-w-sm">
          India's community-driven commuter carpooling network. Connecting daily travelers, university students, and professionals to share empty seats, reduce emissions, and cut commute costs.
        </p>
        <div class="flex items-center gap-2 pt-2">
          <span class="badge-payment-cash text-xs bg-[#164D3B] text-[#FFC531] border-[#0F3D2E]">
            💵 Direct Cash / UPI at Boarding
          </span>
          <span class="badge-payment-cash text-xs bg-[#164D3B] text-[#FAF6EE] border-[#0F3D2E]">
            🌱 Zero Platform Markup
          </span>
        </div>
      </div>

      <!-- Popular Corridors -->
      <div>
        <h3 class="text-xs font-bold uppercase tracking-widest text-[#FFC531] mb-4 font-['Sora']">Key Corridors</h3>
        <ul class="space-y-2.5 text-sm text-[#E5DFD1]">
          <li><a href="/find-rides.php?origin=Indore&destination=Bhopal" class="hover:text-[#FF6B4A] transition-colors flex items-center gap-1.5"><span>Indore ➔ Bhopal</span> <span class="text-[10px] text-[#FFC531] font-bold font-['Sora']">₹250</span></a></li>
          <li><a href="/find-rides.php?origin=Mumbai&destination=Pune" class="hover:text-[#FF6B4A] transition-colors flex items-center gap-1.5"><span>Mumbai ➔ Pune</span> <span class="text-[10px] text-[#FFC531] font-bold font-['Sora']">₹350</span></a></li>
          <li><a href="/find-rides.php?origin=Delhi&destination=Jaipur" class="hover:text-[#FF6B4A] transition-colors flex items-center gap-1.5"><span>Delhi ➔ Jaipur</span> <span class="text-[10px] text-[#FFC531] font-bold font-['Sora']">₹400</span></a></li>
          <li><a href="/find-rides.php?origin=Ahmedabad&destination=Vadodara" class="hover:text-[#FF6B4A] transition-colors flex items-center gap-1.5"><span>Ahmedabad ➔ Vadodara</span> <span class="text-[10px] text-[#FFC531] font-bold font-['Sora']">₹200</span></a></li>
        </ul>
      </div>

      <!-- Quick Links -->
      <div>
        <h3 class="text-xs font-bold uppercase tracking-widest text-[#FFC531] mb-4 font-['Sora']">Explore</h3>
        <ul class="space-y-2.5 text-sm text-[#E5DFD1]">
          <li><a href="/find-rides.php" class="hover:text-[#FF6B4A] transition-colors">Find a Ride</a></li>
          <li><a href="/offer-ride.php" class="hover:text-[#FF6B4A] transition-colors">Publish a Trip</a></li>
          <li><a href="/about.php"      class="hover:text-[#FF6B4A] transition-colors">About the Project</a></li>
          <li><a href="/contact.php"    class="hover:text-[#FF6B4A] transition-colors">Help & Contact</a></li>
        </ul>
      </div>

      <!-- Account & Roles -->
      <div>
        <h3 class="text-xs font-bold uppercase tracking-widest text-[#FFC531] mb-4 font-['Sora']">Account</h3>
        <ul class="space-y-2.5 text-sm text-[#E5DFD1]">
          <li><a href="/login.php"      class="hover:text-[#FF6B4A] transition-colors">Sign In</a></li>
          <li><a href="/register.php"   class="hover:text-[#FF6B4A] transition-colors">Create Account</a></li>
          <li><a href="/dashboard.php"  class="hover:text-[#FF6B4A] transition-colors">My Dashboard</a></li>
          <li><a href="/profile.php"    class="hover:text-[#FF6B4A] transition-colors">Profile & Vehicles</a></li>
        </ul>
      </div>

    </div>

    <!-- Bottom Bar -->
    <div class="border-t border-[#164D3B] mt-12 pt-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#E5DFD1]">
      <p>&copy; <?= $current_year ?> <?= e($site_name) ?>. Developed with PHP 8.3 & MySQL (InnoDB).</p>
      <div class="flex items-center gap-4">
        <span>Atomic Seat Reservation Enabled</span>
        <span>•</span>
        <span>India Standard Time (Asia/Kolkata)</span>
      </div>
    </div>
  </div>
</footer>

<script src="/assets/js/app.js"></script>
</body>
</html>
