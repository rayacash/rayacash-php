<?php

declare(strict_types=1);

namespace RayaCash;

use RayaCash\Internal\GlobalState;
use RayaCash\Internal\Params;
use RayaCash\Service\ProductService;

/**
 * Un producto: lo que vendés con tus links de pago (PaymentLink), con su precio. Lo creás una vez
 * y lo ponés en los links que quieras; si lo cambiás, cambia en todos. No se elimina: se archiva.
 *
 * Lo creás desde tu servidor, con tu clave secreta. status puede sumar valores: tu código tiene
 * que ignorarlos.
 *
 * @property-read string $id prod_ y 24 letras o números.
 * @property-read 'product' $object
 * @property-read 'active'|'archived' $status active: lo podés poner en un link nuevo. archived:
 *     no; los links que ya lo tienen siguen andando. Pueden sumarse valores.
 * @property-read string $name
 * @property-read string|null $description
 * @property-read int|float $unit_price El precio de cada unidad, en pesos.
 * @property-read string $currency Siempre 'ARS'.
 * @property-read string|null $image_url Su imagen, en nuestro CDN (nunca la URL que mandaste).
 *     null si no tiene o mientras la procesamos.
 * @property-read string $created_at Fecha ISO 8601 en UTC, como '2026-12-23T15:04:05Z'.
 * @property-read string|null $archived_at Cuándo lo archivaste. null si está active.
 */
final class Product extends RayaObject
{
    public const OBJECT_NAME = 'product';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';

    /**
     * Cambia este producto (o lo archiva), con el cliente del que vino (o con el estilo global, si
     * lo armaste a mano o lo deserializaste). Para borrar description o image_url, mandá ''.
     * Devuelve el producto actualizado: este objeto no cambia.
     *
     * @param array{
     *     name?: string|null,
     *     unit_price?: int|float|string|\Stringable|null,
     *     description?: string|null,
     *     image_url?: string|null,
     *     status?: 'active'|'archived'|null,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public function update(array $params, #[\SensitiveParameter] array $options = []): Product
    {
        Params::arguments('$product->update', func_num_args(), ['params', 'options']);
        $id = $this->rawValue('id');
        if (!is_string($id) || $id === '') {
            throw new \ValueError('Este Product no tiene id: no se puede actualizar.');
        }
        return (new ProductService($this->resolveRequestor()))->update($id, $params, $options);
    }

    // --- Estilo global (create/retrieve/list y updateById); ver ProductService. ---

    /**
     * Crea un producto, con tu clave secreta (RayaCash::setApiKey() o api_key). Ver
     * `$client->products->create()`.
     *
     * @param array{
     *     name: string,
     *     unit_price: int|float|string|\Stringable,
     *     description?: string|null,
     *     image_url?: string|null,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function create(
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Product {
        Params::arguments('Product::create', func_num_args(), ['params', 'options']);
        return (new ProductService(GlobalState::requestor()))->create($params, $options);
    }

    /**
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function retrieve(
        string $productId,
        #[\SensitiveParameter]
        array $options = [],
    ): Product {
        Params::arguments('Product::retrieve', func_num_args(), ['productId', 'options']);
        return (new ProductService(GlobalState::requestor()))->retrieve($productId, $options);
    }

    /**
     * @param array{
     *     status?: 'active'|'archived'|null,
     *     limit?: int|null,
     *     cursor?: string|null,
     * } $params
     * @param array{
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     * @return ListObject<Product>
     */
    public static function list(
        array $params = [],
        #[\SensitiveParameter]
        array $options = [],
    ): ListObject {
        Params::arguments('Product::list', func_num_args(), ['params', 'options']);
        return (new ProductService(GlobalState::requestor()))->list($params, $options);
    }

    /**
     * Cambia un producto por id (o lo archiva), con el estilo global. Desde un producto que ya
     * tenés, usá `$product->update()`.
     *
     * @param array{
     *     name?: string|null,
     *     unit_price?: int|float|string|\Stringable|null,
     *     description?: string|null,
     *     image_url?: string|null,
     *     status?: 'active'|'archived'|null,
     * } $params
     * @param array{
     *     idempotency_key?: string|null,
     *     api_key?: string|null,
     *     timeout?: int|float|null,
     *     max_network_retries?: int|null,
     * } $options
     */
    public static function updateById(
        string $productId,
        array $params,
        #[\SensitiveParameter]
        array $options = [],
    ): Product {
        Params::arguments(
            'Product::updateById',
            func_num_args(),
            ['productId', 'params', 'options'],
        );
        return (new ProductService(GlobalState::requestor()))->update(
            $productId,
            $params,
            $options,
        );
    }
}
