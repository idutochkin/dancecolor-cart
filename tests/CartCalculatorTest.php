<?php

declare(strict_types=1);

use Dancecolor\Cart\CartCalculator;
use Dancecolor\Cart\CartRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CartCalculatorTest extends TestCase
{
    private const DURING_PROMOTION = '2026-12-07T12:00:00+03:00';

    private array $catalog;

    protected function setUp(): void
    {
        $this->catalog = json_decode(
            file_get_contents(__DIR__ . '/../data/catalog.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function testReferenceCartMatchesSpecification(): void
    {
        $spec = file_get_contents(__DIR__ . '/../SPEC.md');
        preg_match_all('/```json\R(.*?)\R```/s', $spec, $examples);
        [$payload, $expected] = $examples[1];
        $request = CartRequest::fromJson($payload, $this->catalog['products']);
        $actual = (new CartCalculator($this->catalog))->calculate(
            $request->quantities,
            $request->registered,
            $request->deliveryType,
            $request->promoCode,
            new DateTimeImmutable(self::DURING_PROMOTION),
        );

        self::assertSame(json_decode($expected, true, flags: JSON_THROW_ON_ERROR), $actual);
    }

    public function testCategoryInheritanceAndRegistration(): void
    {
        self::assertSame(800, $this->calculate(['shaker' => 1])['itemsTotal']);
        self::assertSame(760, $this->calculate(['shaker' => 1], registered: true)['itemsTotal']);

        // У товара с унаследованной скидкой 20% появляется видимая акция на 10%.
        $this->catalog['products']['shaker']['categories'][] = 'sportswear';
        self::assertSame(800, $this->calculate(['shaker' => 1])['itemsTotal']);
    }

    public function testHiddenParentDoesNotBlockVisibleAncestorsOrChildren(): void
    {
        $this->catalog['categories']['accessories']['parent'] = 'clearance';
        $this->catalog['categories']['clearance']['parent'] = 'nutrition';
        self::assertSame(800, $this->calculate(['shaker' => 1])['itemsTotal']);

        $this->catalog['categories']['accessories']['promotion'] = [
            'percent' => 25, 'startsOn' => '2026-12-01', 'endsOn' => '2026-12-31',
        ];
        self::assertSame(750, $this->calculate(['shaker' => 1])['itemsTotal']);
    }

    #[DataProvider('promotionBoundaries')]
    public function testPromotionDatesUseMoscow(string $instant, string $status, int $lineTotal): void
    {
        $result = $this->calculate(['shaker' => 1], code: 'SAVE5', instant: $instant);

        self::assertSame($status, $result['promo']['status']);
        self::assertSame($lineTotal, $result['itemsTotal']);
    }

    public static function promotionBoundaries(): array
    {
        return [
            'до начала акции' => ['2026-11-30T20:59:59Z', 'inactive', 1000],
            'в начале акции' => ['2026-11-30T21:00:00Z', 'applied', 760],
            'в конце акции' => ['2026-12-31T20:59:59.999999Z', 'applied', 760],
            'после окончания акции' => ['2026-12-31T21:00:00Z', 'inactive', 1000],
        ];
    }

    public function testLineRoundingAndPromoPrecision(): void
    {
        $this->catalog['products']['shaker']['price'] = 10;
        $this->catalog['products']['shaker']['categories'] = [];

        self::assertSame(29, $this->calculate(['shaker' => 3], registered: true)['itemsTotal']);
        self::assertSame(9, $this->calculate(['shaker' => 1], registered: true, code: 'SAVE5')['itemsTotal']);
    }

    #[DataProvider('minimumBoundaries')]
    public function testMinimumUsesRoundedLineWithoutDelivery(int $price, string $status, int $total): void
    {
        $this->catalog['products']['shaker']['price'] = $price;

        $result = $this->calculate(['shaker' => 1], registered: true, code: 'START10');

        self::assertSame($status, $result['promo']['status']);
        self::assertSame($total, $result['itemsTotal']);
        self::assertSame(300, $result['delivery']['cost']);
    }

    public static function minimumBoundaries(): array
    {
        return [
            '2499,64 ₽ округляется до порога' => [3289, 'applied', 2250],
            '2498,88 ₽ округляется до суммы на рубль ниже порога' => [3288, 'minimum_not_met', 2499],
        ];
    }

    public function testPromoStatusesAndValidationOrder(): void
    {
        self::assertNull($this->calculate(['shaker' => 1])['promo']);
        self::assertSame('unknown', $this->calculate(['shaker' => 1], code: 'UNKNOWN')['promo']['status']);
        self::assertSame('inactive', $this->calculate(
            ['shaker' => 1], code: 'START10', instant: '2027-01-01T00:00:00+03:00',
        )['promo']['status']);
    }

    #[DataProvider('deliveryBoundaries')]
    public function testDeliveryAndGiftThreshold(
        int $subtotal,
        string $deliveryType,
        int $deliveryCost,
        ?array $gift,
    ): void {
        $this->catalog['products']['shaker']['price'] = $subtotal;
        $this->catalog['products']['shaker']['categories'] = [];

        $result = $this->calculate(['shaker' => 1], deliveryType: $deliveryType);

        self::assertSame($gift, $result['gift']);
        self::assertSame($deliveryCost, $result['delivery']['cost']);
        self::assertSame($subtotal + $deliveryCost, $result['total']);
        self::assertSame([['sellerId' => 'nutrition', 'amount' => $result['total']]], $result['payments']);
    }

    public static function deliveryBoundaries(): array
    {
        $gift = ['productId' => 'gift-sample', 'quantity' => 1, 'total' => 0];
        return [
            'на рубль ниже порога' => [2999, 'standard', 300, null],
            'ровно на пороге' => [3000, 'standard', 0, $gift],
            'экспресс-доставка ровно на пороге' => [3000, 'express', 600, $gift],
        ];
    }

    public function testZeroSubtotalAssignsDeliveryToFirstSeller(): void
    {
        $this->catalog['promoCodes']['SAVE5']['percent'] = 100;
        $result = $this->calculate(['shaker' => 1, 'shirt' => 1], code: 'SAVE5', deliveryType: 'express');

        self::assertSame(0, $result['itemsTotal']);
        self::assertSame(600, $result['total']);
        self::assertSame([
            ['sellerId' => 'merch', 'amount' => 600],
            ['sellerId' => 'nutrition', 'amount' => 0],
        ], $result['payments']);
    }

    private function calculate(
        array $quantities,
        bool $registered = false,
        ?string $code = null,
        string $deliveryType = 'standard',
        string $instant = self::DURING_PROMOTION,
    ): array {
        return (new CartCalculator($this->catalog))->calculate(
            $quantities, $registered, $deliveryType, $code, new DateTimeImmutable($instant),
        );
    }
}
