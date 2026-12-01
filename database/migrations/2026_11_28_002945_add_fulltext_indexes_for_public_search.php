<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // Use ALGORITHM=COPY to avoid MySQL 8.0.29-8.0.32 InnoDB Bug #107611 when adding
        // FULLTEXT indexes (hidden FTS_DOC_ID) onto tables with prior ALGORITHM=INSTANT columns.
        $this->addFullTextIndexIfMissing('posts', 'posts_search_fulltext', ['title', 'excerpt', 'body']);
        $this->addFullTextIndexIfMissing('documents', 'documents_search_fulltext', ['title', 'status_label']);
        $this->addFullTextIndexIfMissing('pages', 'pages_search_fulltext', ['title', 'summary']);
    }

    public function down(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('posts', function (Blueprint $table): void {
            $table->dropFullText('posts_search_fulltext');
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->dropFullText('documents_search_fulltext');
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropFullText('pages_search_fulltext');
        });
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function addFullTextIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        $exists = DB::select('SHOW INDEX FROM `'.$table.'` WHERE Key_name = ?', [$indexName]);
        if ($exists !== []) {
            return;
        }

        $columnList = implode(', ', array_map(static fn (string $col): string => '`'.$col.'`', $columns));

        DB::statement("ALTER TABLE `{$table}` ADD FULLTEXT INDEX `{$indexName}` ({$columnList}), ALGORITHM=COPY");
    }
};
