        </main>
        <footer class="serene-footer py-4 mt-auto">
            <div class="container-xl text-center small text-muted d-flex flex-wrap justify-content-center align-items-center gap-3">
                <span class="d-inline-flex align-items-center gap-1">
                    <img src="<?= e(base_url('assets/logo.png')) ?>" alt="" width="18" height="18" aria-hidden="true" style="object-fit: contain;">
                    <span>Lost &amp; Found Kampus</span>
                </span>
                <?php if (!empty($_SESSION['user_id'])): ?>
                    <span>&middot;</span>
                    <a href="<?= e(base_url('support/index.php')) ?>" class="text-decoration-none fw-semibold">Pusat Bantuan &amp; CS</a>
                <?php endif; ?>
            </div>
        </footer>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            var toggleBtn = document.getElementById('sidebarToggleBtn');
            var closeBtn = document.getElementById('sidebarCloseBtn');

            function setSidebarOpen(open) {
                document.body.classList.toggle('sidebar-open', open);
                localStorage.setItem('sereneSidebarOpen', open ? '1' : '0');
            }

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    setSidebarOpen(!document.body.classList.contains('sidebar-open'));
                });
            }
            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    setSidebarOpen(false);
                });
            }

            var topbarWrap = document.querySelector('.serene-topbar-wrap');
            if (topbarWrap) {
                function updateTopbarScroll() {
                    topbarWrap.classList.toggle('is-scrolled', window.scrollY > 12);
                }
                updateTopbarScroll();
                window.addEventListener('scroll', updateTopbarScroll, { passive: true });
            }
        })();
    </script>
</body>
</html>
