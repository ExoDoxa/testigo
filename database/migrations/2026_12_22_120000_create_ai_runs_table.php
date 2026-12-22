<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
        });

        Schema::create('ai_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('task');
            $table->string('exam_case')->nullable();
            $table->string('provider');
            $table->string('model');
            $table->string('version');
            $table->string('locale', 5);
            $table->string('status');
            $table->json('steps')->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->decimal('cost_usd', 12, 6)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->boolean('passed')->nullable();
            $table->boolean('accepted')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['notice_id', 'task']);
            $table->index(['task', 'provider']);
        });

        // Explanations written before this table existed move here, so nothing is lost.
        DB::table('notices')->whereNotNull('ai_explanation')->orderBy('id')->each(fn (object $notice) => DB::table('ai_runs')->insert([
            'notice_id' => $notice->id, 'task' => 'explain', 'provider' => 'anthropic', 'model' => 'unknown', 'version' => 'explain-0',
            'locale' => $notice->ai_locale ?? 'es', 'status' => 'done', 'result' => $notice->ai_explanation,
            'created_at' => $notice->updated_at, 'updated_at' => $notice->updated_at,
        ]));

        Schema::table('notices', fn (Blueprint $table) => $table->dropColumn(['ai_explanation', 'ai_locale']));
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->json('ai_explanation')->nullable();
            $table->string('ai_locale', 5)->nullable();
        });
        Schema::dropIfExists('ai_runs');
        Schema::dropIfExists('settings');
    }
};
