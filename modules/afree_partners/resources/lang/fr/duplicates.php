<?php

declare(strict_types=1);

// Textes de l'alerte « doublon possible » (M2-D).
return [
    'title' => '{1} Doublon possible détecté|[2,*] :count doublons possibles détectés',
    'archived' => 'archivée',
    'reason' => [
        'email' => 'même e-mail',
        'phone' => 'même téléphone',
        'name' => 'nom proche',
    ],
    'hint' => 'Simple alerte : rien n’est bloqué. Vérifiez s’il s’agit de la même société avant de continuer.',
];
