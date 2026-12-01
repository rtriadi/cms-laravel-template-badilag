<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->string('external_source', 40)->nullable()->after('external_url');
            $table->string('external_id', 160)->nullable()->after('external_source');
            $table->unique(['external_source', 'external_id'], 'documents_external_source_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropUnique('documents_external_source_id_unique');
            $table->dropColumn(['external_source', 'external_id']);
        });
    }
};
