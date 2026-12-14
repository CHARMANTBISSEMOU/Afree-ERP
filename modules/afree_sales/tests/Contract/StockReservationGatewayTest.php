<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Contract;

use Afree\Sales\Application\Ports\ReservationRequest;
use Afree\Sales\Tests\Doubles\FakeStockReservationGateway;
use PHPUnit\Framework\TestCase;

final class StockReservationGatewayTest extends TestCase
{
    private function stock(): FakeStockReservationGateway
    {
        $stock = new FakeStockReservationGateway;
        $stock->setStock('org-a', 'p-1', '5');

        return $stock;
    }

    private function request(string $quantity, string $key = 'k1'): ReservationRequest
    {
        return new ReservationRequest('p-1', $quantity, 'unité', 'w-1', 'o-1', $key);
    }

    public function test_un_reessai_ne_reserve_pas_deux_fois(): void
    {
        $stock = $this->stock();
        $first = $stock->reserve('org-a', $this->request('3'));

        $this->assertSame($first, $stock->reserve('org-a', $this->request('3')));
        $this->assertSame(20000, $stock->availableUnits('org-a', 'p-1'));
    }

    public function test_stock_insuffisant(): void
    {
        $this->expectExceptionMessage('inventory.insufficient_stock');
        $this->stock()->reserve('org-a', $this->request('6'));
    }

    public function test_livraison_en_deux_fois_sans_double_sortie(): void
    {
        $stock = $this->stock();
        $reservation = $stock->reserve('org-a', $this->request('5'));
        $movement = $stock->commit('org-a', $reservation, '3', 'bl-1');

        $this->assertSame($movement, $stock->commit('org-a', $reservation, '3', 'bl-1'));
        $stock->commit('org-a', $reservation, '2', 'bl-2');
        $this->expectExceptionMessage('inventory.insufficient_reservation');
        $stock->commit('org-a', $reservation, '1', 'bl-3');
    }

    public function test_la_liberation_est_rejouable(): void
    {
        $stock = $this->stock();
        $reservation = $stock->reserve('org-a', $this->request('4'));
        $stock->release('org-a', $reservation, 'x');
        $stock->release('org-a', $reservation, 'x');

        $this->assertSame(50000, $stock->availableUnits('org-a', 'p-1'));
    }

    public function test_sans_stocks_aucun_succes_simule(): void
    {
        $stock = $this->stock();
        $stock->available = false;
        $this->expectExceptionMessage('inventory.unavailable');
        $stock->reserve('org-a', $this->request('1'));
    }
}
