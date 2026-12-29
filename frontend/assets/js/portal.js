// frontend/assets/js/portal.js
(() => {
  const STATUS_API_URL = 'backend/api/public/status.php';
  const POLL_INTERVAL_MS = 30000;

  const toastEl = document.getElementById('toast');
  const toastTextEl = document.getElementById('toast-text');
  let toastTimer = null;

  function showToast(message) {
    if (!toastEl || !toastTextEl) return;
    toastTextEl.textContent = message;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toastEl.classList.remove('show');
    }, 3200);
  }

  // 1. Theme Toggle (Light / Dark + persistence)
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
      showToast(next === 'dark' ? 'Tema gelap aktif' : 'Tema terang aktif');
    });
  }

  // 2. Scroll Progress + Sticky Nav Shadow + Active Link Spy
  const progressEl = document.getElementById('progres');
  const navEl = document.getElementById('nav');
  const navLinks = Array.from(document.querySelectorAll('.nav-link[data-section]'));
  const sections = navLinks
    .map((link) => document.getElementById(link.dataset.section))
    .filter(Boolean);

  function handleScroll() {
    const doc = document.documentElement;
    const scrollTop = doc.scrollTop || document.body.scrollTop || 0;
    const maxScroll = Math.max(1, doc.scrollHeight - doc.clientHeight);
    const ratio = Math.min(1, Math.max(0, scrollTop / maxScroll));

    if (progressEl) {
      progressEl.style.transform = `scaleX(${ratio})`;
    }
    if (navEl) {
      navEl.classList.toggle('scrolled', scrollTop > 16);
    }

    const marker = scrollTop + 140;
    let activeId = '';
    for (const sec of sections) {
      if (sec.offsetTop <= marker) {
        activeId = sec.id;
      }
    }
    for (const link of navLinks) {
      link.classList.toggle('active', link.dataset.section === activeId);
    }
  }

  window.addEventListener('scroll', handleScroll, { passive: true });
  handleScroll();

  // 3. Close <details id="menu"> on outside click or anchor click
  const menuDetails = document.getElementById('menu');
  if (menuDetails) {
    document.addEventListener('click', (e) => {
      if (menuDetails.open && !menuDetails.contains(e.target)) {
        menuDetails.open = false;
      }
    });
    menuDetails.querySelectorAll('a[href^="#"]').forEach((anchor) => {
      anchor.addEventListener('click', () => {
        menuDetails.open = false;
      });
    });
  }

  // 4. IntersectionObserver for .reveal animations
  const revealEls = Array.from(document.querySelectorAll('.reveal'));
  if ('IntersectionObserver' in window && revealEls.length > 0) {
    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
          }
        }
      },
      { threshold: 0.08, rootMargin: '0px 0px -24px 0px' }
    );
    revealEls.forEach((el) => observer.observe(el));
  } else {
    revealEls.forEach((el) => el.classList.add('is-visible'));
  }

  // 5. Catalog Live Search & Reset
  const searchInput = document.getElementById('cari-layanan');
  const resetBtn = document.getElementById('reset-cari');
  const cards = Array.from(document.querySelectorAll('.kartu-layanan'));
  const emptyState = document.getElementById('layanan-kosong');

  function filterCatalog() {
    if (!searchInput || cards.length === 0) return;
    const query = searchInput.value.trim().toLowerCase();
    let visibleCount = 0;

    for (const card of cards) {
      const hay = (card.dataset.cari || card.textContent || '').toLowerCase();
      const match = query === '' || hay.includes(query);
      card.hidden = !match;
      if (match) visibleCount++;
    }

    if (emptyState) {
      emptyState.hidden = visibleCount > 0;
    }
  }

  if (searchInput) {
    searchInput.addEventListener('input', filterCatalog);
  }
  if (resetBtn && searchInput) {
    resetBtn.addEventListener('click', () => {
      searchInput.value = '';
      filterCatalog();
      searchInput.focus();
    });
  }

  // 6. Live Queue & Workshop Status Polling
  const dotBuka = document.getElementById('titik-buka');
  const textBuka = document.getElementById('teks-buka');
  const estEl = document.getElementById('antre-estimasi');
  const waitEl = document.getElementById('antre-menunggu');
  const workEl = document.getElementById('antre-dikerjakan');
  const errEl = document.getElementById('antre-galat');

  async function refreshStatus() {
    try {
      const res = await fetch(STATUS_API_URL, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const data = await res.json();

      const isOpen = Boolean(data.is_open ?? data.isBuka ?? true);
      if (textBuka && (data.label || data.labelBuka)) {
        textBuka.textContent = data.label || data.labelBuka;
      }
      if (dotBuka) {
        dotBuka.style.backgroundColor = isOpen ? 'var(--success)' : 'var(--danger)';
        dotBuka.classList.toggle('animate-status-pulse', isOpen);
      }

      if (estEl && data.estimasi_menit !== undefined) {
        estEl.textContent = String(Number(data.estimasi_menit) || 0);
      }
      if (waitEl && data.menunggu !== undefined) {
        waitEl.textContent = String(Number(data.menunggu) || 0);
      }
      if (workEl && data.dikerjakan !== undefined) {
        workEl.textContent = String(Number(data.dikerjakan) || 0);
      }
      if (errEl) {
        errEl.hidden = true;
      }
    } catch {
      if (errEl) {
        errEl.hidden = false;
      }
    }
  }

  refreshStatus();
  setInterval(refreshStatus, POLL_INTERVAL_MS);
})();