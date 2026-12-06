<?php

declare(strict_types=1);

use Dancecolor\Cart\CartRequest;
use Dancecolor\Cart\InvalidCart;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CartRequestTest extends TestCase
{
    private const PRODUCTS = ['shaker' => ['price' => 1000]];
    private const VALID_ITEM = '{"productId":"shaker","quantity":1}';

    public function testRepeatsMergeAndPromoCodeIsNormalized(): void
    {
        $request = CartRequest::fromJson(
            '{"items":[{"productId":"shaker","quantity":600},{"productId":"shaker","quantity":400}],'
            . '"registered":true,"deliveryType":"express","promoCode":" save5 "}',
            self::PRODUCTS,
        );

        self::assertSame(['shaker' => 1000], $request->quantities);
        self::assertTrue($request->registered);
        self::assertSame('express', $request->deliveryType);
        self::assertSame('SAVE5', $request->promoCode);
    }

    public function testBlankPromoCodeIsAbsent(): void
    {
        $json = '{"items":[' . self::VALID_ITEM . '],"registered":false,"deliveryType":"standard","promoCode":" "}';
        self::assertNull(CartRequest::fromJson($json, self::PRODUCTS)->promoCode);
    }

    public function testMalformedJsonHasSeparateError(): void
    {
        $this->expectException(JsonException::class);
        CartRequest::fromJson('{"items":', self::PRODUCTS);
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidRequestIdentifiesField(string $json, ?string $field): void
    {
        try {
            CartRequest::fromJson($json, self::PRODUCTS);
            self::fail('Expected validation to fail.');
        } catch (InvalidCart $exception) {
            self::assertSame($field, $exception->field);
        }
    }

    public static function invalidRequests(): iterable
    {
        yield 'scalar root' => ['null', null];
        yield 'list root' => ['[]', null];
        yield 'object instead of list' => ['{"items":{"0":' . self::VALID_ITEM . '}}', 'items'];
        yield 'empty list' => ['{"items":[]}', 'items'];

        $body = '{"items":[%s],"registered":false,"deliveryType":"standard"}';
        yield 'non-object item' => [sprintf($body, '[]'), 'items[0]'];
        yield 'unknown product' => [sprintf($body, '{"productId":"gift-sample","quantity":1}'), 'items[0].productId'];
        foreach (['0', '-1', '1.5', '2.0', '"2"'] as $quantity) {
            yield "quantity $quantity" => [
                sprintf($body, '{"productId":"shaker","quantity":' . $quantity . '}'),
                'items[0].quantity',
            ];
        }
        yield 'limit exceeded by duplicate' => [
            sprintf($body, '{"productId":"shaker","quantity":600},{"productId":"shaker","quantity":401}'),
            'items[1].quantity',
        ];
        yield 'bad registration flag' => [
            '{"items":[' . self::VALID_ITEM . '],"registered":1,"deliveryType":"standard"}',
            'registered',
        ];
        yield 'bad delivery type' => [
            '{"items":[' . self::VALID_ITEM . '],"registered":false,"deliveryType":"pickup"}',
            'deliveryType',
        ];
        yield 'bad promo code' => [
            '{"items":[' . self::VALID_ITEM . '],"registered":false,"deliveryType":"standard","promoCode":42}',
            'promoCode',
        ];
    }
}
