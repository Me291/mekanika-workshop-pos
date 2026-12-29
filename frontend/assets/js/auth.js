// frontend/assets/js/auth.js
(() => {
  // 1. Theme Toggle
  const themeToggle = document.getElementById('theme-toggle');
  if (themeToggle) {
    themeToggle.addEventListener('click', () => {
      const current = document.documentElement.getAttribute('data-theme') || 'light';
      const next = current === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try {
        localStorage.setItem('mekanika-theme', next);
      } catch {
        // Ignore storage errors
      }
    });
  }

  // 2. Toggle Password Visibility
  document.querySelectorAll('[data-lihat]').forEach((btn) => {
    const targetId = btn.getAttribute('data-lihat');
    const input = targetId ? document.getElementById(targetId) : null;
    if (!input) return;

    btn.addEventListener('click', () => {
      const isPassword = input.type === 'password';
      input.type = isPassword ? 'text' : 'password';
      btn.textContent = isPassword ? 'Sembunyi' : 'Lihat';
      btn.setAttribute('aria-pressed', String(isPassword));
      btn.setAttribute('aria-label', isPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  });

  // 3. Flash Toast Dismiss
  const toastEl = document.getElementById('androidToast');
  const closeToastBtn = document.getElementById('tutupToastBtn');
  if (toastEl) {
    const dismiss = () => toastEl.classList.add('hide');
    if (closeToastBtn) closeToastBtn.addEventListener('click', dismiss);
    setTimeout(dismiss, 4500);
  }

  // 4. Form Submit Shimmer State
  const form = document.querySelector('form[action*="auth.php"]');
  if (form) {
    form.addEventListener('submit', () => {
      const card = form.closest('.fluent-card');
      const label = document.getElementById('submitLabel');
      const submitBtn = form.querySelector('button[type="submit"]');
      if (card) card.classList.add('is-submitting');
      if (label) label.textContent = 'Memproses...';
      if (submitBtn) submitBtn.disabled = true;
    });
  }
})();