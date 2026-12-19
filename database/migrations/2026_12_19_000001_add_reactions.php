<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        if (! Schema::hasColumn('likes', 'reaction')) {
            Schema::table('likes', fn ($t) => $t->string('reaction')->default('Like'));
        }
        if (! Schema::hasColumn('posts', 'anonymous')) {
            Schema::table('posts', fn ($t) => $t->boolean('anonymous')->default(false));
        }
        if (Schema::hasTable('post_reports')) {
            return;
        }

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
