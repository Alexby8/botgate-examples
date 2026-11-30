<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('broadcast_subscribers', function (Blueprint $t): void {
            $t->id();
            $t->string('bot_id');
            $t->bigInteger('chat_id');
            $t->boolean('active')->default(false);
            $t->boolean('reachable')->default(true);
            $t->timestamp('consented_at')->nullable();
            $t->unique(['bot_id', 'chat_id']);
        });
        Schema::create('broadcast_campaigns', function (Blueprint $t): void {
            $t->id();
            $t->string('bot_id');
            $t->text('text');
            $t->string('status')->default('draft');
        });
        Schema::create('broadcast_deliveries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('campaign_id')->constrained('broadcast_campaigns');
            $t->foreignId('subscriber_id')->constrained('broadcast_subscribers');
            $t->string('status')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('started_at')->nullable();
            $t->bigInteger('message_id')->nullable();
            $t->string('last_error')->nullable();
            $t->unique(['campaign_id', 'subscriber_id']);
            $t->index(['status', 'available_at']);
        });
        Schema::create('broadcast_limits', function (Blueprint $t): void {
            $t->string('bot_id')->primary();
            $t->timestamp('next_send_at');
        });
        Schema::create('broadcast_updates', function (Blueprint $t): void {
            $t->string('bot_id');
            $t->unsignedBigInteger('update_id');
            $t->primary(['bot_id','update_id']);
        });
    }

    public function down(): void
    {
        foreach (['broadcast_updates','broadcast_deliveries','broadcast_limits','broadcast_campaigns','broadcast_subscribers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
