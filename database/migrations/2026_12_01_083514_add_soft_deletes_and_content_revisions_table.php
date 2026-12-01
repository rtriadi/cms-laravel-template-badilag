<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->softDeletes();
            $table->index('deleted_at', 'posts_deleted_at_idx');
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->softDeletes();
            $table->index('deleted_at', 'pages_deleted_at_idx');
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->softDeletes();
            $table->index('deleted_at', 'documents_deleted_at_idx');
        });

        Schema::create('content_revisions', function (Blueprint $table): void {
            $table->id();
            $table->morphs('revisionable');
            $table->string('title');
            $table->string('slug')->nullable();
            $table->json('snapshot');
            $table->string('note', 160)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['revisionable_type', 'revisionable_id', 'id'], 'content_revisions_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_revisions');

        Schema::table('documents', function (Blueprint $table): void {
            $table->dropIndex('documents_deleted_at_idx');
            $table->dropSoftDeletes();
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropIndex('pages_deleted_at_idx');
            $table->dropSoftDeletes();
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex('posts_deleted_at_idx');
            $table->dropSoftDeletes();
        });
    }
};
