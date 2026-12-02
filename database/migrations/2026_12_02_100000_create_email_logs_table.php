<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->string('recipient');
            $table->string('subject')->nullable();
            $table->string('notification_type');
            $table->string('category')->nullable();
            $table->string('message_id')->nullable()->unique();
            $table->string('status')->default('sent');
            $table->string('failure_category')->nullable();
            $table->string('failure_code')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('complained_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['notification_type', 'created_at']);
            $table->index(['recipient', 'failure_category']);
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_undeliverable_at')->nullable();
            $table->string('email_undeliverable_reason')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_undeliverable_at', 'email_undeliverable_reason']);
        });

        Schema::dropIfExists('email_logs');
    }
};
