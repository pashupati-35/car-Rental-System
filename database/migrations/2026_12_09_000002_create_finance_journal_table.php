<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_journal', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 100)->nullable()->unique();
            $table->dateTime('posted_at');
            $table->string('kind', 24);
            $table->string('debit_account', 24);
            $table->string('credit_account', 24);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->unsignedBigInteger('booking_id')->nullable()->index();
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->string('reference', 100)->nullable();
            $table->index(['posted_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_journal');
    }
};
