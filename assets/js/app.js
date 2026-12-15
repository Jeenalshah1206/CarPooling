/**
 * app.js — Global vanilla JavaScript for RideShare
 */

document.addEventListener('DOMContentLoaded', () => {

  // ── Mobile navigation toggle ──────────────────────────────────
  const mobileMenuBtn = document.getElementById('mobileMenuBtn');
  const mobileMenu    = document.getElementById('mobileMenu');
  if (mobileMenuBtn && mobileMenu) {
    mobileMenuBtn.addEventListener('click', () => {
      mobileMenu.classList.toggle('hidden');
    });
  }

  // ── User dropdown ─────────────────────────────────────────────
  const userMenuBtn      = document.getElementById('userMenuBtn');
  const userMenuDropdown = document.getElementById('userMenuDropdown');
  if (userMenuBtn && userMenuDropdown) {
    userMenuBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      const open = !userMenuDropdown.classList.contains('hidden');
      userMenuDropdown.classList.toggle('hidden', open);
      userMenuBtn.setAttribute('aria-expanded', String(!open));
    });
    document.addEventListener('click', () => {
      userMenuDropdown.classList.add('hidden');
      userMenuBtn.setAttribute('aria-expanded', 'false');
    });
  }

  // ── Password visibility toggles ───────────────────────────────
  document.querySelectorAll('[data-toggle-password]').forEach(btn => {
    const targetId = btn.getAttribute('data-toggle-password');
    const input    = document.getElementById(targetId);
    if (!input) return;
    btn.addEventListener('click', () => {
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.querySelector('.eye-icon')?.classList.toggle('hidden', show);
      btn.querySelector('.eye-off-icon')?.classList.toggle('hidden', !show);
    });
  });

  // ── Confirm dialogs for destructive actions ───────────────────
  document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!confirm(msg)) e.preventDefault();
    });
  });

  // ── Seat × price calculator ────────────────────────────────────
  const seatsInput     = document.getElementById('seats_requested');
  const pricePerSeat   = document.getElementById('price_per_seat_value');
  const totalDisplay   = document.getElementById('total_price_display');
  if (seatsInput && pricePerSeat && totalDisplay) {
    const updateTotal = () => {
      const seats = parseInt(seatsInput.value, 10) || 0;
      const price = parseFloat(pricePerSeat.value) || 0;
      const total = (seats * price).toFixed(2);
      totalDisplay.textContent = '₹ ' + total;
    };
    seatsInput.addEventListener('input', updateTotal);
    updateTotal();
  }

  // ── Auto-hide flash messages after 5 s ───────────────────────
  const flash = document.querySelector('[role="alert"]');
  if (flash) {
    setTimeout(() => {
      flash.style.transition = 'opacity 0.4s';
      flash.style.opacity = '0';
      setTimeout(() => flash.remove(), 400);
    }, 5000);
  }

  // ── Tailwind class anchors (scanned by CLI) ───────────────────
  // nav-link: text-sm font-medium text-gray-600 hover:text-blue-600 px-3 py-2 rounded-lg transition-colors
  // dropdown-item: block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-700 transition-colors
  // mobile-nav-link: block px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 rounded-lg

});
