<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('reply_to_id')
                ->nullable()
                ->after('group_chat_id')
                ->constrained('chat_messages')
                ->nullOnDelete();
            $table->timestamp('pinned_at')->nullable()->after('media_type');
            $table->timestamp('edited_at')->nullable()->after('pinned_at');
            $table->uuid('client_id')->nullable()->unique()->after('id');
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign(['reply_to_id']);
            $table->dropUnique(['client_id']);
            $table->dropSoftDeletes();
            $table->dropColumn(['reply_to_id', 'pinned_at', 'edited_at', 'client_id']);
        });
    }
};
