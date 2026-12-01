<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('satker_settings', function (Blueprint $table): void {
            $table->string('cctv_stream_url', 500)->nullable()->after('cctv_aco_label');
            $table->boolean('cctv_aco_embeddable')->default(false)->after('cctv_stream_url');
            $table->string('sipeta_base_url', 500)->nullable()->after('portal_logos');
            $table->timestamp('sipeta_last_synced_at')->nullable()->after('sipeta_base_url');
        });
    }

    public function down(): void
    {
        Schema::table('satker_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'cctv_stream_url',
                'cctv_aco_embeddable',
                'sipeta_base_url',
                'sipeta_last_synced_at',
            ]);
        });
    }
};
