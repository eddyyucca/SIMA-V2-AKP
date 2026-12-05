{{-- Tombol "Kembali" berbentuk ikon di bilah atas (gaya HRIS): ke halaman sebelumnya bila datang dari aplikasi ini, kalau tidak ke Dashboard. --}}
@unless (request()->routeIs('filament.admin.pages.dashboard'))
    <a href="{{ \Filament\Facades\Filament::getUrl() }}" class="akp-back {{ ($mobile ?? false) ? 'akp-back-sm' : 'akp-back-lg' }}" data-back title="Kembali" aria-label="Kembali">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
    </a>
    <style>
        /* bilah atas panel: .fi-topbar-start (tempat logo) hanya tampil di layar lebar, jadi layar kecil memakai salinan di awal bilah */
        .fi-topbar .akp-back { align-self: center; margin-block: 0; margin-inline: .25rem .5rem; }
        .akp-back.akp-back-sm { display: none; }
        @media (max-width: 1023px) { .fi-topbar .akp-back.akp-back-sm { display: inline-flex; } }
        .akp-back { display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; flex-shrink: 0; border-radius: 10px;
            border: 1px solid rgba(128,128,128,.35); background: transparent; color: inherit; cursor: pointer; text-decoration: none; padding: 0; transition: background .15s, border-color .15s; }
        .akp-back:hover { background: rgba(128,128,128,.14); border-color: rgba(128,128,128,.55); }
    </style>
    <script>
        if (!window.akpBackInit) {
            window.akpBackInit = true;
            document.addEventListener('click', function (e) {
                var b = e.target.closest && e.target.closest('[data-back]');
                if (!b || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
                try {
                    var ref = document.referrer ? new URL(document.referrer) : null;
                    if (ref && ref.origin === location.origin && ref.href !== location.href && history.length > 1) { e.preventDefault(); history.back(); }
                } catch (err) { /* href ke beranda tetap berjalan */ }
            });
        }
    </script>
@endunless
