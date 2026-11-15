<?php

namespace App\Services;

use App\Models\Order;
use App\Models\RewardTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class RewardService
{
    public function enabled(): bool
    {
        return (bool) config('rewards.enabled', true);
    }

    public function coinName(): string
    {
        return (string) config('rewards.coin_name', 'House Coins');
    }

    public function earnPerEuro(): int
    {
        return max(1, (int) config('rewards.earn_per_euro', 10));
    }

    public function redeemPerEuro(): int
    {
        return max(1, (int) config('rewards.redeem_per_euro', 100));
    }

    public function minRedeemCoins(): int
    {
        return max(1, (int) config('rewards.min_redeem_coins', 100));
    }

    public function maxRedeemPercent(): int
    {
        return max(0, min(100, (int) config('rewards.max_redeem_percent', 50)));
    }

    /** Coins → euro value when spending. */
    public function coinsToEuro(int $coins): float
    {
        return round($coins / $this->redeemPerEuro(), 2);
    }

    /** Euro spent → coins earned. */
    public function euroToEarnCoins(float $euros): int
    {
        return (int) floor(max(0, $euros) * $this->earnPerEuro());
    }

    /**
     * @return array{
     *   enabled: bool,
     *   coin_name: string,
     *   balance: int,
     *   earn_per_euro: int,
     *   redeem_per_euro: int,
     *   min_redeem_coins: int,
     *   max_redeem_percent: int,
     *   euro_value: float,
     *   how_it_works: array<int, array{title: string, body: string}>
     * }
     */
    public function walletPayload(User $user): array
    {
        $balance = (int) ($user->reward_coins ?? 0);

        return [
            'enabled' => $this->enabled(),
            'coin_name' => $this->coinName(),
            'balance' => $balance,
            'earn_per_euro' => $this->earnPerEuro(),
            'redeem_per_euro' => $this->redeemPerEuro(),
            'min_redeem_coins' => $this->minRedeemCoins(),
            'max_redeem_percent' => $this->maxRedeemPercent(),
            'euro_value' => $this->coinsToEuro($balance),
            'how_it_works' => [
                [
                    'title' => 'Earn on every order',
                    'body' => 'Get '.$this->earnPerEuro().' '.$this->coinName().' for every €1 you spend once your order is completed.',
                ],
                [
                    'title' => 'Spend in the app',
                    'body' => $this->redeemPerEuro().' coins = €1 off at checkout. Min '.$this->minRedeemCoins().' coins.',
                ],
                [
                    'title' => 'Easy & fair',
                    'body' => 'Coins can cover up to '.$this->maxRedeemPercent().'% of an order. Cancelled orders return redeemed coins.',
                ],
            ],
        ];
    }

    /**
     * Max coins a user may apply to an order of the given pre-coin total.
     */
    public function maxRedeemableCoins(User $user, float $orderTotal): int
    {
        if (! $this->enabled() || $orderTotal <= 0) {
            return 0;
        }

        $balance = (int) ($user->reward_coins ?? 0);
        if ($balance < $this->minRedeemCoins()) {
            return 0;
        }

        $maxEuro = round($orderTotal * ($this->maxRedeemPercent() / 100), 2);
        $maxByPercent = (int) floor($maxEuro * $this->redeemPerEuro());

        return max(0, min($balance, $maxByPercent));
    }

    /**
     * Preview redeeming coins against an order total (before placing).
     *
     * @return array{
     *   coins: int,
     *   discount_euro: float,
     *   max_coins: int,
     *   remaining_total: float,
     *   balance: int
     * }
     */
    public function previewRedeem(User $user, float $orderTotal, int $coins): array
    {
        $max = $this->maxRedeemableCoins($user, $orderTotal);
        $use = max(0, min($coins, $max));
        if ($use > 0 && $use < $this->minRedeemCoins()) {
            $use = 0;
        }
        // Snap to whole euro blocks for cleaner UX (optional multiples of redeem_per_euro)
        if ($use > 0) {
            $use = (int) (floor($use / $this->redeemPerEuro()) * $this->redeemPerEuro());
            $use = max(0, min($use, $max));
            if ($use < $this->minRedeemCoins()) {
                $use = 0;
            }
        }

        $discount = $this->coinsToEuro($use);

        return [
            'coins' => $use,
            'discount_euro' => $discount,
            'max_coins' => $max,
            'remaining_total' => max(0, round($orderTotal - $discount, 2)),
            'balance' => (int) ($user->reward_coins ?? 0),
        ];
    }

    /**
     * Deduct coins at place-order time. Returns discount euro applied.
     */
    public function redeemForOrder(User $user, Order $order, int $coins, float $orderTotalBeforeCoins): float
    {
        if (! $this->enabled() || $coins <= 0) {
            return 0.0;
        }

        $preview = $this->previewRedeem($user, $orderTotalBeforeCoins, $coins);
        $use = (int) $preview['coins'];
        if ($use <= 0) {
            return 0.0;
        }

        return DB::transaction(function () use ($user, $order, $use, $preview) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $balance = (int) ($locked->reward_coins ?? 0);
            if ($balance < $use) {
                throw new InvalidArgumentException('Not enough '.$this->coinName().'.');
            }

            $discount = (float) $preview['discount_euro'];
            $newBalance = $balance - $use;
            $locked->reward_coins = $newBalance;
            $locked->save();

            RewardTransaction::create([
                'user_id' => $locked->id,
                'order_id' => $order->id,
                'type' => RewardTransaction::TYPE_REDEEM,
                'coins' => -$use,
                'balance_after' => $newBalance,
                'description' => 'Spent on order #'.$order->id,
            ]);

            $order->reward_coins_redeemed = $use;
            $order->reward_discount = $discount;
            $order->save();

            return $discount;
        });
    }

    /** Award coins when an order reaches completed status (idempotent). */
    public function awardForCompletedOrder(Order $order): void
    {
        if (! $this->enabled() || ! $order->customer_id) {
            return;
        }

        try {
            DB::transaction(function () use ($order) {
                $exists = RewardTransaction::query()
                    ->where('order_id', $order->id)
                    ->where('type', RewardTransaction::TYPE_EARN)
                    ->lockForUpdate()
                    ->exists();

                if ($exists) {
                    return;
                }

                $paid = max(0, (float) $order->total_price);
                $coins = $this->euroToEarnCoins($paid);
                if ($coins <= 0) {
                    return;
                }

                $user = User::query()->whereKey($order->customer_id)->lockForUpdate()->first();
                if (! $user) {
                    return;
                }

                $newBalance = (int) ($user->reward_coins ?? 0) + $coins;
                $user->reward_coins = $newBalance;
                $user->save();

                RewardTransaction::create([
                    'user_id' => $user->id,
                    'order_id' => $order->id,
                    'type' => RewardTransaction::TYPE_EARN,
                    'coins' => $coins,
                    'balance_after' => $newBalance,
                    'description' => 'Earned from order #'.$order->id,
                ]);

                if (\Schema::hasColumn('orders', 'reward_coins_earned')) {
                    $order->reward_coins_earned = $coins;
                    $order->save();
                }
            });
        } catch (\Throwable $e) {
            Log::error('Reward earn failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Return redeemed coins if an order is cancelled/rejected (idempotent). */
    public function refundRedeemedForOrder(Order $order): void
    {
        $redeemed = (int) ($order->reward_coins_redeemed ?? 0);
        if (! $this->enabled() || $redeemed <= 0 || ! $order->customer_id) {
            return;
        }

        try {
            DB::transaction(function () use ($order, $redeemed) {
                $already = RewardTransaction::query()
                    ->where('order_id', $order->id)
                    ->where('type', RewardTransaction::TYPE_REFUND)
                    ->lockForUpdate()
                    ->exists();

                if ($already) {
                    return;
                }

                $hadRedeem = RewardTransaction::query()
                    ->where('order_id', $order->id)
                    ->where('type', RewardTransaction::TYPE_REDEEM)
                    ->exists();

                if (! $hadRedeem) {
                    return;
                }

                $user = User::query()->whereKey($order->customer_id)->lockForUpdate()->first();
                if (! $user) {
                    return;
                }

                $newBalance = (int) ($user->reward_coins ?? 0) + $redeemed;
                $user->reward_coins = $newBalance;
                $user->save();

                RewardTransaction::create([
                    'user_id' => $user->id,
                    'order_id' => $order->id,
                    'type' => RewardTransaction::TYPE_REFUND,
                    'coins' => $redeemed,
                    'balance_after' => $newBalance,
                    'description' => 'Refunded from cancelled order #'.$order->id,
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('Reward refund failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function handleStatusChange(Order $order, int $previousStatus, int $newStatus): void
    {
        if ($newStatus === 5 && $previousStatus !== 5) {
            $this->awardForCompletedOrder($order);
        }

        if ($newStatus === 3 && $previousStatus !== 3) {
            $this->refundRedeemedForOrder($order);
        }
    }
}
