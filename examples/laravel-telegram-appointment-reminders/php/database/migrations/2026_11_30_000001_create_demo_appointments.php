<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('demo_appointments', function (Blueprint $table): void {
            $table->string('ref', 40)->primary();
            $table->bigInteger('chat_id');
            $table->unsignedBigInteger('starts_at');
            $table->string('local_time', 32);
            $table->string('state', 16);
            $table->unsignedInteger('version');
        });
        Schema::create('demo_reminders', function (Blueprint $table): void {
            $table->id();
            $table->string('ref', 40);
            $table->foreign('ref')->references('ref')->on('demo_appointments');
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('due_at');
            $table->string('state', 16)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedBigInteger('message_id')->nullable();
            $table->unique(['ref', 'version']);
            $table->index(['state', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_reminders');
        Schema::dropIfExists('demo_appointments');
    }
};
