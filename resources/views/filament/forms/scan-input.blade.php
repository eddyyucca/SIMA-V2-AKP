<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    {{-- Kolom kode + pemindai kamera dengan kotak pratinjau realtime (kelas .sq-* didefinisikan oleh <x-scanner>) --}}
    <div class="sq" wire:ignore x-data="{
        state: $wire.$entangle(@js($getStatePath())),
        on: false, busy: false, err: '', hit: false,
        scanner: null, cams: [], idx: -1,
        get canSwitch() { return this.cams.length > 1 && this.on; },
        boxId: 'sq-' + Math.random().toString(36).slice(2),

        async init() {
            this.$refs.view.id = this.boxId;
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
                await this.scanner.start(pick, { fps: 10, qrbox: { width: 250, height: 150 }, aspectRatio: 1.3333 },
                    async (t) => { this.state = t; this.flash(); await this.stop(); }, () => {});
                this.on = true;
                // label kamera baru terbaca setelah izin diberikan, jadi daftarnya disegarkan
                try { this.cams = await Html5Qrcode.getCameras(); } catch (e) {}
            } catch (e) {
                console.error(e);
                this.scanner = null;
                this.err = 'Kamera tidak bisa dibuka (' + ((e && e.message) || e) + '). Perlu HTTPS dan izin kamera di browser. Anda tetap bisa mengetik kodenya.';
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

        <div style="display:flex;gap:8px;align-items:stretch;min-width:0">
            <input type="text" x-model="state" aria-label="{{ $getLabel() ?: 'Kode atau nomor seri' }}" autocomplete="off" spellcheck="false"
                   style="flex:1 1 0;min-width:0;border:1px solid #d1d5db;border-radius:10px;padding:6px 10px;background:transparent;color:inherit" />
            <button type="button" class="sq-btn" :class="on ? 'sq-btn-off' : 'sq-btn-main'" x-on:click="toggle()" :disabled="busy"
                    style="flex:none;padding:6px 14px;white-space:nowrap" x-text="on ? 'Stop' : 'Scan'"></button>
        </div>

        {{-- kotak pratinjau hanya dibuka saat dipakai, supaya form tidak ramai --}}
        <div x-show="on || busy" x-cloak style="margin-top:10px">
            <div class="sq-stage">
                <div class="sq-view" x-ref="view"></div>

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
                <button type="button" class="sq-btn sq-btn-alt" x-on:click="swap()" x-show="canSwitch" :disabled="busy">Ganti kamera</button>
            </div>
        </div>

        <p class="sq-err" x-show="err" x-text="err"></p>
    </div>
</x-dynamic-component>
