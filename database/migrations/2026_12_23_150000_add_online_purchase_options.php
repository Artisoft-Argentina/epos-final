<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('shop_primary_color', 7)->nullable();
            $table->string('shop_accent_color', 7)->nullable();
            $table->boolean('auto_invoice_online')->default(false);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('confirmation_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('confirmation_sent_at');
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['shop_primary_color', 'shop_accent_color', 'auto_invoice_online']);
        });
    }
};
