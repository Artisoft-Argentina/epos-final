<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La tabla original (telegram_id, role, content) no coincidía con lo que guarda el bot: nunca pudo
     * guardar una charla, así que se vuelve a crear con las columnas del modelo.
     */
    public function up(): void
    {
        if (Schema::hasColumn('telegram_conversations', 'user_message')) {
            return;
        }

        Schema::dropIfExists('telegram_conversations');
        Schema::create('telegram_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('telegram_user_id')->constrained('telegram_users')->cascadeOnDelete();
            $table->bigInteger('message_id')->nullable();
            $table->text('user_message');
            $table->text('bot_response')->nullable();
            $table->json('context')->nullable();
            $table->string('function_called')->nullable();
            $table->json('function_result')->nullable();
            $table->unsignedInteger('tokens_used')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        //
    }
};
