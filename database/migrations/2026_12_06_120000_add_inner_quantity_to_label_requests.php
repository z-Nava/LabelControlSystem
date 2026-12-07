<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('label_requests', function (Blueprint $table) {
            $table->unsignedInteger('inner_quantity')->nullable()->after('quantity_requested');
            $table->boolean('inner_quantity_independent')->default(false)->after('inner_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('label_requests', function (Blueprint $table) {
            $table->dropColumn(['inner_quantity', 'inner_quantity_independent']);
        });
    }
};
