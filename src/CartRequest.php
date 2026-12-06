<?php

declare(strict_types=1);

namespace Dancecolor\Cart;

use stdClass;

final readonly class CartRequest
{
    private const MAX_QUANTITY = 1000;

    private function __construct(
        public array $quantities,
        public bool $registered,
        public string $deliveryType,
        public ?string $promoCode,
    ) {
    }

    public static function fromJson(string $json, array $products): self
    {
        $request = json_decode($json, flags: JSON_THROW_ON_ERROR);
        if (!$request instanceof stdClass) {
            throw new InvalidCart('Request body must be a JSON object.');
        }

        $items = $request->items ?? null;
        if (!is_array($items) || $items === []) {
            throw new InvalidCart('Use a non-empty array of cart items.', 'items');
        }
        $registered = $request->registered ?? null;
        if (!is_bool($registered)) {
            throw new InvalidCart('Use a boolean registration flag.', 'registered');
        }
        $deliveryType = $request->deliveryType ?? null;
        if (!in_array($deliveryType, ['standard', 'express'], true)) {
            throw new InvalidCart('Use standard or express delivery.', 'deliveryType');
        }
        $promoCode = $request->promoCode ?? null;
        if ($promoCode !== null && !is_string($promoCode)) {
            throw new InvalidCart('Use a string or null for the promo code.', 'promoCode');
        }

        $quantities = [];
        foreach ($items as $index => $item) {
            $path = "items[$index]";
            if (!$item instanceof stdClass) {
                throw new InvalidCart('Each cart item must be an object.', $path);
            }
            $id = $item->productId ?? null;
            if (!is_string($id) || !isset($products[$id])) {
                throw new InvalidCart('Choose a product from the catalog.', "$path.productId");
            }
            $quantity = $item->quantity ?? null;
            if (!is_int($quantity) || $quantity < 1) {
                throw new InvalidCart('Quantity must be a positive integer.', "$path.quantity");
            }
            $previous = $quantities[$id] ?? 0;
            if ($quantity > self::MAX_QUANTITY - $previous) {
                throw new InvalidCart('Total quantity per product must not exceed 1000.', "$path.quantity");
            }
            $quantities[$id] = $previous + $quantity;
        }

        $normalizedPromoCode = $promoCode === null ? '' : strtoupper(trim($promoCode));
        return new self($quantities, $registered, $deliveryType, $normalizedPromoCode === '' ? null : $normalizedPromoCode);
    }
}
