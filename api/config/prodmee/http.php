<?php

/*
| The HTTP edge (Staging S-01).
|
| `trusted_proxies` (TD-010): the address ranges whose X-Forwarded-For is believed, comma-separated
| CIDRs (TRUSTED_PROXIES). On staging, the internal load balancer's private subnets; CloudFront
| reaches it through a VPC origin from inside those subnets, so the chain is: the person's address
| (set by CloudFront), then an address in these ranges (the hop into the load balancer). Empty (local,
| CI): no proxy is trusted and the connecting address is the client.
|
| `health_per_minute` (TD-004): /api/v1/health requests per client address per minute.
*/
return [
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
    'health_per_minute' => 30,
];
