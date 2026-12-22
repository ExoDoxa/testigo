<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('secret');
            $table->json('rules');
            // Null means the built-in simulated store.
            $table->string('destination_url')->nullable();
            $table->timestamps();
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->string('external_id')->nullable();
            $table->string('type')->nullable();
            $table->longText('payload');
            $table->string('status');
            $table->string('diagnosis')->nullable();
            $table->json('details')->nullable();
            $table->json('ai_explanation')->nullable();
            $table->string('ai_locale', 5)->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('reply_approved_at')->nullable();
            $table->timestamps();
            $table->index(['source_id', 'external_id']);
            $table->index('status');
        });

        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notice_id')->constrained()->cascadeOnDelete();
            $table->boolean('corrected')->default(false);
            $table->longText('payload');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->text('response')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempts');
        Schema::dropIfExists('notices');
        Schema::dropIfExists('sources');
    }
};
