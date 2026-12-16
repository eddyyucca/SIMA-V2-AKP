{{-- Panel dropdown (filter, pilih kolom, menu) yang lebih tinggi dari sisa layar: tingginya dibatasi sampai tepi bawah layar dan isinya di-scroll,
     supaya baris bawah dan tombol tidak terpotong. Dihitung ulang tiap panel dibuka, layar diubah ukurannya, atau halaman di-scroll. --}}
<script>
(function () {
    var GAP = 16, MIN = 140, queued = false;
    function fit() {
        queued = false;
        document.querySelectorAll('.fi-dropdown-panel').forEach(function (p) {
            var r = p.getBoundingClientRect();
            if (!r.width || !r.height) return;
            var avail = Math.max(MIN, window.innerHeight - r.top - GAP);
            if (p.scrollHeight > avail + 1) {
                var v = Math.round(avail) + 'px';
                if (p.style.maxHeight !== v) p.style.maxHeight = v;
                if (p.style.overflowY !== 'auto') p.style.overflowY = 'auto';
                p.style.overscrollBehavior = 'contain';
            } else if (p.style.maxHeight) {
                p.style.maxHeight = ''; p.style.overflowY = '';
            }
        });
    }
    function queue() { if (!queued) { queued = true; setTimeout(fit, 60); } }
    new MutationObserver(queue).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class', 'hidden', 'aria-expanded'] });
    window.addEventListener('resize', queue);
    window.addEventListener('scroll', queue, true);
})();
</script>
