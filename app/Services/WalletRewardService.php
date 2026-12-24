<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\WalletRewardCredited;
use Illuminate\Support\Facades\DB;

class WalletRewardService
{
    /**
     * Pay a paid order's Discount Master points into the customer's wallet, 1 point = 1 rupee.
     * The points were fixed when the order was placed (orders.points_earned). Safe to call again:
     * an order is only ever paid out once.
     */
    public function creditPoints(Order $order): void
    {
        if ($order->payment_status !== 'paid' || !Order::storesPoints() || (float) $order->points_earned <= 0) {
            return;
        }

        DB::transaction(function () use ($order) {
            $locked = Order::where('id', $order->id)->lockForUpdate()->first();
            $paidOut = Wallet::where([
                'reference_type' => 'order',
                'reference_id' => $order->id,
                'transaction_type' => 'discount_points',
            ])->lockForUpdate()->exists();
            $user = $locked ? User::where('id', $locked->user_id)->lockForUpdate()->first() : null;
            if (!$locked || $locked->payment_status !== 'paid' || $paidOut || !$user) {
                return;
            }

            $points = round((float) $locked->points_earned, 3);
            $wallet = new Wallet;
            $wallet->user_id = $user->id;
            $wallet->amount = $points;
            $wallet->transaction_type = 'discount_points';
            $wallet->payment_method = 'Points earned';
            $wallet->reference_type = 'order';
            $wallet->reference_id = $locked->id;
            $wallet->meta = json_encode(['order_id' => (int) $locked->id, 'order_code' => $locked->code, 'points' => $points]);
            $wallet->save();

            $user->balance = (float) $user->balance + $points;
            $user->save();
        });
    }

    /**
     * Apply wallet gift reward for a paid product order based on configured tiers.
     *
     * The method is idempotent and safe to call multiple times; it will no-op
     * when rewards were already applied or when no tier matches.
     */
    public function applyReward(Order $order): void
    {
        $this->creditPoints($order);

        // Preconditions
        if ($order->payment_status !== 'paid') {
            return;
        }

        // Respect optional order type flag if present on the model/record.
        if (isset($order->order_type) && $order->order_type !== 'product') {
            return;
        }

        if ($order->gift_reward_applied_at) {
            return;
        }

        if ((int) (get_setting('gift_reward_enabled') ?? 0) !== 1) {
            return;
        }

        $tiers = get_gift_reward_tiers();
        if (empty($tiers)) {
            return;
        }

        $tier = null;
        foreach ($tiers as $candidate) {
            $min = $candidate['min'] ?? null;
            if ($min === null) {
                continue;
            }
            if ((float) $order->grand_total >= (float) $min) {
                $tier = $candidate;
                break;
            }
        }

        if (!$tier || empty($tier['reward'])) {
            return;
        }

        $rewarded = null;
        DB::transaction(function () use ($order, $tier, &$rewarded) {
            $orderForUpdate = Order::where('id', $order->id)->lockForUpdate()->first();
            if (!$orderForUpdate || $orderForUpdate->gift_reward_applied_at) {
                return;
            }

            // Ensure order is still paid after locks.
            if ($orderForUpdate->payment_status !== 'paid') {
                return;
            }

            if (isset($orderForUpdate->order_type) && $orderForUpdate->order_type !== 'product') {
                return;
            }

            $existingWallet = Wallet::where([
                'reference_type' => 'order',
                'reference_id'   => $orderForUpdate->id,
                'transaction_type' => 'gift_reward',
            ])->lockForUpdate()->first();

            if ($existingWallet) {
                return;
            }

            $user = User::where('id', $orderForUpdate->user_id)->lockForUpdate()->first();
            if (!$user) {
                return;
            }

            $payload = [
                'order_id' => (int) $orderForUpdate->id,
                'tier_min' => (float) $tier['min'],
                'reward'   => (float) $tier['reward'],
            ];

            $wallet = new Wallet;
            $wallet->user_id = $user->id;
            $wallet->amount = (float) $tier['reward'];
            $wallet->transaction_type = 'gift_reward';
            $wallet->payment_method = 'order_reward';
            $wallet->reference_type = 'order';
            $wallet->reference_id = $orderForUpdate->id;
            $wallet->meta = json_encode($payload);
            $wallet->save();

            $user->balance = (float) $user->balance + (float) $tier['reward'];
            $user->save();

            $orderForUpdate->gift_reward_applied_at = now();
            $orderForUpdate->gift_reward_applied_tier = json_encode($tier);
            $orderForUpdate->save();

            $rewarded = [$user, $orderForUpdate->id];
        });

        // Telling the customer comes after the money is safely in the wallet. A notification or
        // mail that cannot be sent must not undo the reward or make the order look failed.
        if ($rewarded) {
            try {
                $rewarded[0]->notify(new WalletRewardCredited($tier['reward'], $rewarded[1]));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }
}
