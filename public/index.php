<?php

declare(strict_types=1);

use Dancecolor\Cart\CartCalculator;
use Dancecolor\Cart\CartRequest;
use Dancecolor\Cart\InvalidCart;

require dirname(__DIR__) . '/vendor/autoload.php';

function respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

function respondError(int $status, string $code, string $message, ?string $field = null): void
{
    $error = ['code' => $code, 'message' => $message];
    if ($field !== null) {
        $error['field'] = $field;
    }
    respond($status, ['error' => $error]);
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/api/cart/calculate') {
    respondError(404, 'not_found', 'Запрошенный маршрут не найден.');
    return;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respondError(405, 'method_not_allowed', 'Для расчёта корзины используйте метод POST.');
    return;
}

try {
    $catalog = json_decode(file_get_contents(dirname(__DIR__) . '/data/catalog.json'), true, flags: JSON_THROW_ON_ERROR);
    $json = file_get_contents('php://input');

    try {
        $request = CartRequest::fromJson($json, $catalog['products']);
    } catch (JsonException) {
        respondError(400, 'invalid_json', 'В теле запроса нарушен синтаксис JSON.');
        return;
    }

    $calculator = new CartCalculator($catalog);
    $result = $calculator->calculate(
        $request->quantities,
        $request->registered,
        $request->deliveryType,
        $request->promoCode,
        new DateTimeImmutable(),
    );
    respond(200, $result);
} catch (InvalidCart $error) {
    respondError(422, 'invalid_cart', $error->getMessage(), $error->field);
} catch (Throwable $error) {
    error_log((string) $error);
    respondError(500, 'internal_error', 'Не удалось рассчитать стоимость корзины.');
}
