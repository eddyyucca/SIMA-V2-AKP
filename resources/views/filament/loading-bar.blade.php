{{-- Loading di seluruh aplikasi (panel dan halaman ITERA):
     - bilah tipis di atas layar untuk permintaan Livewire (tabel, filter, aksi) dan perpindahan halaman;
     - lapisan "Memuat halaman…" untuk klik tautan internal yang butuh waktu (muncul setelah ±350 ms, bukan untuk halaman yang cepat);
     - TIDAK dipasang untuk unduhan: tautan/formulir bertarget unduhan dilewati, dan semua loading punya batas waktu supaya tidak pernah menggantung
       (unduhan berkas tidak memicu perpindahan halaman, jadi tidak ada kejadian "selesai" yang bisa ditunggu). --}}
<div id="akp-loading" aria-hidden="true"><span></span></div>
<div id="akp-pageload" role="status" aria-live="polite" aria-hidden="true"><div class="akp-pl-box"><i></i><b>Memuat halaman…</b></div></div>
<style>
    #akp-loading { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 99999; pointer-events: none; opacity: 0; transition: opacity .2s; }
    #akp-loading.on { opacity: 1; }
    #akp-loading span { display: block; height: 100%; width: 40%; background: linear-gradient(90deg, #29aae1, #37baab); border-radius: 0 3px 3px 0; animation: akp-load 1.1s ease-in-out infinite; }
    @keyframes akp-load { 0% { transform: translateX(-100%); } 100% { transform: translateX(260%); } }
    #akp-pageload { position: fixed; inset: 0; z-index: 99998; display: none; align-items: center; justify-content: center; background: rgba(15,23,42,.28); backdrop-filter: blur(1.5px); }
    #akp-pageload.on { display: flex; }
    #akp-pageload .akp-pl-box { display: flex; align-items: center; gap: .75rem; padding: .85rem 1.25rem; border-radius: .75rem; background: #fff; color: #0f172a; box-shadow: 0 10px 30px rgba(0,0,0,.25); font: 600 .9rem system-ui, sans-serif; }
    #akp-pageload i { width: 1.25rem; height: 1.25rem; border-radius: 50%; border: 3px solid #cbd5e1; border-top-color: #29aae1; animation: akp-spin .8s linear infinite; }
    @keyframes akp-spin { to { transform: rotate(360deg); } }
    @media (prefers-color-scheme: dark) { #akp-pageload .akp-pl-box { background: #1f2937; color: #f1f5f9; } #akp-pageload i { border-color: #475569; border-top-color: #37baab; } }
</style>
<script>
    (function () {
        var bar = document.getElementById('akp-loading'), page = document.getElementById('akp-pageload');
        var pending = 0, barTimer = null, pageTimer = null, failTimer = null;

        // Alamat yang menghasilkan berkas (unduh/cetak/ekspor): tidak boleh memunculkan loading karena halaman tidak berpindah.
        var DOWNLOAD = /(\/agent\/ekspor\/|\/reports\/|\/labels\/|\/cetak\/|\/templates\/|\/bast(-file)?\/|\/accessory-bast(-file)?\/|\/kontrak-sewa\/|\/stok-dokumen\/|\/disposal\/[^\/]+\/ba|\/requisition\/requests\/[^\/]+\/(pdf|document)|\/requisition\/settings\/reports\/|\/livewire\/|\/filament\/exports\/|\/unduh|\/download|\/export|\/ekspor|\.(csv|xlsx?|pdf|zip|exe|docx?|pptx?|png|jpe?g)(\?|$))/i;

        function showBar() { bar.classList.add('on'); }
        function hideAll() { pending = 0; clearTimeout(barTimer); clearTimeout(pageTimer); clearTimeout(failTimer); barTimer = pageTimer = failTimer = null; bar.classList.remove('on'); page.classList.remove('on'); }
        // pengaman: apa pun yang terjadi, loading padam sendiri
        function failsafe(ms) { clearTimeout(failTimer); failTimer = setTimeout(hideAll, ms); }

        function startBar() { pending++; if (!barTimer) barTimer = setTimeout(showBar, 150); }
        function stopBar() { pending = Math.max(0, pending - 1); if (pending === 0) { clearTimeout(barTimer); barTimer = null; if (!pageTimer) bar.classList.remove('on'); } }

        function isDownloadHref(href) { try { var u = new URL(href, location.href); return DOWNLOAD.test(u.pathname + u.search); } catch (e) { return true; } }

        // klik tautan internal -> perpindahan halaman
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href]');
            if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
            var raw = a.getAttribute('href') || '';
            if (a.target === '_blank' || a.hasAttribute('download') || raw.charAt(0) === '#' || /^(javascript|mailto|tel|blob|data):/i.test(raw)) return;
            if (a.hasAttribute('wire:click') || a.hasAttribute('x-on:click') || a.hasAttribute('@click') || a.hasAttribute('wire:navigate')) return;
            try {
                var u = new URL(a.href, location.href);
                if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search)) return;
            } catch (x) { return; }
            if (isDownloadHref(a.href)) return;
            startBar();
            clearTimeout(pageTimer); pageTimer = setTimeout(function () { page.classList.add('on'); }, 350);
            failsafe(15000);
        }, true);

        // pindah halaman dengan cara lain (formulir biasa, tombol Back browser): hanya bilah tipis, padam otomatis 5 detik
        // (unduhan berkas juga memicu beforeunload, tetapi halaman tidak berpindah dan tidak ada kejadian lanjutan)
        window.addEventListener('beforeunload', function () { if (!pending) { startBar(); failsafe(5000); } });
        window.addEventListener('pageshow', hideAll);
        window.addEventListener('pagehide', function () { clearTimeout(failTimer); });
        // kembali ke tab setelah unduhan/dialog: pastikan tidak ada loading tersisa
        document.addEventListener('visibilitychange', function () { if (!document.hidden && !pageTimer) hideAll(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hideAll(); });
        page.addEventListener('click', hideAll);

        // permintaan Livewire (filter, cari, urut, aksi, pagination). Unduhan dari aksi Livewire selesai bersama responsnya.
        document.addEventListener('livewire:init', function () {
            Livewire.hook('commit', function (ctx) {
                startBar();
                var done = false, end = function () { if (!done) { done = true; stopBar(); } };
                ctx.respond(end); ctx.fail(end);
                setTimeout(end, 60000);
            });
        });
    })();
</script>
