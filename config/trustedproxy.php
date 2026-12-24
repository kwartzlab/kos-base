<?php

return [

    // The proxies (such as a TLS-terminating reverse proxy in front of kOS) whose X-Forwarded-*
    // headers kOS believes: their addresses, comma separated, from TRUSTED_PROXIES in .env. Empty
    // or blank means kOS trusts no proxy, as before; production then has to serve HTTPS itself, or it
    // redirects plain-HTTP requests to HTTPS forever. Laravel's TrustProxies middleware reads this.
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
