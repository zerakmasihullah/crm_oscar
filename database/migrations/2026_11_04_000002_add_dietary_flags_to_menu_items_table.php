<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('is_spicy')->default(false)->after('is_basket_recommendation');
            $table->boolean('is_vegetarian')->default(false)->after('is_spicy');
            $table->boolean('is_vegan')->default(false)->after('is_vegetarian');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn(['is_spicy', 'is_vegetarian', 'is_vegan']);
        });
    }
};
