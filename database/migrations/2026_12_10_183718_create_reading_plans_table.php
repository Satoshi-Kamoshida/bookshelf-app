<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 読書計画テーブルを作成する。
    public function up(): void
    {
        Schema::create('reading_plans', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('book_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->date('target_date');
            $table->string('status', 20)->default('in_progress');
            $table->dateTime('completed_at')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'target_date']);
        });
    }

    // 読書計画テーブルを削除する。
    public function down(): void
    {
        Schema::dropIfExists('reading_plans');
    }
};
