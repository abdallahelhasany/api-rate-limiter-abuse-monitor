<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abuse_flags', function (Blueprint $table) {
            $table->id();
            $table->string('identity_type', 16);
            $table->string('identity_id', 64);
            $table->string('type', 24);
            $table->string('severity', 12)->default('medium');
            $table->text('message');
            $table->unsignedInteger('observed');
            $table->decimal('baseline', 10, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('detected_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['identity_type', 'identity_id', 'detected_at'], 'abuse_flags_identity_time_index');
            $table->index(['detected_at', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abuse_flags');
    }
};
