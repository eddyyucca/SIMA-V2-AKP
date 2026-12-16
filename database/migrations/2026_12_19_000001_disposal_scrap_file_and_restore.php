<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan Scrap: file pengajuan diunggah sendiri (nama aslinya disimpan), dan keadaan aset sebelum disetujui dicatat
 * supaya pengajuan yang salah input bisa dihapus dan aset dikembalikan ke keadaan semula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disposals', function (Blueprint $t) {
            $t->string('document_name')->nullable()->after('ba_pdf_path');
            $t->string('prev_status', 20)->nullable();
            $t->foreignId('prev_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->date('prev_retired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('disposals', function (Blueprint $t) {
            $t->dropConstrainedForeignId('prev_employee_id');
            $t->dropColumn(['document_name', 'prev_status', 'prev_retired_at']);
        });
    }
};
