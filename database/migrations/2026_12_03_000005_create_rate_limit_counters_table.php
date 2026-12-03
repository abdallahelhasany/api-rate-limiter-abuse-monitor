<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_limit_counters', function (Blueprint $table) {
            $table->id();
            $table->string('identity_type', 16);
            $table->string('identity_id', 64);
            $table->string('group_key', 32);
            $table->timestamp('window_start');
            $table->unsignedInteger('hits')->default(0);

            $table->unique(['identity_type', 'identity_id', 'group_key', 'window_start'], 'rate_limit_counters_bucket_unique');
            $table->index('window_start');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_limit_counters');
    }
};
