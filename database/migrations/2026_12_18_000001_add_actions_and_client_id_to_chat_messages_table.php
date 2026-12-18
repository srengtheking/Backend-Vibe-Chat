<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Disable wrapping DDL in a single transaction so Neon/PgBouncer
     * pooler does not abort subsequent statements with SQLSTATE[25P02].
     */
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('chat_messages', 'client_id')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->uuid('client_id')->nullable();
            });
        }

        if (!Schema::hasColumn('chat_messages', 'reply_to_id')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->unsignedBigInteger('reply_to_id')->nullable();
            });
        }

        if (!Schema::hasColumn('chat_messages', 'pinned_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->timestamp('pinned_at')->nullable();
            });
        }

        if (!Schema::hasColumn('chat_messages', 'edited_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable();
            });
        }

        if (!Schema::hasColumn('chat_messages', 'deleted_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        // Add unique index on client_id if not already present
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS chat_messages_client_id_unique ON chat_messages (client_id)');
            DB::statement('DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = \'chat_messages_reply_to_id_foreign\') THEN ALTER TABLE chat_messages ADD CONSTRAINT chat_messages_reply_to_id_foreign FOREIGN KEY (reply_to_id) REFERENCES chat_messages (id) ON DELETE SET NULL; END IF; END $$;');
        } else {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->unique('client_id');
                $table->foreign('reply_to_id')->references('id')->on('chat_messages')->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE chat_messages DROP CONSTRAINT IF EXISTS chat_messages_reply_to_id_foreign');
            DB::statement('DROP INDEX IF EXISTS chat_messages_client_id_unique');
        } else {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropForeign(['reply_to_id']);
                $table->dropUnique(['client_id']);
            });
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $cols = array_filter(
                ['reply_to_id', 'pinned_at', 'edited_at', 'client_id', 'deleted_at'],
                fn ($c) => Schema::hasColumn('chat_messages', $c)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
