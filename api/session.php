<?php
// POST /api/session.php
// Crea el pago para mostrarlo dentro de crispllay.com (Apple Pay, Google Pay, Link y tarjeta).
// Si algo falla, la página usa api/checkout.php, que abre el pago en Stripe.
require __DIR__ . '/_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Clave publicable (pk_live_...). Es pública: el navegador la necesita para mostrar el pago.
const PK_PUBLICA = '';

$pk = (string) cfg('STRIPE_PUBLISHABLE_KEY', PK_PUBLICA);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strpos($pk, 'pk_') !== 0) {
    http_response_code(404);
    echo '{"error":"no disponible"}';
    exit;
}

$site = rtrim(cfg('SITE_URL', 'https://crispllay.com'), '/');

[$status, $session] = http_post(
    'https://api.stripe.com/v1/checkout/sessions',
    [
        'Authorization: Bearer ' . cfg('STRIPE_SECRET_KEY'),
        'Content-Type: application/x-www-form-urlencoded',
        'Stripe-Version: 2026-12-16.endive',
    ],
    http_build_query([
        'mode' => 'payment',
        'ui_mode' => 'elements',
        // Mismo precio que en checkout.php e index.html, en centavos.
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'usd',
                'unit_amount' => 1999,
                'product_data' => [
                    'name' => 'Stream Like a Pro',
                    'description' => 'Guía en PDF de crispllay. Te llega por correo.',
                ],
            ],
        ]],
        'customer_creation' => 'always',
        'locale' => 'es',
        'return_url' => "$site/gracias.html?session_id={CHECKOUT_SESSION_ID}",
        'metadata' => ['producto' => 'stream-like-a-pro'],
    ])
);

if ($status === 200 && !empty($session['client_secret'])) {
    echo json_encode(['clientSecret' => $session['client_secret'], 'publishableKey' => $pk]);
} else {
    error_log('session error: ' . json_encode($session));
    http_response_code(502);
    echo '{"error":"stripe"}';
}
