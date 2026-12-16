<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guarda tipo-puntoVenta-número-documento: hasta 29 caracteres. */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('afip_voucher', 40)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('afip_voucher', 20)->nullable()->change();
        });
    }
};
