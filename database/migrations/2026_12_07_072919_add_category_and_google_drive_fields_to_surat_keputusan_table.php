<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_keputusan', function (Blueprint $table) {
            $table->foreignId('kategori_id')
                ->after('id')
                ->constrained('kategori_dokumen')
                ->restrictOnDelete();

            $table->string('storage_provider', 30)
                ->default('local')
                ->after('path_file');

            $table->string('google_drive_file_id', 255)
                ->nullable()
                ->unique()
                ->after('storage_provider');

            $table->string('mime_type', 150)
                ->nullable()
                ->after('google_drive_file_id');

            $table->char('checksum_sha256', 64)
                ->nullable()
                ->after('mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('surat_keputusan', function (Blueprint $table) {
            $table->dropForeign(['kategori_id']);

            $table->dropUnique(['google_drive_file_id']);

            $table->dropColumn([
                'kategori_id',
                'storage_provider',
                'google_drive_file_id',
                'mime_type',
                'checksum_sha256',
            ]);
        });
    }
};
