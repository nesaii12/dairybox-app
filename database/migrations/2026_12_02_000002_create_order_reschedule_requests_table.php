<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_reschedule_requests')) {
            Schema::create('order_reschedule_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
                $table->foreignId('customer_id')->constrained('users')->onDelete('cascade');
                $table->date('current_schedule_date')->nullable();
                $table->string('current_schedule_time', 20)->nullable();
                $table->date('requested_schedule_date');
                $table->string('requested_schedule_time', 20);
                $table->string('reason', 500)->nullable();
                $table->string('status', 20)->default('pending'); // pending, approved, rejected
                $table->string('admin_note', 500)->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                $table->index(['order_id', 'status']);
                $table->index('status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_reschedule_requests');
    }
};
