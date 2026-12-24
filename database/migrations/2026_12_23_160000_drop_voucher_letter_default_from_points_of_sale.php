<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('points_of_sale', 'voucher_letter_default')) {
            return;
        }

        Schema::table('points_of_sale', function (Blueprint $table) {
            $table->dropColumn('voucher_letter_default');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('points_of_sale', 'voucher_letter_default')) {
            return;
        }

        Schema::table('points_of_sale', function (Blueprint $table) {
            $table->char('voucher_letter_default', 1)->default('B');
        });
    }
};
