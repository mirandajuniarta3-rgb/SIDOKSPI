<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['dokumen', 'surat_keputusan'] as $name) {
            if (DB::table($name)->whereNotIn('status', ['draft', 'final', 'aktif', 'arsip'])->exists()) {
                throw new RuntimeException('Status tidak dikenal pada '.$name.'. Periksa data sebelum migrasi.');
            }
        }
        foreach (['dokumen', 'surat_keputusan'] as $name) {
            DB::table($name)->whereIn('status', ['draft', 'final'])->update(['status' => 'aktif']);
            Schema::table($name, function (Blueprint $table) {
                $table->string('status', 15)->default('aktif')->change();
            });
        }
        if (!Schema::hasColumn('surat_keputusan', 'archived_at')) {
            Schema::table('surat_keputusan', function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Status draft dan final sudah digabungkan; pulihkan backup untuk rollback.');
    }
};
