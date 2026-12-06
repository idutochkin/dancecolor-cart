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
            throw new InvalidCart('Тело запроса должно быть JSON-объектом.');
        }

        $items = $request->items ?? null;
        if (!is_array($items) || $items === []) {
            throw new InvalidCart('Укажите хотя бы одну позицию в массиве корзины.', 'items');
        }
        $registered = $request->registered ?? null;
        if (!is_bool($registered)) {
            throw new InvalidCart('Укажите true или false для признака регистрации.', 'registered');
        }
        $deliveryType = $request->deliveryType ?? null;
        if (!in_array($deliveryType, ['standard', 'express'], true)) {
            throw new InvalidCart('Укажите standard для обычной доставки или express для экспресс-доставки.', 'deliveryType');
        }
        $promoCode = $request->promoCode ?? null;
        if ($promoCode !== null && !is_string($promoCode)) {
            throw new InvalidCart('Промокод должен быть строкой или null.', 'promoCode');
        }

        $quantities = [];
        foreach ($items as $index => $item) {
            $path = "items[$index]";
            if (!$item instanceof stdClass) {
                throw new InvalidCart('Каждая позиция корзины должна быть JSON-объектом.', $path);
            }
            $id = $item->productId ?? null;
            if (!is_string($id) || !isset($products[$id])) {
                throw new InvalidCart('Укажите идентификатор товара из каталога.', "$path.productId");
            }
            $quantity = $item->quantity ?? null;
            if (!is_int($quantity) || $quantity < 1) {
                throw new InvalidCart('Количество должно быть целым числом больше нуля.', "$path.quantity");
            }
            $previous = $quantities[$id] ?? 0;
            if ($quantity > self::MAX_QUANTITY - $previous) {
                throw new InvalidCart('В корзину можно добавить не более 1000 единиц одного товара.', "$path.quantity");
            }
            $quantities[$id] = $previous + $quantity;
        }

        $normalizedPromoCode = $promoCode === null ? '' : strtoupper(trim($promoCode));
        return new self($quantities, $registered, $deliveryType, $normalizedPromoCode === '' ? null : $normalizedPromoCode);
    }
}
