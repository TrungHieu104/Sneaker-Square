<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_returns') && ! Schema::hasColumn('order_returns', 'return_shipping_fee')) {
            Schema::table('order_returns', function (Blueprint $table) {
                $table->unsignedInteger('return_shipping_fee')->nullable()->after('return_shipping_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_returns') && Schema::hasColumn('order_returns', 'return_shipping_fee')) {
            Schema::table('order_returns', function (Blueprint $table) {
                $table->dropColumn('return_shipping_fee');
            });
        }
    }
};
