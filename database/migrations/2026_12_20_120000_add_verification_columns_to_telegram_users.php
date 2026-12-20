<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['username' => 'telegram_username', 'first_name' => 'telegram_first_name', 'last_name' => 'telegram_last_name'] as $old => $new) {
            if (Schema::hasColumn('telegram_users', $old) && ! Schema::hasColumn('telegram_users', $new)) {
                Schema::table('telegram_users', fn (Blueprint $table) => $table->renameColumn($old, $new));
            }
        }

        Schema::table('telegram_users', function (Blueprint $table) {
            if (! Schema::hasColumn('telegram_users', 'bot_type')) {
                $table->string('bot_type')->default('admin');
            }
            if (! Schema::hasColumn('telegram_users', 'verification_code')) {
                $table->string('verification_code', 6)->nullable()->index();
            }
            if (! Schema::hasColumn('telegram_users', 'is_verified')) {
                $table->boolean('is_verified')->default(false);
            }
            if (! Schema::hasColumn('telegram_users', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
            if (! Schema::hasColumn('telegram_users', 'last_interaction_at')) {
                $table->timestamp('last_interaction_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('telegram_users', function (Blueprint $table) {
            $table->dropIndex(['verification_code']);
            $table->dropColumn(['bot_type', 'verification_code', 'is_verified', 'is_active', 'last_interaction_at']);
        });
    }
};
