<?php

declare(strict_types=1);

// Corre antes que un ejemplo del README o de examples/ (auto_prepend_file), en otro proceso: el
// ejemplo queda como está escrito, con su «new RayaClient()», y habla con un MockApi. Lo usa
// ReadmeTest::runOffline(). Nada sale a la red.
//
//   php -d auto_prepend_file=tests/Support/offline-script.php -d rayacash.offline=<archivo> …
//
// El archivo es un JSON con las respuestas, en orden: [{"status": 200, "json": {…}}, …]. Cuando el
// ejemplo termina (también con exit), queda con lo que mandó y con cuántas respuestas sobraron:
//
//   {"requests": [{"method", "target" (la ruta con su query), "body", "key"}, …], "pending": 0}
//
// Una request sin respuesta corta el ejemplo con «Request inesperada: GET …».

use RayaCash\Internal\Transport;
use RayaCash\Tests\Support\Fixtures;
use RayaCash\Tests\Support\MockApi;
use RayaCash\Tests\Support\RecordedRequest;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// En una función: el ejemplo arranca sin variables de más.
(static function (): void {
    $file = get_cfg_var('rayacash.offline');
    if (!is_string($file)) {
        throw new RuntimeException('Falta -d rayacash.offline=<archivo>.');
    }
    /** @var list<\stdClass&object{status: int, json: mixed}> $replies */
    $replies = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
    $api = new MockApi();
    foreach ($replies as $reply) {
        $api->add($reply->status, $reply->json);
    }
    Transport::$factory = static fn(): MockApi => $api;
    putenv('RAYA_SECRET_KEY=' . Fixtures::TEST_KEY);

    register_shutdown_function(static function () use ($api, $file): void {
        $requests = array_map(
            static fn(RecordedRequest $request): array => [
                'method' => $request->method,
                'target' => substr($request->url, (int) strpos($request->url, '/v1/')),
                'body' => $request->body,
                'key' => $request->header('Idempotency-Key'),
            ],
            $api->requests,
        );
        $result = ['requests' => $requests, 'pending' => $api->pending()];
        file_put_contents($file, json_encode($result, JSON_THROW_ON_ERROR));
    });
})();
