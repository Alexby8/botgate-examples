<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tenant_bots', function (Blueprint $t): void {
            $t->id();
            $t->string('tenant_id');
            $t->string('label');
            $t->string('public_key', 32)->unique();
            $t->string('telegram_bot_id')->unique();
            $t->text('token_ciphertext');
            $t->string('webhook_hash', 64)->nullable();
            $t->boolean('enabled')->default(false);
        });
        Schema::create('bot_inbox', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('bot_id')->constrained('tenant_bots');
            $t->bigInteger('update_id');
            $t->text('payload');
            $t->string('state')->default('pending');
            $t->unique(['bot_id','update_id']);
        });
        Schema::create('bot_chats', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('bot_id')->constrained('tenant_bots');
            $t->string('chat_id');
            $t->timestamp('last_seen_at');
            $t->unique(['bot_id','chat_id']);
        });
        Schema::create('bot_outbox', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('bot_id')->constrained('tenant_bots');
            $t->foreignId('inbox_id')->constrained('bot_inbox');
            $t->text('payload');
            $t->string('state')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable();
            $t->bigInteger('message_id')->nullable();
            $t->integer('error_code')->nullable();
            $t->unique(['bot_id','inbox_id']);
        });
    }
    public function down(): void
    {
        foreach (['bot_outbox','bot_chats','bot_inbox','tenant_bots'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
