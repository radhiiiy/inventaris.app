// Self-hosted Bootstrap JS bundle (Popper included) instead of loading from
// a CDN on every page load.
import 'bootstrap/dist/js/bootstrap.bundle.min.js';

(function () {
    var sidebar = document.getElementById('appSidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var toggleBtn = document.getElementById('sidebarToggleBtn');

    function openSidebar() {
        if (!sidebar || !overlay) return;
        sidebar.classList.add('show');
        overlay.classList.add('show');
    }

    function closeSidebar() {
        if (!sidebar || !overlay) return;
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.contains('show') ? closeSidebar() : openSidebar();
        });
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    // Auto-close sidebar after tapping a nav link on mobile
    if (sidebar) {
        sidebar.querySelectorAll('.nav-link').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth < 992) closeSidebar();
            });
        });
    }

    // Reset sidebar state when resizing back to desktop
    if (sidebar) {
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 992) closeSidebar();
        });
    }
})();

// Cegah klik ganda: begitu sebuah form (POST/PATCH/DELETE) dikirim, tombol submit-nya dikunci
// sementara dan diberi tanda "Memproses...". Mencegah data/transaksi ganda saat koneksi lambat
// (mis. di kapal). Form yang dibatalkan lewat confirm() tidak dikunci. Tombol akan aktif lagi
// kalau user menekan tombol Back (halaman diambil dari cache browser).
(function () {
    function tombolUntuk(form) {
        var daftar = Array.prototype.slice.call(
            form.querySelectorAll('button:not([type="button"]):not([type="reset"]), input[type="submit"]')
        );
        if (form.id) {
            daftar = daftar.concat(Array.prototype.slice.call(document.querySelectorAll('button[form="' + form.id + '"]')));
        }
        return daftar;
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.tagName || form.tagName !== 'FORM') return;
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
        if (form.hasAttribute('data-no-lock')) return;

        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }

        // Tunggu satu tick: kalau handler lain (mis. confirm) membatalkan submit, jangan kunci form.
        setTimeout(function () {
            if (e.defaultPrevented) return;
            form.dataset.submitting = '1';
            tombolUntuk(form).forEach(function (b) {
                b.disabled = true;
                b.dataset.labelAsli = b.innerHTML;
                if (b.tagName === 'BUTTON') {
                    b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Memproses...';
                }
            });
        }, 0);
    });

    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
            delete form.dataset.submitting;
            tombolUntuk(form).forEach(function (b) {
                b.disabled = false;
                if (b.dataset.labelAsli) b.innerHTML = b.dataset.labelAsli;
            });
        });
    });
})();
