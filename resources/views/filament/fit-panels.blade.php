{{-- Panel dropdown (filter, pilih kolom, menu, select) yang lebih tinggi dari layar: tingginya dibatasi dan isinya di-scroll,
     supaya baris bawah dan tombol tidak terpotong. Dihitung ulang tiap panel dibuka, layar diubah ukurannya, atau halaman di-scroll.

     Batas tinggi SELALU dihitung dari pemicunya (tombol/field), tidak pernah dari posisi panel itu sendiri: Filament memposisikan
     panel dengan Floating UI berdasarkan tingginya, jadi mengukur panel lalu mengubah tingginya membuat keduanya saling mengejar
     — di dalam modal panel select bisa melompat naik terus sampai keluar layar dan terlihat seperti tertutup sendiri. --}}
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
    function queue() { if (!queued) { queued = true; setTimeout(fit, 60); } }
    new MutationObserver(queue).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class', 'hidden', 'aria-expanded'] });
    window.addEventListener('resize', queue);
    window.addEventListener('scroll', queue, true);
})();
</script>
