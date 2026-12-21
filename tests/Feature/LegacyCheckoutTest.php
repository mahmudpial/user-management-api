<?php

test('unsupported Stripe and Lemon Squeezy checkout endpoints are unavailable', function (): void {
    foreach ([
        ['POST', '/api/checkout'],
        ['POST', '/api/checkout/session'],
        ['GET', '/api/checkout/session/verify'],
        ['POST', '/api/webhooks/stripe'],
        ['POST', '/api/webhook'],
        ['POST', '/api/webhooks/lemonsqueezy'],
        ['POST', '/api/lemonsqueezy/checkout'],
        ['GET', '/api/orders/ORD-OLD/status'],
        ['POST', '/api/orders/initiate'],
    ] as [$method, $uri]) {
        $this->call($method, $uri)->assertNotFound();
    }
});
