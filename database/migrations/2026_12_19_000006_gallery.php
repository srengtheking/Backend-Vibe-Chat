<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', fn ($t) => $t->json('gallery')->nullable());
    }

    public function down(): void
    {
        throw new LogicException('Forward-only migration. Preserve user data.');
    }
};
