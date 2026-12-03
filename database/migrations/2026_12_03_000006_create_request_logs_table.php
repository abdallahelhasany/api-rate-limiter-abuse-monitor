<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('identity_type', 16);
            $table->string('identity_id', 64);
            $table->foreignId('api_key_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_key', 32);
            $table->string('method', 10);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status_code');
            $table->unsignedInteger('rate_limit');
            $table->unsignedInteger('rate_remaining');
            $table->boolean('blocked')->default(false);
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['identity_type', 'identity_id', 'created_at'], 'request_logs_identity_time_index');
            $table->index(['created_at', 'blocked'], 'request_logs_time_blocked_index');
            $table->index('group_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_logs');
    }
};
