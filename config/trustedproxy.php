<?php

$envProxies = env('TRUSTED_PROXIES');

if (is_string($envProxies) && trim($envProxies) !== '') {
    $proxies = array_values(array_filter(array_map('trim', explode(',', $envProxies))));
} else {
    $proxies = [
        // Loopback & RFC1918 / RFC6598 internal proxy networks (local dev + Render internal load balancers)
        '127.0.0.0/8',
        '::1',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '172.16.0.0/12',
        '192.168.0.0/16',
        'fc00::/7',

        // Cloudflare official IPv4 ranges (Render edge proxy)
        // https://www.cloudflare.com/ips-v4
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',

        // Cloudflare official IPv6 ranges (Render edge proxy)
        // https://www.cloudflare.com/ips-v6
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];
}

return [
    'proxies' => $proxies,
];
