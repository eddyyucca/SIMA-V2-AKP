<?php

/**
 * SIMA Asset Agent (custom SIMA): pengaturan kepatuhan dan rollout. Semua bisa diatur lewat environment (.env / Portainer).
 */
return [

    // Folder paket update agent (manifest.json + agent-N.zip). Lihat App\Services\AgentUpdateManifest.
    'updates_path' => base_path('agent-updates'),

    // Akun yang BOLEH menjadi administrator lokal di laptop (tanpa memperhatikan domain/komputer, huruf besar-kecil
    // diabaikan), dipisah koma. Anggota grup Administrators di luar daftar ini diperingatkan sebagai "pengguna harian
    // punya hak admin". Sesuaikan dengan akun admin IT yang Anda buat, mis. "Administrator,ITAdmin,Domain Admins".
    'admin_allowlist' => array_values(array_filter(array_map('trim', explode(',', (string) env('AGENT_ADMIN_ALLOWLIST', 'Administrator'))))),

    // Bila true, laptop yang penyimpanan USB-nya masih terbuka diberi peringatan. Biarkan false sampai kebijakan blokir USB
    // benar-benar diputuskan, supaya laporan tidak penuh peringatan untuk sesuatu yang belum diwajibkan.
    'require_usb_block' => filter_var(env('AGENT_REQUIRE_USB_BLOCK', false), FILTER_VALIDATE_BOOLEAN),

    // Nama kategori aset (tabel categories) yang dihitung sebagai "laptop" untuk dashboard pencapaian rollout agent.
    'laptop_categories' => array_values(array_filter(array_map('trim', explode(',', (string) env('AGENT_LAPTOP_CATEGORIES', 'LAPTOP'))))),

    // Perangkat dianggap "online sekarang" bila melapor dalam sekian menit terakhir (selaras MarkStaleAssetsOffline).
    'online_minutes' => 15,

    // --- Log & anomali (agent v11) ---
    // Tiap heartbeat disimpan sebagai titik riwayat CPU/RAM selama sekian hari; sesudahnya tinggal ringkasan per jam.
    'metric_raw_days' => (int) env('AGENT_METRIC_RAW_DAYS', 14),
    'metric_hourly_days' => (int) env('AGENT_METRIC_HOURLY_DAYS', 365),
    // Jeda laporan dalam satu sesi boot (tanpa restart) yang dicatat sebagai peristiwa, dalam jam.
    'gap_event_hours' => (int) env('AGENT_GAP_EVENT_HOURS', 6),
    // Nama proses penyedot CPU/RAM (hanya saat lonjakan) ikut disimpan. Matikan bila tidak dikehendaki.
    'store_top_processes' => filter_var(env('AGENT_STORE_TOP_PROCESSES', true), FILTER_VALIDATE_BOOLEAN),
    // Ambang anomali beban (persen). "Berkelanjutan" = semua titik dalam jendela menit di bawah ini.
    'anomaly' => [
        'window_minutes' => 35,
        'min_samples' => 5,
        'cpu_high' => 90, 'cpu_clear' => 80,
        'ram_high' => 95, 'ram_clear' => 90,
        'unusual_factor' => 2.5, 'unusual_floor' => 60,
    ],
    // Anomali kritis yang dikirim sebagai notifikasi (dan Telegram bila dikonfigurasi) saat pertama terbuka.
    'notify_anomalies' => ['agent_uninstalled'],
];
