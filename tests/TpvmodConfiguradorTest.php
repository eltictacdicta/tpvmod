<?php
declare(strict_types=1);
/**
 * This file is part of tpvmod.
 * Copyright (C) 2026 Javier Trujillo <mistertekcom@gmail.com>
 */

namespace Tests\Tpvmod;

use PHPUnit\Framework\TestCase;

/**
 * El TPV consume el configurador de catalogo_core (configurador-opcionales CFG-13).
 */
final class TpvmodConfiguradorTest extends TestCase
{
    protected function setUp(): void
    {
        require_once FS_FOLDER . '/plugins/tpvmod/lib/tpvmod_opcionales.php';
    }

    private function nodo(int $id, string $codigo, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'codigo' => $codigo, 'codigo_externo' => null, 'nombre' => $codigo, 'descripcion' => '',
            'visible' => true, 'obligatorio' => false, 'deshabilitado' => false, 'preseleccionado' => false,
            'cantidad_min' => 1, 'cantidad_max' => 1, 'precio' => 10.0, 'cantidad' => 0,
        ];
    }

    public function test_engine_result_is_mapped_to_the_tpv_payload(): void
    {
        $payload = tpvmod_payload_desde_configurador([
            'grupos' => [
                ['id' => 1, 'codigo' => 'COL', 'codigo_externo' => null, 'nombre' => 'Colores', 'exclusivo' => true,
                    'visible' => true, 'obligatorio' => true, 'deshabilitado' => false, 'opcionales' => [
                        $this->nodo(10, 'ROJO', ['descripcion' => 'Rojo intenso']),
                        $this->nodo(11, 'AZUL', ['visible' => false]),
                        $this->nodo(12, 'VERDE', ['deshabilitado' => true, 'preseleccionado' => true]),
                    ]],
                ['id' => 2, 'codigo' => 'OCULTO', 'codigo_externo' => null, 'nombre' => 'Oculto', 'exclusivo' => false,
                    'visible' => false, 'obligatorio' => false, 'deshabilitado' => false, 'opcionales' => [$this->nodo(20, 'X')]],
                ['id' => 3, 'codigo' => 'VACIO', 'codigo_externo' => null, 'nombre' => 'Vacío', 'exclusivo' => false,
                    'visible' => true, 'obligatorio' => false, 'deshabilitado' => false, 'opcionales' => [$this->nodo(30, 'Y', ['visible' => false])]],
            ],
            'sueltos' => [$this->nodo(40, 'ALF', ['obligatorio' => true])],
            'errores' => [['codigo' => 'obligatorio_sin_elegir', 'id_grupo' => 1, 'id_opcional' => 0, 'mensaje' => 'm']],
            'valido' => false,
        ], 'FAM');

        $this->assertSame('FAM', $payload['codfamilia']);
        $this->assertFalse($payload['valido']);
        $this->assertCount(1, $payload['errores']);
        $this->assertSame([1], array_column($payload['grupos'], 'id'), 'hidden groups and groups without visible options are dropped');
        $grupo = $payload['grupos'][0];
        $this->assertTrue($grupo['obligatorio']);
        $this->assertSame([10, 12], array_column($grupo['opcionales'], 'id'), 'hidden options are dropped');
        $this->assertSame('Rojo intenso', $grupo['opcionales'][0]['descripcion']);
        $this->assertSame('VERDE', $grupo['opcionales'][1]['descripcion'], 'falls back to the name');
        $this->assertSame(1, $grupo['opcionales'][0]['grupo_id']);
        $this->assertTrue($grupo['opcionales'][0]['grupo_exclusivo']);
        $this->assertTrue($grupo['opcionales'][1]['deshabilitado']);
        $this->assertTrue($grupo['opcionales'][1]['preseleccionado']);

        $suelto = $payload['sueltos'][0];
        $this->assertNull($suelto['grupo_id']);
        $this->assertFalse($suelto['grupo_exclusivo']);
        $this->assertTrue($suelto['obligatorio']);
    }

    public function test_request_selection_is_parsed_safely(): void
    {
        $this->assertSame([
            ['id_grupo' => 1, 'id_opcional' => 10, 'cantidad' => 1],
            ['id_grupo' => 0, 'id_opcional' => 40, 'cantidad' => 0],
        ], tpvmod_seleccion_desde_request(['1_10' => '1', '0_40' => '-3', 'x_1' => '1', 'basura' => '2']));
        $this->assertSame([], tpvmod_seleccion_desde_request('no-array'));
    }

    public function test_server_validation_runs_through_the_engine(): void
    {
        $src = (string) file_get_contents(FS_FOLDER . '/plugins/tpvmod/lib/tpvmod_opcionales.php');
        $body = substr($src, (int) strpos($src, 'function tpvmod_validate_obligatorios_post'));

        $this->assertStringContainsString("['obligatorio_sin_elegir', 'exclusivo_multiple', 'no_disponible', 'cantidad_fuera_de_rango', 'cantidad_grupo_fuera_de_rango']", $body);
        $this->assertStringContainsString('tpvmod_opcionales_for_articulo((string) $referencia, 0.0, null, null, $seleccion)', $body);
    }

    public function test_modal_refetches_with_the_line_selection(): void
    {
        $js = (string) file_get_contents(FS_FOLDER . '/plugins/tpvmod/view/js/tpvmod.js');

        $this->assertStringContainsString('tpvmod_seleccion_linea(parentUid)', $js);
        $this->assertMatchesRegularExpression('/function tpvmod_pick_opcional[\s\S]*?tpvmod_refrescar_opcionales_modal\(parentUid\);/', $js);
        $this->assertStringContainsString("off ? ' disabled aria-disabled=\"true\"'", $js);
    }

    public function test_units_per_option_are_line_quantity_over_product_quantity(): void
    {
        $src = (string) file_get_contents(FS_FOLDER . '/plugins/tpvmod/lib/tpvmod_opcionales.php');
        $body = substr($src, (int) strpos($src, 'function tpvmod_validate_obligatorios_post'));

        $this->assertStringContainsString('max(1, (int) round($lineQty / $currentQty))', $body);
        $this->assertStringContainsString("'cantidad_grupo_fuera_de_rango'", $body, 'ranges are validated when saving');
    }

    public function test_modal_asks_units_and_lines_keep_a_multiplier(): void
    {
        $js = (string) file_get_contents(FS_FOLDER . '/plugins/tpvmod/view/js/tpvmod.js');

        $this->assertStringContainsString('id="tpvmod_opc_cant_', $js);
        $this->assertStringContainsString('data-opc-mult', $js);
        $this->assertStringContainsString("$('#cantidad_'+opNum).val(qty * mult);", $js, 'product quantity changes keep the units');
        $this->assertStringContainsString('Math.round(lineQty / parentQty)', $js, 'saved documents recover their units');
        $this->assertStringContainsString("sel['sel['+grupoId+'_'+opcionalId+']'] = parseInt($(this).attr('data-opc-mult'), 10) || 1;", $js);
    }

    public function test_group_unit_range_reaches_the_payload(): void
    {
        $payload = tpvmod_payload_desde_configurador([
            'grupos' => [['id' => 5, 'codigo' => 'B', 'codigo_externo' => null, 'nombre' => 'Baldas', 'exclusivo' => true,
                'visible' => true, 'obligatorio' => true, 'deshabilitado' => false, 'cantidad_min' => 1, 'cantidad_max' => 6,
                'opcionales' => [$this->nodo(51, 'A', ['cantidad_max' => 6])]]],
            'sueltos' => [],
        ], '');

        $this->assertSame([1, 6], [$payload['grupos'][0]['cantidad_min'], $payload['grupos'][0]['cantidad_max']]);
        $this->assertSame(6, $payload['grupos'][0]['opcionales'][0]['cantidad_max']);
    }
}
