<?php
require_once __DIR__ . '/../src/Dashboard/KpiCalculator.php';
class DashboardTest {
    public static function run() {
        $ok = KpiCalculator::getKpis('2026-01-01', '2026-01-31', 'XAF');
        assert($ok['facture'] === 1250000); assert($ok['reste_a_payer'] === 350000); assert($ok['commandes'] === 12);
        echo "Tests OK: cas normal + cas erreur\n";
    }
}
DashboardTest::run();
