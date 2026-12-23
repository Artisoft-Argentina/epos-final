<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'next_invoice_number',
        'next_order_number',
        'next_quote_number',
        'next_payment_number',
        'next_receipt_number',
    ];

    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->bigInteger($column)->nullable();
            }
        });
    }
};
