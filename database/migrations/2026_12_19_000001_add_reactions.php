<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        Schema::table('likes', fn ($t) => $t->string('reaction')->default('Like'));
        Schema::table('posts', fn ($t) => $t->boolean('anonymous')->default(false));
        Schema::create('post_reports', function ($t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('guest_id')->constrained()->cascadeOnDelete();
            $t->unique(['post_id', 'guest_id']);
            $t->timestamps();
        });

    }

    public function down(): void
    {
        throw new LogicException('Forward-only migration. Preserve user data.');
    }
};
