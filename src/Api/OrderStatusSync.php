<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Charge;
use App\Entity\Order;

/**
 * Recomputes order status/paid amounts from its charges (single source of
 * truth shared by the order handler and the settlement service).
 */
final class OrderStatusSync
{
    /**
     * @return string the order status after sync
     */
    public static function sync(Order $order): string
    {
        $paidTotal = 0;
        $failed = 0;

        foreach ($order->getCharges() as $charge) {
            $paidTotal += $charge->getPaidAmount();
            if ($charge->getStatus() === Charge::STATUS_FAILED) {
                $failed++;
            }
        }

        $order->setPaidAmount($paidTotal);

        if ($order->getAmount() > 0 && $paidTotal >= $order->getAmount()) {
            $order->setStatus(Order::STATUS_PAID);
            if ($order->getPaidAt() === null) {
                $order->setPaidAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            }
        } elseif ($order->getCharges()->count() > 0 && $failed === $order->getCharges()->count()) {
            $order->setStatus(Order::STATUS_FAILED);
        } else {
            $order->setStatus(Order::STATUS_PENDING);
        }

        return $order->getStatus();
    }
}
