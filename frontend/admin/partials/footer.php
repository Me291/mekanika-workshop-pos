<?php
// frontend/admin/partials/footer.php
?>
      </main>

      <footer class="no-print border-t border-line px-4 py-4 text-[12px] text-muted sm:px-6 lg:px-10">
        Mekanika Bengkel Motor — Panel Administrasi
      </footer>
    </div>
  </div>

  <script>
    (() => {
      // Toast notifikasi
      const toast = document.getElementById('adminToast');
      const tutupToastBtn = document.getElementById('tutupAdminToast');
      const tutupToast = () => {
        if (toast) toast.classList.remove('tampil');
      };
      if (toast) {
        requestAnimationFrame(() => toast.classList.add('tampil'));
        setTimeout(tutupToast, 4000);
        if (tutupToastBtn) tutupToastBtn.addEventListener('click', tutupToast);
      }

      // Drawer sidebar mobile/tablet
      const sidebar = document.getElementById('adminSidebar');
      const backdrop = document.getElementById('sidebarBackdrop');
      const bukaBtn = document.getElementById('bukaSidebarBtn');
      const tutupBtn = document.getElementById('tutupSidebarBtn');

      const setSidebar = (buka) => {
        if (!sidebar || !backdrop) return;
        sidebar.classList.toggle('terbuka', buka);
        backdrop.classList.toggle('terbuka', buka);
        if (bukaBtn) bukaBtn.setAttribute('aria-expanded', String(buka));
        document.body.style.overflow = buka ? 'hidden' : '';
      };

      if (bukaBtn) bukaBtn.addEventListener('click', () => setSidebar(true));
      if (tutupBtn) tutupBtn.addEventListener('click', () => setSidebar(false));
      if (backdrop) backdrop.addEventListener('click', () => setSidebar(false));

      document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && sidebar && sidebar.classList.contains('terbuka')) {
          setSidebar(false);
          if (bukaBtn) bukaBtn.focus();
        }
      });

      window.addEventListener('resize', () => {
        if (window.innerWidth >= 1024 && sidebar && sidebar.classList.contains('terbuka')) {
          setSidebar(false);
        }
      });
    })();
  </script>
</body>

</html>