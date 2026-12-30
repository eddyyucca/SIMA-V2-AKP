{{-- Panel dropdown (filter, pilih kolom, menu) yang lebih tinggi dari layar: tingginya dibatasi dan isinya di-scroll,
     supaya baris bawah dan tombol tidak terpotong. Dihitung ulang tiap panel dibuka, layar diubah ukurannya, atau halaman di-scroll.

     Batas tinggi SELALU dihitung dari pemicunya (tombol/field), tidak pernah dari posisi panel itu sendiri: Filament memposisikan
     panel dengan Floating UI berdasarkan tingginya, jadi mengukur panel lalu mengubah tingginya membuat keduanya saling mengejar
     — panelnya bisa melompat naik terus sampai keluar layar dan terlihat seperti tertutup sendiri.

     Kotak pilihan (select) diurus terpisah oleh place(): Filament menempatkan daftarnya di dalam area yang di-scroll, sehingga di
     modal yang pendek daftarnya terpotong atau menutupi judul dan isiannya. Di sini daftar itu dilepas dari area scroll
     (position: fixed, lihat akp-theme.css) dan selalu ditempel tepat di bawah isiannya, atau di atasnya bila ruang di bawah kurang. --}}
<script>
(function () {
    var GAP = 16, MIN = 140, MAX_RATIO = .66, queued = false;

    /** Pemicu panel: tombol select, atau tombol/elemen pembuka dropdown biasa. */
    function triggerOf(p) {
        var prev = p.previousElementSibling;
        if (prev && (prev.tagName === 'BUTTON' || prev.getAttribute('role') === 'combobox' || prev.classList.contains('fi-dropdown-trigger'))) return prev;
        var box = p.closest('.fi-select-input-ctn, .fi-dropdown');
        return box ? box.querySelector(':scope > button, :scope > [role=combobox], :scope > .fi-dropdown-trigger') : null;
    }

    /** Ruang terbesar yang tersedia di atas atau di bawah pemicu; angkanya tidak berubah saat tinggi panel berubah. */
    function roomFor(p) {
        var t = triggerOf(p);
        if (! t) return Math.max(MIN, window.innerHeight - p.getBoundingClientRect().top - GAP);
        var r = t.getBoundingClientRect();
        return Math.max(MIN, Math.min(Math.max(window.innerHeight - r.bottom - GAP, r.top - GAP), Math.round(window.innerHeight * MAX_RATIO)));
    }

    function fit() {
        queued = false;
        document.querySelectorAll('.fi-dropdown-panel').forEach(function (p) {
            if (p.closest('.fi-select-input')) return;
            var r = p.getBoundingClientRect();
            if (!r.width || !r.height) return;
            var avail = roomFor(p);
            // scrollHeight tetap melaporkan tinggi isi sebenarnya walau maxHeight sudah terpasang, jadi aman dibandingkan berulang
            if (p.scrollHeight > avail + 1) {
                var v = Math.round(avail) + 'px';
                if (p.style.maxHeight !== v) p.style.maxHeight = v;
                if (p.style.overflowY !== 'auto') p.style.overflowY = 'auto';
                if (p.style.overscrollBehavior !== 'contain') p.style.overscrollBehavior = 'contain';
            } else if (p.style.maxHeight) {
                p.style.maxHeight = ''; p.style.overflowY = ''; p.style.overscrollBehavior = '';
            }
        });
    }

    var SELECT_MAX = 320, SELECT_MIN = 120, OFFSET = 4, EDGE = 8;

    /** Tulis hanya bila berubah: penulisan ikut memicu MutationObserver di bawah. */
    function put(p, name, value) {
        if (p.style.getPropertyValue(name) !== value) p.style.setProperty(name, value);
    }

    /** Isian masih terlihat di dalam semua area scroll yang memuatnya (modal, panel filter)? */
    function isOnScreen(field, r) {
        for (var el = field.parentElement; el && el !== document.body; el = el.parentElement) {
            if (! /auto|scroll|hidden|clip/.test(getComputedStyle(el).overflowY)) continue;
            var box = el.getBoundingClientRect();
            if (box.height && (r.bottom <= box.top + 1 || r.top >= box.bottom - 1)) return false;
        }
        return true;
    }

    /** Tempelkan daftar pilihan ke isiannya. */
    function place(p) {
        var button = p.parentElement ? p.parentElement.querySelector('.fi-select-input-btn') : null;
        if (! button) return;
        var field = button.closest('.fi-input-wrp') || button, r = field.getBoundingClientRect();
        var view = window.visualViewport, top = view ? view.offsetTop : 0, bottom = top + (view ? view.height : window.innerHeight);
        // Di luar modal, bilah atas halaman menutupi apa pun yang lewat di bawahnya: jangan dihitung sebagai ruang kosong.
        var bar = button.closest('.fi-modal') ? null : document.querySelector('.fi-topbar');
        if (bar) top = Math.max(top, bar.getBoundingClientRect().bottom);
        var below = bottom - r.bottom - OFFSET - EDGE, above = r.top - top - OFFSET - EDGE;
        // Daftar yang bisa dicari dianggap selalu setinggi batas, supaya arahnya tidak berpindah saat hasil pencarian menyusut.
        var need = p.querySelector('.fi-select-input-search-ctn') ? SELECT_MAX : Math.min(SELECT_MAX, p.scrollHeight + 2);
        var up = below < need && above > below;
        var width = Math.min(r.width, window.innerWidth - EDGE * 2);
        var left = Math.max(EDGE, Math.min(r.left, window.innerWidth - EDGE - width));
        var height = document.documentElement.clientHeight;

        put(p, '--sel-width', Math.round(width) + 'px');
        put(p, '--sel-max', Math.round(Math.max(SELECT_MIN, Math.min(SELECT_MAX, up ? above : below))) + 'px');
        put(p, '--sel-visibility', isOnScreen(field, r) ? '1' : '0');

        // Induk yang memakai transform / filter menggeser acuan position: fixed; selisihnya diukur sekali lalu diingat.
        for (var i = 0; i < 2; i++) {
            var dx = p._selDx || 0, dy = p._selDy || 0;
            put(p, '--sel-left', Math.round(left + dx) + 'px');
            put(p, '--sel-top', up ? 'auto' : Math.round(r.bottom + OFFSET + dy) + 'px');
            put(p, '--sel-bottom', up ? Math.round(height - r.top + OFFSET - dy) + 'px' : 'auto');
            var now = p.getBoundingClientRect(), ex = left - now.left, ey = up ? r.top - OFFSET - now.bottom : r.bottom + OFFSET - now.top;
            if (Math.abs(ex) < 2 && Math.abs(ey) < 2) break;
            p._selDx = dx + ex; p._selDy = dy + ey;
        }
    }
    function placeAll() {
        document.querySelectorAll('.fi-select-input .fi-select-input-btn[aria-expanded=true]').forEach(function (b) {
            var p = b.parentElement.querySelector('.fi-dropdown-panel');
            if (p && p.style.display !== 'none') place(p);
        });
    }

    // Daftar pilihan ditempatkan saat itu juga (sebelum layar digambar) supaya tidak terlihat melompat; panel lain cukup menyusul.
    function queue() { placeAll(); if (!queued) { queued = true; setTimeout(fit, 60); } }
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', placeAll);
        window.visualViewport.addEventListener('scroll', placeAll);
    }
    new MutationObserver(queue).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class', 'hidden', 'aria-expanded'] });
    window.addEventListener('resize', queue);
    window.addEventListener('scroll', queue, true);
})();
</script>
