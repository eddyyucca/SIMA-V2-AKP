{{-- Pemindai QR/barcode dengan kotak pratinjau kamera realtime.
     Kotak selalu tampil: sebelum kamera dinyalakan berisi placeholder, setelah aktif berisi video langsung. --}}

<div class="sq" wire:ignore x-data="{
    on: false, busy: false, err: '', hit: false,
    scanner: null, cams: [], idx: -1,
    get canSwitch() { return this.cams.length > 1 && this.on; },
    boxId: 'sq-' + Math.random().toString(36).slice(2),

    async init() {
        this.$refs.view.id = this.boxId;
        // daftar kamera hanya bisa dibaca setelah izin diberikan; diabaikan bila gagal
        try { this.cams = await Html5Qrcode.getCameras(); } catch (e) { this.cams = []; }
    },

    async start() {
        if (this.busy || this.on) return;
        this.busy = true; this.err = '';
        try {
            this.scanner = this.scanner || new Html5Qrcode(this.boxId);
            // default selalu kamera belakang; deviceId hanya dipakai setelah tombol ganti kamera ditekan
                const pick = this.idx >= 0 && this.cams[this.idx]
                    ? { deviceId: { exact: this.cams[this.idx].id } }
                    : { facingMode: 'environment' };
            let last = '', t0 = 0;
            await this.scanner.start(pick, { fps: 10, qrbox: { width: 250, height: 250 }, aspectRatio: 1.3333 },
                (text) => {
                    const n = Date.now();
                    if (text === last && n - t0 < 3000) return;
                    last = text; t0 = n;
                    this.flash();
                    $wire.onScan(text);
                }, () => {});
            this.on = true;
            // label kamera baru terbaca setelah izin diberikan, jadi daftarnya disegarkan
                try { this.cams = await Html5Qrcode.getCameras(); } catch (e) {}
        } catch (e) {
            console.error(e);
            this.scanner = null;
            this.err = 'Kamera tidak bisa dibuka (' + ((e && e.message) || e) + '). Perlu HTTPS dan izin kamera di browser. Anda tetap bisa mengetik kodenya di kolom bawah.';
        } finally { this.busy = false; }
    },

    async stop() {
        if (!this.scanner || !this.on) return;
        this.busy = true;
        try { await this.scanner.stop(); } catch (e) { console.error(e); }
        this.on = false; this.busy = false;
    },

    async toggle() { this.on ? await this.stop() : await this.start(); },

    async swap() {
        if (!this.canSwitch) return;
        this.idx = this.idx < 0 ? 1 % this.cams.length : (this.idx + 1) % this.cams.length;
        await this.stop();
        await this.start();
    },

    flash() { this.hit = true; setTimeout(() => this.hit = false, 700); },
}" x-on:livewire:navigating.window="stop()">

    <div class="sq-stage">
        <div class="sq-view" x-ref="view"></div>

        {{-- placeholder sebelum kamera menyala --}}
        <div class="sq-idle" x-show="!on && !busy">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M3 8V5a2 2 0 0 1 2-2h3M16 3h3a2 2 0 0 1 2 2v3M21 16v3a2 2 0 0 1-2 2h-3M8 21H5a2 2 0 0 1-2-2v-3"/>
                <circle cx="12" cy="12" r="3.2"/>
            </svg>
            <span>Pratinjau kamera tampil di sini. Tekan <b>Buka kamera</b> untuk mulai memindai.</span>
        </div>

        {{-- bingkai sasaran saat kamera hidup --}}
        <template x-if="on">
            <div class="sq-reticle"><i></i><i></i><i></i><i></i><b></b></div>
        </template>
        <div class="sq-hint" x-show="on && !hit">Arahkan QR / barcode ke dalam bingkai</div>

        <div class="sq-spin" x-show="busy">Menyalakan kamera…</div>

        <div class="sq-ok" x-show="hit" x-cloak>
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            Kode terbaca
        </div>
    </div>

    <div class="sq-bar">
        <button type="button" class="sq-btn" :class="on ? 'sq-btn-off' : 'sq-btn-main'" x-on:click="toggle()" :disabled="busy"
                x-text="on ? 'Matikan kamera' : 'Buka kamera & scan'"></button>
        <button type="button" class="sq-btn sq-btn-alt" x-on:click="swap()" x-show="canSwitch" :disabled="busy">Ganti kamera</button>
    </div>

    <p class="sq-err" x-show="err" x-text="err"></p>
</div>
