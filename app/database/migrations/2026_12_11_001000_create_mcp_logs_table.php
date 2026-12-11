<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mcp_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tool');                 // 呼ばれた道具（run_query など）
            $table->json('arguments')->nullable();  // 渡された引数
            $table->boolean('ok')->default(true);
            $table->text('message')->nullable();    // 結果の要約かエラー
            $table->string('client')->nullable();   // つないできた AI の名前（initialize の clientInfo）
            $table->string('ip')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mcp_logs');
    }
};
