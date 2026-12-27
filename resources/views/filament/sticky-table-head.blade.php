{{-- Judul halaman + toolbar tabel menempel di atas (lewat --akp-hd di CSS), dan baris judul kolom tetap terlihat
     saat daftar panjang di-scroll: isi tabel diberi tinggi maksimum sehingga ia yang bergulir, bukan halaman.
     Tingginya dihitung dari sisa layar setelah topbar, judul, dan toolbar menempel, jadi baris judul kolom
     dan pagination selalu kebagian layar.

     Tabel di dalam modal atau widget dilewati: memberi kotak scroll sendiri di sana justru menyulitkan.
     Di layar sempit tabel dibiarkan apa adanya, karena di sana barisnya ditumpuk tanpa judul kolom. --}}
<script>
(function () {
    var MIN = 288, GAP = 16, BREAKPOINT = 768;

    /** Tinggi judul halaman dipakai CSS untuk menempelkan toolbar tabel tepat di bawahnya. */
    function pageHeader() {
        var h = document.querySelector('.fi-header');
        document.documentElement.style.setProperty('--akp-hd', (h ? h.offsetHeight : 0) + 'px');
    }

    /** Tinggi elemen, dihitung hanya bila ia memang menempel di atas layar. */
    function stuckHeight(el) {
        return el && getComputedStyle(el).position === 'sticky' ? el.offsetHeight : 0;
    }

    /**
     * Sisa layar untuk isi tabel saat halaman sudah ter-scroll dan topbar, judul, serta toolbar menempel di atas.
     * Dihitung dari tinggi elemen yang menempel itu, bukan dari posisi tabel, supaya angkanya tetap sama
     * pada posisi scroll mana pun — tabel yang pangkalnya jauh ke bawah pun tetap kebagian.
     */
    function roomFor(box) {
        var frame = box.closest('.fi-ta-ctn');
        var chrome = stuckHeight(document.querySelector('.fi-topbar'))
            + stuckHeight(document.querySelector('.fi-page-header-main-ctn > .fi-header'))
            + stuckHeight(frame ? frame.querySelector('.fi-ta-header-ctn') : null);
        var pagination = box.parentElement ? box.parentElement.querySelector(':scope > .fi-pagination') : null;

        return window.innerHeight - chrome - (pagination ? pagination.offsetHeight : 0) - GAP;
    }

    function fit() {
        pageHeader();

        var narrow = window.innerWidth < BREAKPOINT;
        document.querySelectorAll('.fi-ta-content-ctn').forEach(function (box) {
            var room = (narrow || box.closest('.fi-modal') || box.closest('.fi-wi')) ? 0 : roomFor(box);
            var value = room >= MIN ? Math.floor(room) + 'px' : '';
            // dibandingkan dulu: ResizeObserver di bawah ikut terpicu oleh perubahan ini sendiri
            if (box.style.maxHeight !== value) {
                box.style.maxHeight = value;
            }
        });
    }

    ['DOMContentLoaded', 'load', 'resize', 'livewire:navigated'].forEach(function (e) {
        window.addEventListener(e, fit);
    });
    if (window.ResizeObserver) {
        new ResizeObserver(fit).observe(document.body);
    }
    fit();
})()
</script>
