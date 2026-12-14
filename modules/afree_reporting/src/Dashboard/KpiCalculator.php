<?php
class KpiCalculator {
    public static function getKpis($debut = null, $fin = null, $devise = 'XAF') {
        $facture = 1250000;
        $encaisse = 900000;
        $commandes = 12;
        $stockBas = 3;
        $resteAPayer = null;
        if ($facture !== null && $encaisse !== null) {
            $resteAPayer = $facture - $encaisse;
        }
        return [
            'facture' => $facture,
            'encaisse' => $encaisse,
            'reste_a_payer' => $resteAPayer,
            'commandes' => $commandes,
            'stock_bas' => $stockBas,
            'devise' => $devise,
            'periode' => ['debut' => $debut, 'fin' => $fin],
            'derniere_mise_a_jour' => date('Y-m-d H:i:s'),
        ];
    }
    public static function afficher($valeur) {
        if ($valeur === null) return 'Données indisponibles';
        return $valeur;
    }
}
