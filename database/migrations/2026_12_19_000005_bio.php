<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', fn ($t) => $t->string('bio', 200)->nullable());
    }

    public function down(): void
    {
        throw new LogicException('Forward-only migration. Preserve user data.');
    }
};
