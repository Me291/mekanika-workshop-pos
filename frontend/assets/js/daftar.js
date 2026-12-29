// frontend/assets/js/daftar.js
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

  // 4. Two-Step Register Wizard
  const form = document.getElementById('formDaftar');
  const groupStep1 = document.getElementById('groupStep1');
  const groupStep2 = document.getElementById('groupStep2');
  const btnBack = document.getElementById('btnBack');
  const submitBtn = document.getElementById('submitBtn');
  const submitLabel = document.getElementById('submitLabel');
  const stepLabel = document.getElementById('stepLabel');
  const stepPercent = document.getElementById('stepPercent');
  const stepBar = document.getElementById('stepBar');
  const asideBadge = document.getElementById('asideStepBadge');
  const asideStep1 = document.getElementById('asideStep1');
  const asideStep2 = document.getElementById('asideStep2');

  const namaInput = document.getElementById('nama');
  const waInput = document.getElementById('whatsapp');
  const platInput = document.getElementById('plat');
  const passInput = document.getElementById('password');
  const confInput = document.getElementById('konfirmasi');
  const strengthBar = document.getElementById('strengthBar');
  const strengthText = document.getElementById('strengthText');
  const matchError = document.getElementById('matchError');

  let currentStep = 1;

  function setStep(step) {
    currentStep = step;
    const isStep2 = step === 2;

    if (groupStep1) groupStep1.hidden = isStep2;
    if (groupStep2) groupStep2.hidden = !isStep2;
    if (btnBack) btnBack.hidden = !isStep2;

    if (passInput) passInput.disabled = !isStep2;
    if (confInput) confInput.disabled = !isStep2;

    if (stepLabel) {
      stepLabel.textContent = isStep2
        ? 'Langkah 2 dari 2: kata sandi'
        : 'Langkah 1 dari 2: data diri';
    }
    if (stepPercent) stepPercent.textContent = isStep2 ? '100%' : '50%';
    if (stepBar) stepBar.style.transform = isStep2 ? 'scaleX(1)' : 'scaleX(0.5)';
    if (submitLabel) submitLabel.textContent = isStep2 ? 'Buat akun' : 'Lanjut';
    if (asideBadge) asideBadge.textContent = isStep2 ? 'Langkah 2/2' : 'Langkah 1/2';

    if (asideStep1) asideStep1.classList.toggle('opacity-75', isStep2);
    if (asideStep2) asideStep2.classList.toggle('opacity-75', !isStep2);

    if (isStep2 && passInput) {
      passInput.focus();
    } else if (!isStep2 && namaInput) {
      namaInput.focus();
    }
  }

  function evaluateStrength(val) {
    let score = 0;
    if (val.length >= 8) score++;
    if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;

    const ratio = val.length === 0 ? 0 : Math.max(0.25, score / 4);
    if (strengthBar) {
      strengthBar.style.transform = `scaleX(${ratio})`;
      strengthBar.style.backgroundColor =
        score <= 1 ? 'var(--danger)' : score === 2 ? 'var(--warning)' : 'var(--success)';
    }
    if (strengthText) {
      if (val.length === 0) {
        strengthText.textContent = 'Minimal 8 karakter.';
      } else if (score <= 1) {
        strengthText.textContent = 'Kekuatan: lemah (tambah huruf besar/angka).';
      } else if (score === 2) {
        strengthText.textContent = 'Kekuatan: cukup.';
      } else {
        strengthText.textContent = 'Kekuatan: kuat.';
      }
    }
  }

  function checkMatch() {
    if (!passInput || !confInput || !matchError) return true;
    const mismatch = confInput.value.length > 0 && passInput.value !== confInput.value;
    matchError.hidden = !mismatch;
    return !mismatch;
  }

  if (platInput) {
    platInput.addEventListener('input', () => {
      platInput.value = platInput.value.toUpperCase();
    });
  }

  if (passInput) {
    passInput.addEventListener('input', () => {
      evaluateStrength(passInput.value);
      checkMatch();
    });
  }

  if (confInput) {
    confInput.addEventListener('input', checkMatch);
  }

  if (btnBack) {
    btnBack.addEventListener('click', () => setStep(1));
  }

  if (form) {
    form.addEventListener('submit', (e) => {
      if (currentStep === 1) {
        e.preventDefault();
        const validNama = namaInput && namaInput.checkValidity();
        const validWa = waInput && waInput.checkValidity();
        if (!validNama) {
          namaInput?.reportValidity();
          return;
        }
        if (!validWa) {
          waInput?.reportValidity();
          return;
        }
        setStep(2);
        return;
      }

      if (!checkMatch()) {
        e.preventDefault();
        confInput?.focus();
        return;
      }

      const card = form.closest('.fluent-card');
      if (card) card.classList.add('is-submitting');
      if (submitLabel) submitLabel.textContent = 'Menyimpan...';
      if (submitBtn) submitBtn.disabled = true;
    });
  }
})();