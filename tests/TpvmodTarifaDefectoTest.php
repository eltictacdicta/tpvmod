<?php
declare(strict_types=1);
/**
 * This file is part of tpvmod.
 * Copyright (C) 2026 Javier Trujillo <mistertekcom@gmail.com>
 */

namespace Tests\Tpvmod;

use PHPUnit\Framework\TestCase;

final class TpvmodTarifaDefectoTest extends TestCase
{
    protected function setUp(): void
    {
        require_once FS_FOLDER . '/plugins/tpvmod/lib/tpvmod_tarifa.php';
    }

    private function tarifaModel(?string $codtarifa): object
    {
        return new class($codtarifa) {
            public function __construct(private ?string $codtarifa)
            {
            }

            public function get_default()
            {
                if ($this->codtarifa === null) {
                    return false;
                }

                return (object) ['codtarifa' => $this->codtarifa];
            }
        };
    }

    /**
     * @param array<string, float> $precios
     */
    private function precioModel(array $precios): object
    {
        return new class($precios) {
            /** @var list<array{refs: array, codtarifa: string}> */
            public array $calls = [];

            public function __construct(private array $precios)
            {
            }

            public function all_for_referencias(array $refs, string $codtarifa): array
            {
                $this->calls[] = ['refs' => $refs, 'codtarifa' => $codtarifa];
                $map = [];
                foreach ($refs as $ref) {
                    if (array_key_exists($ref, $this->precios)) {
                        $map[$ref] = ['precio' => $this->precios[$ref], 'activo' => true];
                    }
                }

                return $map;
            }
        };
    }

    private function articulo(string $referencia, float $pvp): object
    {
        return (object) ['referencia' => $referencia, 'pvp' => $pvp];
    }

    public function testReplacesPvpWithDefaultTarifaPrice(): void
    {
        $a = $this->articulo('REF1', 0.0);
        $b = $this->articulo('REF2', 10.0);
        $precios = $this->precioModel(['REF1' => 1234.5, 'REF2' => 99.0]);

        tpvmod_aplicar_precios_tarifa_defecto([$a, $b], $this->tarifaModel('DEF'), $precios);

        $this->assertSame(1234.5, $a->pvp);
        $this->assertSame(99.0, $b->pvp);
        $this->assertCount(1, $precios->calls, 'una sola consulta para toda la lista');
        $this->assertSame('DEF', $precios->calls[0]['codtarifa']);
        $this->assertSame(['REF1', 'REF2'], $precios->calls[0]['refs']);
    }

    public function testKeepsPvpWhenArticleHasNoRowInTarifa(): void
    {
        $a = $this->articulo('SINFILA', 42.0);

        tpvmod_aplicar_precios_tarifa_defecto([$a], $this->tarifaModel('DEF'), $this->precioModel([]));

        $this->assertSame(42.0, $a->pvp);
    }

    public function testZeroPriceRowIsAppliedAsIs(): void
    {
        $a = $this->articulo('CERO', 42.0);

        tpvmod_aplicar_precios_tarifa_defecto([$a], $this->tarifaModel('DEF'), $this->precioModel(['CERO' => 0.0]));

        $this->assertSame(0.0, $a->pvp);
    }

    public function testNoDefaultTarifaLeavesPricesUntouched(): void
    {
        $a = $this->articulo('REF1', 5.0);
        $precios = $this->precioModel(['REF1' => 100.0]);

        tpvmod_aplicar_precios_tarifa_defecto([$a], $this->tarifaModel(null), $precios);

        $this->assertSame(5.0, $a->pvp);
        $this->assertSame([], $precios->calls);
    }

    public function testEmptyListDoesNotQuery(): void
    {
        $precios = $this->precioModel([]);

        tpvmod_aplicar_precios_tarifa_defecto([], $this->tarifaModel('DEF'), $precios);

        $this->assertSame([], $precios->calls);
    }

    public function testNumericReferenciasAndDuplicatesAreHandled(): void
    {
        $a = $this->articulo('1001', 0.0);
        $b = $this->articulo('1001', 0.0);
        $precios = $this->precioModel(['1001' => 7.25]);

        tpvmod_aplicar_precios_tarifa_defecto([$a, $b], $this->tarifaModel('DEF'), $precios);

        $this->assertSame(7.25, $a->pvp);
        $this->assertSame(7.25, $b->pvp);
        $this->assertSame(['1001'], $precios->calls[0]['refs']);
    }

    public function testGroupTarifaFormulaAppliesOverDefaultTarifaPrice(): void
    {
        require_once FS_FOLDER . '/plugins/catalogo_core/model/core/tarifa.php';

        $articulo = new class {
            public $referencia = 'REF1';
            public $pvp = 0.0;
            public $dtopor = 0.0;

            public function preciocoste()
            {
                return 0.0;
            }
        };

        tpvmod_aplicar_precios_tarifa_defecto(
            [$articulo],
            $this->tarifaModel('DEF'),
            $this->precioModel(['REF1' => 200.0])
        );

        // Tarifa legacy de grupo: -10 % y -5 € sobre PVP (fórmula, no descuento).
        $tarifa = (new \ReflectionClass(\FSFramework\model\tarifa::class))->newInstanceWithoutConstructor();
        $tarifa->codtarifa = 'G1';
        $tarifa->nombre = 'Grupo';
        $tarifa->aplicar_a = 'pvp';
        $tarifa->mincoste = false;
        $tarifa->maxpvp = false;
        $tarifa->set_x(10.0);
        $tarifa->set_y(5.0);

        $lista = [$articulo];
        $tarifa->set_precios($lista);

        $this->assertEqualsWithDelta(175.0, $lista[0]->pvp, 0.0001);
    }
}
