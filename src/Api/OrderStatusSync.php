<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Charge;
use App\Entity\Order;

/**
 * Recomputes order status/paid amounts from its charges (single source of
 * truth shared by the order handler and the settlement services).
 */
final class OrderStatusSync
{
    /**
     * @return string the order status after sync
     */
    public static function sync(Order $order): string
    {
        $paidTotal = 0;
        $counts = [Charge::STATUS_PENDING => 0, Charge::STATUS_PROCESSING => 0, Charge::STATUS_FAILED => 0, Charge::STATUS_CANCELED => 0, Charge::STATUS_PAID => 0];

        foreach ($order->getCharges() as $charge) {
            $paidTotal += $charge->getPaidAmount();
            $counts[$charge->getStatus()] ??= 0;
            $counts[$charge->getStatus()]++;
        }

        $order->setPaidAmount($paidTotal);

        $allCanceled = $counts[Charge::STATUS_CANCELED] === $order->getCharges()->count()
            && $order->getCharges()->count() > 0;

        if ($order->getAmount() > 0 && $paidTotal >= $order->getAmount() && !$allCanceled) {
            $order->setStatus(Order::STATUS_PAID);
            if ($order->getPaidAt() === null) {
                $order->setPaidAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            }
        } elseif ($counts[Charge::STATUS_PENDING] + $counts[Charge::STATUS_PROCESSING] + ($counts[Charge::STATUS_AUTHORIZED_PENDING_CAPTURE] ?? 0) > 0) {
            $order->setStatus(Order::STATUS_PENDING);
        } elseif ($counts[Charge::STATUS_FAILED] > 0) {
            $order->setStatus(Order::STATUS_FAILED);
        } elseif ($allCanceled) {
            $order->setStatus(Order::STATUS_CANCELED);
        } else {
            $order->setStatus(Order::STATUS_PENDING);
        }

        return $order->getStatus();
    }
}
