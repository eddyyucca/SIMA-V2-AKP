<?php

use App\Models\Category;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RAM / HDD / SSD dicatat sebagai aset sendiri yang bisa terpasang di laptop / PC (aset induk-anak). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $t) {
            $t->foreignId('parent_asset_id')->nullable()->after('employee_id')->constrained('assets')->nullOnDelete();
            $t->unsignedInteger('capacity_gb')->nullable()->after('serial_number');
            $t->timestamp('installed_at')->nullable()->after('parent_asset_id');
        });
        foreach (['RAM' => 'RAM', 'HDD' => 'Hard Disk (HDD)', 'SSD' => 'SSD'] as $prefix => $name) {
            if (! Category::withTrashed()->where('code_prefix', $prefix)->where('type', 'asset')->exists()) {
                Category::create(['name' => $name, 'type' => 'asset', 'code_prefix' => $prefix]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('parent_asset_id');
            $t->dropColumn(['capacity_gb', 'installed_at']);
        });
    }
};
