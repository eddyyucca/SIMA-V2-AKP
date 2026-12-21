<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    {{--
        Kotak tanda tangan ringkas (lebar maks. 420px, tinggi default 170px / 130px bila bertiga — mirip kolom tanda tangan di BAST).
        Kanvas digambar pada resolusi layar (devicePixelRatio) agar garis tajam, lalu hasilnya DIPOTONG pas ke coretan
        sebelum disimpan, sehingga di PDF tanda tangan mengisi kolomnya, bukan garis kecil di tengah kanvas lebar.
    --}}
    <div
        x-data="{
            state: $wire.$entangle(@js($getStatePath())),
            drawing: false, dirty: false, ctx: null, w: 0, h: @js($getPadHeight()), ratio: 1, box: null,
            init() {
                const c = this.$refs.c; this.ctx = c.getContext('2d');
                // Saat modal masih tersembunyi lebarnya 0: ukuran dihitung ulang begitu terlihat (ResizeObserver) dan sebelum menggambar.
                this.size();
                if (window.ResizeObserver) new ResizeObserver(() => this.size()).observe(this.$refs.wrap);
                const pos = e => { const b = c.getBoundingClientRect(); const t = e.touches ? e.touches[0] : e; return [t.clientX - b.left, t.clientY - b.top]; };
                const mark = (x, y) => {
                    const b = this.box || { x0: x, y0: y, x1: x, y1: y };
                    this.box = { x0: Math.min(b.x0, x), y0: Math.min(b.y0, y), x1: Math.max(b.x1, x), y1: Math.max(b.y1, y) };
                };
                const start = e => { e.preventDefault(); this.size(); this.drawing = true; const [x, y] = pos(e); this.ctx.beginPath(); this.ctx.moveTo(x, y); this.ctx.lineTo(x + 0.01, y); this.ctx.stroke(); mark(x, y); this.dirty = true; };
                const move = e => { if (!this.drawing) return; e.preventDefault(); const [x, y] = pos(e); this.ctx.lineTo(x, y); this.ctx.stroke(); mark(x, y); };
                const end = () => { if (!this.drawing) return; this.drawing = false; this.save(); };
                c.addEventListener('mousedown', start); c.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
                c.addEventListener('touchstart', start, { passive: false }); c.addEventListener('touchmove', move, { passive: false }); c.addEventListener('touchend', end);
                // form direset (mis. modal dibuka lagi): kanvas ikut dikosongkan
                this.$watch('state', v => { if (!v && this.dirty) this.clear(); });
            },
            pen() { const x = this.ctx; x.setTransform(this.ratio, 0, 0, this.ratio, 0, 0); x.lineWidth = 2.4; x.lineCap = 'round'; x.lineJoin = 'round'; x.strokeStyle = '#111'; },
            size() {
                // kanvas bisa dilepas lebih dulu (modal ditutup, penerima dikosongkan) sementara ResizeObserver masih memanggil
                if (! this.$refs.c || ! this.$refs.wrap) { return; }
                const c = this.$refs.c, w = Math.floor(this.$refs.wrap.clientWidth), r = Math.max(1, window.devicePixelRatio || 1);
                if (w <= 0 || (w === this.w && r === this.ratio)) return;
                const keep = this.dirty ? c.toDataURL('image/png') : null, oldW = this.w;
                this.w = w; this.ratio = r; c.width = Math.round(w * r); c.height = Math.round(this.h * r); this.pen();
                if (keep) { const im = new Image(); im.onload = () => { this.ctx.drawImage(im, 0, 0, oldW, this.h); this.pen(); }; im.src = keep; }
            },
            save() {
                if (!this.dirty || !this.box) return;
                // potong ke kotak coretan + sedikit ruang
                const r = this.ratio, pad = 6, c = this.$refs.c;
                const x = Math.max(0, this.box.x0 - pad), y = Math.max(0, this.box.y0 - pad);
                const w = Math.min(this.w, this.box.x1 + pad) - x, h = Math.min(this.h, this.box.y1 + pad) - y;
                const out = document.createElement('canvas'); out.width = Math.max(1, Math.round(w * r)); out.height = Math.max(1, Math.round(h * r));
                out.getContext('2d').drawImage(c, Math.round(x * r), Math.round(y * r), out.width, out.height, 0, 0, out.width, out.height);
                this.state = out.toDataURL('image/png');
            },
            clear() { this.ctx.setTransform(1, 0, 0, 1, 0, 0); this.ctx.clearRect(0, 0, this.$refs.c.width, this.$refs.c.height); this.pen(); this.state = null; this.dirty = false; this.box = null; }
        }"
        wire:ignore
        style="max-width:420px"
    >
        <div x-ref="wrap" style="position:relative;border:1px dashed #9ca3af;border-radius:10px;background:#fff;touch-action:none">
            <canvas x-ref="c" style="display:block;width:100%;height:{{ $getPadHeight() }}px;cursor:crosshair"></canvas>
            <div x-show="!dirty" style="position:absolute;left:14px;right:14px;bottom:30px;border-bottom:1px solid #e5e7eb;pointer-events:none"></div>
            <span x-show="!dirty" style="position:absolute;left:0;right:0;bottom:9px;text-align:center;font-size:12px;color:#9ca3af;pointer-events:none">Tanda tangan di sini</span>
        </div>
        <button type="button" x-on:click="clear()" x-show="dirty" class="fi-link text-sm" style="margin-top:4px;color:#1f78b0">Hapus tanda tangan</button>
    </div>
</x-dynamic-component>
