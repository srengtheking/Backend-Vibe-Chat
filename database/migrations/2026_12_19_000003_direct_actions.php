<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('direct_messages', function ($t) {
            $t->softDeletes();
            $t->timestamp('pinned_at')->nullable();
            $t->timestamp('edited_at')->nullable();
            $t->foreignId('reply_to_id')->nullable()->constrained('direct_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Forward-only migration. Preserve user data.');
    }
};
