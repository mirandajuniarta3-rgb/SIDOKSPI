<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumen', function (Blueprint $table) {
            $table->string('storage_provider', 20)
                ->default('local')
                ->after('path_file');

            $table->string('google_drive_file_id', 255)
                ->nullable()
                ->unique()
                ->after('storage_provider');

            $table->string('mime_type', 255)
                ->nullable()
                ->after('google_drive_file_id');

            $table->char('checksum_sha256', 64)
                ->nullable()
                ->after('mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('dokumen', function (Blueprint $table) {
            $table->dropUnique(['google_drive_file_id']);

            $table->dropColumn([
                'storage_provider',
                'google_drive_file_id',
                'mime_type',
                'checksum_sha256',
            ]);
        });
    }
};
