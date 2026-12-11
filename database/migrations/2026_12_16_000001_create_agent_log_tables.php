<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SIMA Asset Agent v11: riwayat (log) di samping laporan terkini asset_heartbeats (tetap satu baris per aset).
 *  - asset_metric_logs   : tiap heartbeat = satu baris (CPU/RAM/disk), disimpan 14 hari lalu dipangkas
 *  - asset_metric_hourly : ringkasan per jam (rata-rata/maksimum), disimpan 1 tahun
 *  - asset_agent_events  : jejak siklus agent (terpasang, diperbarui, di-uninstall, jeda laporan)
 *  - asset_anomaly_logs  : anomali dengan waktu mulai dan selesai
 * Hanya menambah tabel; tidak ada data yang dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_metric_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->timestamp('reported_at');
            $table->unsignedSmallInteger('samples')->default(1);
            $table->unsignedTinyInteger('cpu_avg')->nullable();
            $table->unsignedTinyInteger('cpu_max')->nullable();
            $table->unsignedTinyInteger('ram_avg')->nullable();
            $table->unsignedTinyInteger('ram_max')->nullable();
            $table->unsignedTinyInteger('disk_used_percent')->nullable();
            $table->unsignedSmallInteger('agent_version')->nullable();
            $table->json('top_processes')->nullable();
            $table->index(['asset_id', 'reported_at']);
            $table->index('reported_at');
        });

        Schema::create('asset_metric_hourly', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->timestamp('hour');
            $table->unsignedSmallInteger('samples')->default(0);
            $table->unsignedTinyInteger('cpu_avg')->nullable();
            $table->unsignedTinyInteger('cpu_max')->nullable();
            $table->unsignedTinyInteger('ram_avg')->nullable();
            $table->unsignedTinyInteger('ram_max')->nullable();
            $table->unsignedTinyInteger('disk_used_percent')->nullable();
            $table->unique(['asset_id', 'hour']);
            $table->index('hour');
        });

        Schema::create('asset_agent_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);          // installed, updated, uninstalled, heartbeat_gap
            $table->string('source', 16);        // agent | server
            $table->timestamp('occurred_at');
            $table->json('details')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['asset_id', 'occurred_at']);
            $table->index(['type', 'occurred_at']);
        });

        Schema::create('asset_anomaly_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('severity', 12);      // critical | warning | info
            $table->timestamp('detected_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->index(['asset_id', 'code', 'resolved_at']);
            $table->index(['resolved_at', 'severity']);
            $table->index('detected_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_anomaly_logs');
        Schema::dropIfExists('asset_agent_events');
        Schema::dropIfExists('asset_metric_hourly');
        Schema::dropIfExists('asset_metric_logs');
    }
};
