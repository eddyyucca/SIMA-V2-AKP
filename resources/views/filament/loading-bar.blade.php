{{-- Loading di seluruh aplikasi (panel dan halaman ITERA), gaya HRIS:
     - bilah progres tipis di atas layar langsung muncul saat berpindah halaman atau saat permintaan Livewire (tabel, filter, aksi);
     - kartu "Memuat data…" di tengah baru muncul bila perpindahan halaman lebih dari ±150 ms, jadi halaman yang cepat tidak berkedip;
     - tautan unduhan TIDAK memicu loading (atribut download, data-no-loading, target baru, atau alamat berkas) karena halaman tidak berganti;
     - semua loading padam sendiri bila tidak ada perpindahan halaman, jadi tidak pernah menggantung walau ada unduhan yang terlewat. --}}
<div id="akp-loading" aria-hidden="true"><span></span></div>
<div id="akp-pageload" class="akp-pageload" role="status" aria-live="polite" aria-hidden="true">
    <div class="akp-pageload-box">
        <div class="akp-spinner" aria-hidden="true"></div>
        <div class="akp-pageload-title">Memuat data...</div>
        <div class="akp-pageload-sub">Mohon tunggu, data sedang diproses.</div>
    </div>
</div>
<style>
    /* bilah progres: perpindahan halaman */
    html.akp-navigating::before { content: ''; position: fixed; top: 0; left: 0; height: 3px; width: 0; z-index: 100000; background: #29aae1; box-shadow: 0 0 6px #29aae1;
        animation: akp-progress 20s cubic-bezier(.1,.6,.2,1) forwards; pointer-events: none; }
    @keyframes akp-progress { to { width: 92%; } }
    /* bilah bergerak: permintaan Livewire */
    #akp-loading { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 99999; pointer-events: none; opacity: 0; transition: opacity .2s; }
    #akp-loading.on { opacity: 1; }
    #akp-loading span { display: block; height: 100%; width: 40%; background: linear-gradient(90deg, #29aae1, #37baab); border-radius: 0 3px 3px 0; animation: akp-load 1.1s ease-in-out infinite; }
    @keyframes akp-load { 0% { transform: translateX(-100%); } 100% { transform: translateX(260%); } }
    /* kartu di tengah */
    .akp-pageload { position: fixed; inset: 0; z-index: 99998; display: none; align-items: center; justify-content: center; background: rgba(255,255,255,.72); backdrop-filter: blur(2px); }
    .akp-pageload.is-visible { display: flex; }
    .akp-pageload-box { text-align: center; padding: 1.75rem 2.25rem; background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 12px 40px rgba(14,28,56,.15); font-family: system-ui, sans-serif; }
    .akp-spinner { width: 2rem; height: 2rem; margin: 0 auto; border-radius: 50%; border: 3px solid #cfe9f6; border-top-color: #29aae1; animation: akp-spin .8s linear infinite; }
    .akp-pageload-title { margin-top: .9rem; font-weight: 600; font-size: .95rem; }
    .akp-pageload-sub { margin-top: .15rem; font-size: .8rem; color: #64748b; }
    @keyframes akp-spin { to { transform: rotate(360deg); } }
    @media (prefers-color-scheme: dark) {
        .akp-pageload { background: rgba(15,23,42,.6); }
        .akp-pageload-box { background: #1f2937; color: #f1f5f9; border-color: #374151; }
        .akp-pageload-sub { color: #94a3b8; }
        .akp-spinner { border-color: #374151; border-top-color: #37baab; }
    }
</style>
<script>
    (function () {
        var root = document.documentElement, bar = document.getElementById('akp-loading'), card = document.getElementById('akp-pageload');
        var SHOW_AFTER = 150, pending = 0, barTimer = null, cardTimer = null, failTimer = null;

        // Alamat yang menghasilkan berkas (unduh/cetak/ekspor): halaman tidak berganti, jadi tidak boleh memunculkan loading.
        var DOWNLOAD = /(\/agent\/ekspor\/|\/reports\/|\/labels\/|\/cetak\/|\/templates\/|\/bast(-file)?\/|\/accessory-bast(-file)?\/|\/kontrak-sewa\/|\/stok-dokumen\/|\/disposal\/[^\/]+\/ba|\/requisition\/requests\/[^\/]+\/(pdf|document)|\/requisition\/settings\/reports\/|\/livewire\/|\/filament\/exports\/|\/unduh|\/download|\/export|\/ekspor|\.(csv|xlsx?|pdf|zip|exe|docx?|pptx?|png|jpe?g)(\?|$))/i;

        function hideAll() {
            pending = 0; clearTimeout(barTimer); clearTimeout(cardTimer); clearTimeout(failTimer); barTimer = cardTimer = failTimer = null;
            root.classList.remove('akp-navigating'); bar.classList.remove('on'); card.classList.remove('is-visible'); card.setAttribute('aria-hidden', 'true');
        }
        // pengaman: tanpa perpindahan halaman (mis. unduhan yang lolos dari daftar di atas), loading padam sendiri
        function failsafe(ms) { clearTimeout(failTimer); failTimer = setTimeout(hideAll, ms); }

        // perpindahan halaman: bilah progres langsung, kartu menyusul bila lama
        function navigating(ms) {
            root.classList.add('akp-navigating');
            clearTimeout(cardTimer);
            cardTimer = setTimeout(function () { card.classList.add('is-visible'); card.setAttribute('aria-hidden', 'false'); }, SHOW_AFTER);
            failsafe(ms);
        }

        function isDownloadUrl(href) { try { var u = new URL(href, location.href); return DOWNLOAD.test(u.pathname + u.search); } catch (e) { return true; } }

        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            var a = e.target.closest && e.target.closest('a[href]');
            if (!a || a.hasAttribute('download') || a.hasAttribute('data-no-loading') || a.hasAttribute('data-bs-toggle')) return;
            if (a.target && a.target !== '_self') return;
            var raw = a.getAttribute('href') || '';
            if (!raw || raw.charAt(0) === '#' || /^(javascript|mailto|tel|blob|data):/i.test(raw)) return;
            if (a.hasAttribute('wire:click') || a.hasAttribute('x-on:click') || a.hasAttribute('@click') || a.hasAttribute('wire:navigate')) return;
            try {
                var u = new URL(a.href, location.href);
                if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search)) return;
            } catch (x) { return; }
            if (isDownloadUrl(a.href)) return;
            navigating(15000);
        });

        // formulir biasa (login, keluar, kirim request). Pendengar lain bisa membatalkan pengiriman, jadi diperiksa setelahnya.
        document.addEventListener('submit', function (e) {
            var f = e.target;
            setTimeout(function () {
                if (e.defaultPrevented || f.target === '_blank' || f.hasAttribute('data-no-loading') || f.hasAttribute('wire:submit')) return;
                if (isDownloadUrl(f.action || location.href)) return;
                navigating(15000);
            }, 0);
        });

        // pindah halaman dengan cara lain (tombol Back browser, dll.): bilah saja, padam otomatis. Unduhan berkas juga memicu
        // beforeunload tetapi halaman tidak berpindah dan tidak ada kejadian lanjutan, jadi batas waktunya pendek.
        window.addEventListener('beforeunload', function () { if (!failTimer) { root.classList.add('akp-navigating'); failsafe(5000); } });
        // kembali lewat tombol back browser (halaman dari cache) tidak boleh menampilkan loading lagi
        window.addEventListener('pageshow', hideAll);
        document.addEventListener('visibilitychange', function () { if (!document.hidden && !cardTimer) hideAll(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hideAll(); });
        card.addEventListener('click', hideAll);

        // permintaan Livewire (filter, cari, urut, aksi, pagination). Unduhan dari aksi Livewire selesai bersama responsnya.
        document.addEventListener('livewire:init', function () {
            Livewire.hook('commit', function (ctx) {
                pending++; if (!barTimer) barTimer = setTimeout(function () { bar.classList.add('on'); }, SHOW_AFTER);
                var done = false, end = function () {
                    if (done) return; done = true; pending = Math.max(0, pending - 1);
                    if (pending === 0) { clearTimeout(barTimer); barTimer = null; bar.classList.remove('on'); }
                };
                ctx.respond(end); ctx.fail(end);
                setTimeout(end, 60000);
            });
        });
    })();
</script>
