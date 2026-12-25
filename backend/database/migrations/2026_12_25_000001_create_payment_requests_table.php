<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_requests')) {
            return;
        }

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('plan_id', 50);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->decimal('amount_usd', 10, 2)->default(0);
            $table->integer('amount_bdt')->default(0);
            $table->string('payment_method', 30)->default('bkash');
            $table->string('receiver_number', 30)->default('01610296460');
            $table->string('sender_bkash_number', 30);
            $table->string('transaction_id', 80)->index();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->text('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
