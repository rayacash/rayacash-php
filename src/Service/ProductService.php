<?php

declare(strict_types=1);

namespace RayaCash\Service;

use RayaCash\Internal\Encoding;
use RayaCash\Internal\Params;
use RayaCash\Internal\RequestOptions;
use RayaCash\Internal\Requestor;
use RayaCash\ListObject;
use RayaCash\Product;

/**
 * `$client->products`: lo que vendés con tus links de pago (`$client->paymentLinks`), con su
 * nombre, su precio, su descripción y su imagen. Cada producto va en los links que quieras, y si
 * lo cambiás, cambia en todos. Para cobrar algo puntual no hace falta crear uno: un link también
 * acepta ítems sueltos.
 *
 * Con tu clave secreta (raya_sk_live_…), desde tu servidor. Todavía no están disponibles en un
 * sandbox: con una clave de prueba (raya_sk_test_…), cada llamada da PermissionDeniedException con
 * getErrorCode() === 'SANDBOX_NOT_SUPPORTED'.
 *
 * Un producto que no existe o no es tuyo (también un id que no es prod_…) da NotFoundException con
 * getErrorCode() === 'PRODUCT_NOT_FOUND'.
 *
 * @final
 */
class ProductService
{
    private const PATH = '/v1/products';

    // En el orden de la API: el body…
    private const CREATE_PARAMS = ['name', 'unit_price', 'description', 'image_url'];
    private const UPDATE_PARAMS = ['name', 'unit_price', 'description', 'image_url', 'status'];
    // …y la query.
    private const LIST_PARAMS = ['status', 'limit', 'cursor'];

    /** @internal Lo arma RayaClient (o el estilo global). */
    public function __construct(private readonly Requestor $requestor) {}

    /**
     * Crea un producto (POST /v1/products). Vuelve active, listo para un link:
     * `$client->paymentLinks->create(['items' => [['product' => $product->id]]])`.
     *
     * La imagen de image_url la bajamos y la guardamos en nuestro CDN en segundo plano: hasta
     * entonces, image_url vuelve en null. Si no la pudimos usar, el producto queda sin imagen.
     *
     * Si tu cuenta todavía no tiene un negocio (Configuración › Negocio), da
     * PermissionDeniedException con getErrorCode() === 'MERCHANT_NOT_CONFIGURED'. Si llegaste al
     * máximo de productos (los archivados también cuentan) o de imágenes por día,
     * UnprocessableEntityException con getErrorCode() === 'LIMIT_EXCEEDED' y, en
     * getData()['limit'], products o product_images.
     *
     * Antes de mandar nada fallan un parámetro que no es de la API y un unit_price que no es un
     * monto (también si falta). Los largos, el rango del precio y la URL los valida la API
     * (PARAMETER_MISSING o PARAMETER_INVALID, con el campo en getParam()).
     *
     * La idempotency_key es opcional pero recomendada: guardala con tu producto y reusala si
     * reintentás. Si no la pasás, generamos una que protege los reintentos de esta llamada.
     *
     * @param array{
     *     name: string,
     *     unit_price: int|float|string|\Stringable,
     *     description?: string|null,
     *     image_url?: string|null,
     * } $params name, qué vendés: hasta 120 caracteres, en una línea. unit_price, el precio de
     *     cada unidad, en pesos, hasta 2 decimales, desde 1. description, hasta 500 caracteres.
     *     image_url, la URL https:// pública de una imagen JPG o PNG.
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function create(array $params, #[\SensitiveParameter] array $options = []): Product
    {
        Params::arguments('products->create', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'products->create',
            $params,
            self::CREATE_PARAMS,
            "['name' => 'Remera negra', 'unit_price' => 15000]",
        );
        $body = [
            'name' => $values['name'] ?? null,
            'unit_price' => Encoding::canonicalAmount($values['unit_price'] ?? null, 'unit_price'),
            'description' => $values['description'] ?? null,
            'image_url' => $values['image_url'] ?? null,
        ];
        return $this->requestor->requestAs(
            Product::class,
            'POST',
            self::PATH,
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    /**
     * Un producto tuyo (GET /v1/products/:id). Si no existe o no es tuyo, da NotFoundException con
     * getErrorCode() === 'PRODUCT_NOT_FOUND'.
     *
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function retrieve(string $productId, #[\SensitiveParameter] array $options = []): Product
    {
        Params::arguments('products->retrieve', func_num_args(), ['productId', 'options']);
        return $this->requestor->requestAs(
            Product::class,
            'GET',
            self::path($productId),
            options: RequestOptions::check($options),
        );
    }

    /**
     * Tus productos, del más nuevo al más viejo (GET /v1/products).
     *
     * Devuelve una página. Para recorrer todos: `foreach ($page->autoPagingIter() as $product)`.
     *
     * @param array{
     *     status?: 'active'|'archived'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params status, active o archived (sin él, los dos); limit va de 1 a 100 (por defecto,
     *     20); cursor es el next_cursor de la página anterior.
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<Product>
     * @throws \RayaCash\Exception\RayaException
     */
    public function list(array $params = [], #[\SensitiveParameter] array $options = []): ListObject
    {
        Params::arguments('products->list', func_num_args(), ['params', 'options']);
        $values = Params::check(
            'products->list',
            $params,
            self::LIST_PARAMS,
            "['status' => 'active']",
        );
        $filters = [];
        foreach (self::LIST_PARAMS as $name) {
            $filters[$name] = $values[$name] ?? null;
        }
        $query = Encoding::query($filters);
        $opts = RequestOptions::check($options);
        /** @var ListObject<Product> $page */
        $page = $this->requestor->requestList(self::PATH, $query, $opts);
        return $page;
    }

    /**
     * Cambia un producto, lo archiva o lo vuelve a activar (POST /v1/products/:id): solo lo que
     * mandás. Un null es como no mandarlo; para borrar description o image_url, mandá ''.
     *
     * El nombre, la descripción, el precio y la imagen nuevos llegan a todos los links que tienen
     * el producto. Lo que ya te pagaron no cambia, y las suscripciones activas pagan el precio
     * nuevo desde la próxima cuota, después de que les avisamos por email.
     *
     * Si mandás un image_url y llegaste al máximo de imágenes por día, da
     * UnprocessableEntityException con getErrorCode() === 'LIMIT_EXCEEDED' y no cambia nada.
     *
     * Un producto no se elimina: con status en archived ya no se puede poner en links nuevos (los
     * que lo tienen siguen andando), y con active, sí. La idempotency_key es opcional pero
     * recomendada.
     *
     * @param array{
     *     name?: string|null,
     *     unit_price?: int|float|string|\Stringable|null,
     *     description?: string|null,
     *     image_url?: string|null,
     *     status?: 'active'|'archived'|null,
     * } $params Con las mismas reglas que al crear. Con un image_url nuevo, sigue la imagen
     *     anterior hasta que procesamos la nueva.
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @throws \RayaCash\Exception\RayaException
     */
    public function update(
        string $productId,
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Product {
        Params::arguments('products->update', func_num_args(), ['productId', 'params', 'options']);
        $values = Params::check(
            'products->update',
            $params,
            self::UPDATE_PARAMS,
            "['unit_price' => 18000]",
        );
        $unitPrice = $values['unit_price'] ?? null;
        // Un null no cambia nada: no viaja (sin ninguno, el body es {}). Un '' sí: borra el valor.
        $body = [
            'name' => $values['name'] ?? null,
            'unit_price' => $unitPrice === null
                ? null
                : Encoding::canonicalAmount($unitPrice, 'unit_price'),
            'description' => $values['description'] ?? null,
            'image_url' => $values['image_url'] ?? null,
            'status' => $values['status'] ?? null,
        ];
        return $this->requestor->requestAs(
            Product::class,
            'POST',
            self::path($productId),
            body: $body,
            options: RequestOptions::check($options),
        );
    }

    private static function path(string $productId): string
    {
        return self::PATH . '/' . Encoding::pathId('productId', $productId);
    }
}
