<?php
require_once __DIR__ . '/KpiCalculator.php';
class DashboardController {
    public function index($debut = null, $fin = null, $devise = 'XAF', $fuseau = 'Africa/Douala') {
        $kpis = KpiCalculator::getKpis($debut, $fin, $devise);
        return ['kpis' => $kpis, 'fuseau' => $fuseau, 'vue' => 'dashboard/index'];
    }
    public function kpis($debut = null, $fin = null, $devise = 'XAF') { header('Content-Type: application/json'); return json_encode(KpiCalculator::getKpis($debut, $fin, $devise)); }
    public function dashboards() { header('Content-Type: application/json'); return json_encode(['dashboards' => [], 'widgets' => []]); }
}
