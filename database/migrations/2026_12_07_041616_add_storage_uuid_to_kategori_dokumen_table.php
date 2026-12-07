<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kategori_dokumen', function (Blueprint $table) {
            $table->uuid('storage_uuid')
                ->nullable()
                ->after('parent_id');
        });

        DB::table('kategori_dokumen')
            ->whereNull('storage_uuid')
            ->select('id')
            ->chunkById(100, function ($kategori) {
                foreach ($kategori as $item) {
                    DB::table('kategori_dokumen')
                        ->where('id', $item->id)
                        ->update([
                            'storage_uuid' => (string) Str::uuid(),
                        ]);
                }
            });

        Schema::table('kategori_dokumen', function (Blueprint $table) {
            $table->uuid('storage_uuid')
                ->nullable(false)
                ->change();

            $table->unique('storage_uuid');
        });
    }

    public function down(): void
    {
        Schema::table('kategori_dokumen', function (Blueprint $table) {
            $table->dropUnique(['storage_uuid']);
            $table->dropColumn('storage_uuid');
        });
    }
};
