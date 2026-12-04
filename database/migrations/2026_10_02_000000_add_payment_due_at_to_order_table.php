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
        Schema::table('order', function (Blueprint $table) {
            if (! Schema::hasColumn('order', 'order_payment_due_at')) {
                $table->dateTime('order_payment_due_at')->nullable()->after('order_payment_time');
            }
            if (! Schema::hasColumn('order', 'order_payment_url')) {
                $table->longText('order_payment_url')->nullable()->after('order_payment_due_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order', function (Blueprint $table) {
            if (Schema::hasColumn('order', 'order_payment_due_at')) {
                $table->dropColumn('order_payment_due_at');
            }
            if (Schema::hasColumn('order', 'order_payment_url')) {
                $table->dropColumn('order_payment_url');
            }
        });
    }
};
