<?php
/**
 * This file is part of tpvmod.
 * Copyright (C) 2026 Javier Trujillo <mistertekcom@gmail.com>
 *
 * Precio de venta del TPV a partir de la tarifa por defecto de catalogo_core.
 *
 * El precio vigente de un artículo vive en `tarif_articulo_precios` para la
 * tarifa marcada `por_defecto`; `articulos.pvp` es solo el respaldo cuando el
 * artículo no tiene fila en esa tarifa. Las tarifas legacy de grupo de
 * clientes (`tarifa::set_precios()`) se aplican después, sobre este precio.
 */

require_once __DIR__ . '/tpvmod_opcionales.php';

/**
 * Código de la tarifa por defecto, o '' si no hay ninguna.
 */
function tpvmod_codtarifa_defecto(?object $tarifaModel = null): string
{
    if ($tarifaModel === null) {
        if (!tpvmod_has_catalogo_core()) {
            return '';
        }

        require_once FS_FOLDER . '/plugins/catalogo_core/model/tarif_tarifa.php';
        $tarifaModel = new \FSFramework\model\tarif_tarifa();
    }

    $default = $tarifaModel->get_default();

    return $default ? trim((string) $default->codtarifa) : '';
}

/**
 * Sustituye `pvp` de cada artículo por su precio en la tarifa por defecto.
 *
 * Los artículos sin fila en la tarifa conservan su `pvp`. Una sola consulta
 * para toda la lista.
 *
 * @param iterable<object> $articulos objetos con `referencia` y `pvp`
 */
function tpvmod_aplicar_precios_tarifa_defecto(
    iterable $articulos,
    ?object $tarifaModel = null,
    ?object $precioModel = null
): void {
    $porReferencia = [];
    foreach ($articulos as $articulo) {
        if (isset($articulo->referencia) && (string) $articulo->referencia !== '') {
            $porReferencia[(string) $articulo->referencia][] = $articulo;
        }
    }

    if ($porReferencia === []) {
        return;
    }

    $codtarifa = tpvmod_codtarifa_defecto($tarifaModel);
    if ($codtarifa === '') {
        return;
    }

    if ($precioModel === null) {
        require_once FS_FOLDER . '/plugins/catalogo_core/model/tarif_articulo_precio.php';
        $precioModel = new \FSFramework\model\tarif_articulo_precio();
    }

    $precios = $precioModel->all_for_referencias(array_map('strval', array_keys($porReferencia)), $codtarifa);

    foreach ($porReferencia as $referencia => $lista) {
        if (!isset($precios[$referencia]) || !array_key_exists('precio', $precios[$referencia])) {
            continue;
        }

        $precio = (float) $precios[$referencia]['precio'];
        foreach ($lista as $articulo) {
            $articulo->pvp = $precio;
        }
    }
}
