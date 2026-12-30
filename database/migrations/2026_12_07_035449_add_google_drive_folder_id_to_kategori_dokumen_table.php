<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kategori_dokumen', function (Blueprint $table) {
            $table->string('google_drive_folder_id', 255)
                ->nullable()
                ->unique()
                ->after('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('kategori_dokumen', function (Blueprint $table) {
            $table->dropUnique(['google_drive_folder_id']);
            $table->dropColumn('google_drive_folder_id');
        });
    }
};
