<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sale_id')->unique()->constrained('sales');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('pos_number');
            $table->integer('voucher_code');
            $table->string('voucher_letter', 1);
            $table->unsignedBigInteger('credit_note_number')->nullable();
            $table->string('afip_voucher')->nullable();
            $table->string('cae')->nullable()->unique();
            $table->date('cae_expiration')->nullable();
            $table->date('date');
            $table->decimal('total', 15, 2);
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
