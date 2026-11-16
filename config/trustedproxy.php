<?php

/*
 * Proxys de confiance (équilibreur de charge, proxy inverse qui termine le HTTPS).
 * TRUSTED_PROXIES : « * » pour tout proxy, ou liste d'adresses séparées par des virgules.
 * Lu par le middleware TrustProxies de Laravel, y compris quand la configuration est en cache.
 */
$proxies = env('TRUSTED_PROXIES');

return [
    'proxies' => $proxies === '*' ? '*' : ($proxies ? array_map('trim', explode(',', $proxies)) : null),
];
