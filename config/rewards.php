<?php

return [

    /*
    |--------------------------------------------------------------------------
    | House Coins
    |--------------------------------------------------------------------------
    |
    | Simple loyalty currency for the mobile / storefront ordering apps.
    | Earn coins when an order is completed; spend them at checkout for € off.
    |
    */

    'enabled' => (bool) env('REWARDS_ENABLED', true),

    /** Display name in the app */
    'coin_name' => env('REWARDS_COIN_NAME', 'House Coins'),

    /** Coins earned per €1 of the amount the customer paid (completed orders). */
    'earn_per_euro' => (int) env('REWARDS_EARN_PER_EURO', 10),

    /** How many coins equal €1 when redeeming. */
    'redeem_per_euro' => (int) env('REWARDS_REDEEM_PER_EURO', 100),

    /** Minimum coins that can be redeemed in one order. */
    'min_redeem_coins' => (int) env('REWARDS_MIN_REDEEM', 100),

    /** Max share of the pre-coin order total that coins may cover (0–100). */
    'max_redeem_percent' => (int) env('REWARDS_MAX_REDEEM_PERCENT', 50),

];
