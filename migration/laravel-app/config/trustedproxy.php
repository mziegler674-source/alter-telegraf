<?php

/*
|--------------------------------------------------------------------------
| Vertrauenswuerdige Proxys (Etappe 11)
|--------------------------------------------------------------------------
| Laeuft die Anwendung hinter dem Proxy/Load-Balancer des Hosters, sieht
| Laravel sonst nur dessen Adresse: Alle Gaeste teilten sich dann die
| Missbrauchsgrenzen ("8 Buchungen je Aufrufer in 15 Minuten") und HTTPS
| wuerde nicht erkannt (HSTS, Secure-Cookies, Weiterleitungen).
|
| TRUSTED_PROXIES:
|   leer      -> keinem Proxy trauen (Standard; X-Forwarded-* wird ignoriert)
|   "a,b"     -> nur diesen Adressen/Netzen (CIDR) trauen - bevorzugt
|   "*"       -> dem unmittelbaren Aufrufer trauen; NUR wenn der Server
|                ausschliesslich ueber den Proxy erreichbar ist
|
| Die Quelle (Vercel) verliess sich ungeprueft auf X-Forwarded-For - das ist
| faelschbar. Hier gilt der Header nur von ausdruecklich genannten Proxys.
| Gelesen von Illuminate\Http\Middleware\TrustProxies (config:cache-fest).
*/

return [
    'proxies' => ($v = trim((string) env('TRUSTED_PROXIES', ''))) === '' ? null : $v,
];
