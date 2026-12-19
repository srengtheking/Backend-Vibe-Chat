<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comment_likes', function ($t) {
            $t->foreignId('comment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('guest_id')->constrained()->cascadeOnDelete();
            $t->primary(['comment_id', 'guest_id']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Forward-only migration. Preserve user data.');
    }
};
