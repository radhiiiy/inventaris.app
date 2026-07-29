<style>
    .barang-search-wrap {
        position: relative;
    }

    .barang-search-menu {
        display: none;
        position: fixed;
        z-index: 1080;
        max-height: 260px;
        overflow-y: auto;
        background: #fff;
        border: 1px solid #dee2e6;
        border-radius: .375rem;
        box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .15);
    }

    .barang-search-menu.show {
        display: block;
    }

    .barang-search-item {
        padding: .5rem .75rem;
        cursor: pointer;
        border-bottom: 1px solid #f1f3f5;
    }

    .barang-search-item:last-child {
        border-bottom: none;
    }

    .barang-search-item:hover,
    .barang-search-item.active {
        background: #f1f5ff;
    }

    .barang-search-item .nb-name {
        font-weight: 500;
        color: #1f2937;
        font-size: .92rem;
    }

    .barang-search-item .nb-meta {
        font-size: .78rem;
        color: #8a93a3;
    }

    .barang-search-empty,
    .barang-search-loading {
        padding: .6rem .75rem;
        font-size: .85rem;
        color: #8a93a3;
    }
</style>
<script>
    (function() {
        if (window.initBarangSearch) return; // sudah pernah di-load di halaman ini

        const SEARCH_URL = '{{ route('barang.search') }}';

        window.initBarangSearch = function(root, options) {
            options = options || {};
            const input = root.querySelector('.barang-search-input');
            const hidden = root.querySelector('.barang-search-hidden');
            const menu = root.querySelector('.barang-search-menu');
            if (!input || !hidden || !menu) return;

            document.body.appendChild(menu);

            root._barangSearchMenu = menu;

            let debounceTimer = null;
            let activeRequestId = 0;

            if (hidden.value && !input.value) {
                input.value = hidden.value;
            }

            function positionMenu() {
                const rect = input.getBoundingClientRect();

                const vv = window.visualViewport;
                const viewportTop = vv ? vv.offsetTop : 0;
                const viewportBottom = vv ? vv.offsetTop + vv.height : window.innerHeight;

                const spaceBelow = viewportBottom - rect.bottom;
                const spaceAbove = rect.top - viewportTop;
                const MIN_USABLE = 90;
                const openAbove = spaceBelow < MIN_USABLE && spaceAbove > spaceBelow;

                menu.style.left = Math.max(8, rect.left) + 'px';
                menu.style.width = rect.width + 'px';

                if (openAbove) {
                    menu.style.top = '';
                    menu.style.bottom = (window.innerHeight - rect.top + 2) + 'px';
                    menu.style.maxHeight = Math.max(90, Math.min(260, spaceAbove - 8)) + 'px';
                } else {
                    menu.style.bottom = '';
                    menu.style.top = (rect.bottom + 2) + 'px';
                    menu.style.maxHeight = Math.max(90, Math.min(260, spaceBelow - 8)) + 'px';
                }

                menu.scrollTop = 0;
            }

            function closeMenu() {
                menu.classList.remove('show');
                menu.innerHTML = '';
                window.removeEventListener('scroll', positionMenu, true);
                window.removeEventListener('resize', positionMenu);
            }

            function openMenu() {
                positionMenu();
                menu.classList.add('show');

                window.addEventListener('scroll', positionMenu, true);
                window.addEventListener('resize', positionMenu);
            }

            function selectItem(data) {
                input.value = data.nama_barang;
                hidden.value = data.nama_barang;
                closeMenu();
                if (typeof options.onSelect === 'function') {
                    options.onSelect(data);
                }
            }

            function renderResults(items, query) {
                menu.innerHTML = '';
                if (!items.length) {
                    const empty = document.createElement('div');
                    empty.className = 'barang-search-empty';
                    empty.textContent = query ?
                        'Tidak ditemukan "' + query + '". Nama ini akan dipakai sebagai barang baru.' :
                        'Ketik untuk mencari barang...';
                    menu.appendChild(empty);
                } else {
                    items.forEach(function(item) {
                        const el = document.createElement('div');
                        el.className = 'barang-search-item';

                        const nameEl = document.createElement('div');
                        nameEl.className = 'nb-name';
                        nameEl.textContent = item.nama_barang;

                        const metaParts = [];
                        if (item.part_number) metaParts.push('PN: ' + item.part_number);
                        if (item.kode_barang_dikapal) metaParts.push('Kode Kapal: ' + item
                            .kode_barang_dikapal);
                        if (item.satuan) metaParts.push(item.satuan);
                        const metaEl = document.createElement('div');
                        metaEl.className = 'nb-meta';
                        metaEl.textContent = metaParts.join(' · ');

                        el.appendChild(nameEl);
                        el.appendChild(metaEl);
                        el.addEventListener('mousedown', function(e) {
                            e.preventDefault();
                            selectItem(item);
                        });

                        menu.appendChild(el);
                    });
                }
                positionMenu();
                menu.classList.add('show');
            }

            function doSearch(query) {
                const requestId = ++activeRequestId;
                menu.innerHTML = '<div class="barang-search-loading">Mencari...</div>';
                openMenu();

                fetch(SEARCH_URL + '?q=' + encodeURIComponent(query))
                    .then(function(res) {
                        return res.ok ? res.json() : [];
                    })
                    .then(function(items) {
                        if (requestId !== activeRequestId) return;
                        renderResults(items || [], query);
                    })
                    .catch(function() {
                        if (requestId !== activeRequestId) return;
                        closeMenu();
                    });
            }

            input.addEventListener('input', function() {
                hidden.value = input
                    .value;
                const query = input.value.trim();
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function() {
                    doSearch(query);
                }, 250);
            });

            input.addEventListener('focus', function() {
                doSearch(input.value.trim());
            });

            input.addEventListener('blur', function() {
                // beri jeda supaya klik item (mousedown) sempat diproses sebelum menu ditutup
                setTimeout(closeMenu, 150);
            });

            input.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeMenu();
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    const active = menu.querySelector('.barang-search-item.active');
                    if (active) {
                        active.dispatchEvent(new Event('mousedown'));
                    } else {
                        hidden.value = input.value;
                        closeMenu();
                    }
                } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    const items = Array.from(menu.querySelectorAll('.barang-search-item'));
                    if (!items.length) return;
                    e.preventDefault();
                    let idx = items.findIndex(function(it) {
                        return it.classList.contains('active');
                    });
                    items.forEach(function(it) {
                        it.classList.remove('active');
                    });
                    idx = e.key === 'ArrowDown' ? (idx + 1) % items.length : (idx - 1 + items.length) %
                        items.length;
                    items[idx].classList.add('active');
                    items[idx].scrollIntoView({
                        block: 'nearest'
                    });
                }
            });
        };

        // auto-init untuk widget yang statis ada di halaman saat load
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.barang-search-wrap[data-autoinit]').forEach(function(el) {
                window.initBarangSearch(el);
            });
        });
    })();
</script>
