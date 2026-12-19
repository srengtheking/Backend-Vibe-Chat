<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', fn ($t) => $t->json('preferences')->nullable());
        Schema::create('notifications', function ($t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('push_subscriptions', function ($t) {
            $t->id();
            $t->foreignId('guest_id')->constrained()->cascadeOnDelete();
            $t->string('fingerprint', 64)->unique();
            $t->text('subscription');
            $t->timestamp('visible_until')->nullable();
        });

    }

    public function down(): void
    {
        throw new LogicException('Forward-only migration. Preserve user data.');
    }
};
