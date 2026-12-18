<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('schedule_reminders')) {
            return;
        }

        Schema::create('schedule_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('schedule_id', 64)->index();
            $table->string('module', 32)->default('in-person');
            $table->string('schedule_date', 20)->nullable();
            $table->string('room', 100)->nullable();
            $table->string('class_name', 150)->nullable();
            $table->string('lecturer', 150)->nullable();
            $table->string('period', 50)->nullable();
            $table->string('content', 500)->nullable();
            $table->timestamp('remind_at')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->string('notify_type', 20)->default('both');
            $table->unsignedSmallInteger('lead_minutes')->default(5);
            $table->boolean('repeat_enabled')->default(true);
            $table->unsignedSmallInteger('repeat_interval_minutes')->default(5);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'schedule_id']);
            $table->index(['user_id', 'status', 'remind_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_reminders');
    }
};
