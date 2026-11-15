<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'reward_coins')) {
                $table->unsignedInteger('reward_coins')->default(0);
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'reward_coins_redeemed')) {
                $table->unsignedInteger('reward_coins_redeemed')->default(0);
            }
            if (! Schema::hasColumn('orders', 'reward_discount')) {
                $table->decimal('reward_discount', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('orders', 'reward_coins_earned')) {
                $table->unsignedInteger('reward_coins_earned')->default(0);
            }
        });

        if (! Schema::hasTable('reward_transactions')) {
            Schema::create('reward_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->string('type', 32); // earn | redeem | refund | adjust
                $table->integer('coins'); // signed: +earn / -redeem
                $table->unsignedInteger('balance_after');
                $table->string('description')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'created_at']);
                $table->index(['order_id', 'type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_transactions');

        Schema::table('orders', function (Blueprint $table) {
            foreach (['reward_coins_earned', 'reward_discount', 'reward_coins_redeemed'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'reward_coins')) {
                $table->dropColumn('reward_coins');
            }
        });
    }
};
