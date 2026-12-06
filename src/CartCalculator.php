<?php

declare(strict_types=1);

namespace Dancecolor\Cart;

use DateTimeImmutable;
use DateTimeZone;

final class CartCalculator
{
    private const REGISTERED_DISCOUNT = 5;

    public function __construct(private readonly array $catalog)
    {
    }

    /** @param array<string, int> $quantities Проверенные количества по идентификаторам товаров. */
    public function calculate(
        array $quantities,
        bool $registered,
        string $deliveryType,
        ?string $promoCode,
        DateTimeImmutable $now,
    ): array {
        $date = $now->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y-m-d');

        // После двух скидок храним точную сумму в десятитысячных долях рубля.
        $scaledAmounts = [];
        $beforePromo = 0;
        foreach ($quantities as $id => $quantity) {
            $product = $this->catalog['products'][$id];
            $categoryDiscount = $this->categoryDiscount($product['categories'], $date);
            $registrationDiscount = $registered ? self::REGISTERED_DISCOUNT : 0;
            $scaledAmounts[$id] = $product['price'] * $quantity
                * (100 - $categoryDiscount) * (100 - $registrationDiscount);
            $beforePromo += intdiv($scaledAmounts[$id] + 5_000, 10_000);
        }

        $promo = $this->promo($promoCode, $date, $beforePromo);
        $promoPercent = 0;
        if ($promo !== null && $promo['status'] === 'applied') {
            $promoPercent = $this->catalog['promoCodes'][$promo['code']]['percent'];
        }

        $items = [];
        $sellerTotals = [];
        foreach ($quantities as $id => $quantity) {
            $product = $this->catalog['products'][$id];
            $sellerId = $product['sellerId'];
            $total = intdiv($scaledAmounts[$id] * (100 - $promoPercent) + 500_000, 1_000_000);
            $items[] = [
                'productId' => (string) $id,
                'sellerId' => $sellerId,
                'quantity' => $quantity,
                'unitPrice' => $product['price'],
                'total' => $total,
            ];
            $sellerTotals[$sellerId] = ($sellerTotals[$sellerId] ?? 0) + $total;
        }

        $itemsTotal = array_sum($sellerTotals);
        $gift = null;
        $deliveryCost = $this->catalog['delivery'][$deliveryType];
        if ($itemsTotal >= $this->catalog['giftThreshold']) {
            $gift = ['productId' => $this->catalog['giftId'], 'quantity' => 1, 'total' => 0];
            if ($deliveryType === 'standard') {
                $deliveryCost = 0;
            }
        }

        return [
            'items' => $items,
            'itemsTotal' => $itemsTotal,
            'promo' => $promo,
            'gift' => $gift,
            'delivery' => ['type' => $deliveryType, 'cost' => $deliveryCost],
            'total' => $itemsTotal + $deliveryCost,
            'payments' => $this->payments($sellerTotals, $itemsTotal, $deliveryCost),
        ];
    }

    private function categoryDiscount(array $categories, string $date): int
    {
        $discount = 0;
        $visited = [];
        while ($categories !== []) {
            $id = array_pop($categories);
            if (isset($visited[$id])) {
                continue;
            }

            $visited[$id] = true;
            $category = $this->catalog['categories'][$id];
            $promotion = $category['promotion'] ?? null;
            if (!$category['hidden'] && $promotion !== null && $this->isActive($promotion, $date)) {
                $discount = max($discount, $promotion['percent']);
            }
            if ($category['parent'] !== null) {
                $categories[] = $category['parent'];
            }
        }

        return $discount;
    }

    private function promo(?string $code, string $date, int $beforePromo): ?array
    {
        if ($code === null) {
            return null;
        }

        $promotion = $this->catalog['promoCodes'][$code] ?? null;
        $status = match (true) {
            $promotion === null => 'unknown',
            !$this->isActive($promotion, $date) => 'inactive',
            $beforePromo < ($promotion['minimum'] ?? 0) => 'minimum_not_met',
            default => 'applied',
        };

        return ['code' => $code, 'status' => $status];
    }

    private function isActive(array $promotion, string $date): bool
    {
        return $date >= $promotion['startsOn'] && $date <= $promotion['endsOn'];
    }

    private function payments(array $sellerTotals, int $itemsTotal, int $deliveryCost): array
    {
        ksort($sellerTotals, SORT_STRING);
        $sellerIds = array_keys($sellerTotals);
        $first = $sellerIds[0];
        $second = $sellerIds[1] ?? null;
        if ($second === null || $itemsTotal === 0) {
            $sellerTotals[$first] += $deliveryCost;
        } else {
            $firstShare = intdiv($deliveryCost * $sellerTotals[$first], $itemsTotal);
            $sellerTotals[$first] += $firstShare;
            $sellerTotals[$second] += $deliveryCost - $firstShare;
        }

        $payments = [];
        foreach ($sellerTotals as $id => $amount) {
            $payments[] = ['sellerId' => (string) $id, 'amount' => $amount];
        }
        return $payments;
    }
}
