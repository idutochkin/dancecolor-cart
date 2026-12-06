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
            self::fail('Ожидалась ошибка проверки запроса.');
        } catch (InvalidCart $exception) {
            self::assertSame($field, $exception->field);
        }
    }

    public static function invalidRequests(): iterable
    {
        yield 'корень JSON равен null' => ['null', null];
        yield 'массив в корне JSON' => ['[]', null];
        yield 'объект вместо массива позиций' => ['{"items":{"0":' . self::VALID_ITEM . '}}', 'items'];
        yield 'пустой массив позиций' => ['{"items":[]}', 'items'];

        $body = '{"items":[%s],"registered":false,"deliveryType":"standard"}';
        yield 'массив вместо объекта позиции' => [sprintf($body, '[]'), 'items[0]'];
        yield 'неизвестный товар' => [sprintf($body, '{"productId":"gift-sample","quantity":1}'), 'items[0].productId'];
        foreach (['0', '-1', '1.5', '2.0', '"2"'] as $quantity) {
            yield "недопустимое количество $quantity" => [
                sprintf($body, '{"productId":"shaker","quantity":' . $quantity . '}'),
                'items[0].quantity',
            ];
        }
        yield 'повтор товара превышает лимит количества' => [
            sprintf($body, '{"productId":"shaker","quantity":600},{"productId":"shaker","quantity":401}'),
            'items[1].quantity',
        ];
        yield 'недопустимый признак регистрации' => [
            '{"items":[' . self::VALID_ITEM . '],"registered":1,"deliveryType":"standard"}',
            'registered',
        ];
        yield 'недопустимый тип доставки' => [
            '{"items":[' . self::VALID_ITEM . '],"registered":false,"deliveryType":"pickup"}',
            'deliveryType',
        ];
        yield 'недопустимый тип промокода' => [
            '{"items":[' . self::VALID_ITEM . '],"registered":false,"deliveryType":"standard","promoCode":42}',
            'promoCode',
        ];
    }
}
