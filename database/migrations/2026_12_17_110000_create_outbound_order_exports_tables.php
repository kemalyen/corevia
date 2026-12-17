<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_order_exports', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_reference')->unique();
            $table->string('format')->default('csv');
            $table->string('status')->index();
            $table->string('disk')->default('local');
            $table->string('file_path')->nullable();
            $table->string('checksum_sha256', 64)->nullable();
            $table->unsignedInteger('order_count')->default(0);
            $table->text('error_message')->nullable();
            $table->foreignId('triggered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('outbound_order_export_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('outbound_order_export_id')->constrained('outbound_order_exports')->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique(['outbound_order_export_id', 'sales_order_id'], 'outbound_export_item_unique');
        });

        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->timestamp('last_exported_at')->nullable();
            $table->unsignedInteger('outbound_export_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropColumn(['last_exported_at', 'outbound_export_count']);
        });

        Schema::dropIfExists('outbound_order_export_items');
        Schema::dropIfExists('outbound_order_exports');
    }
};
