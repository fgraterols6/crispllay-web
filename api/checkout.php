<?php
// POST /api/checkout.php
// El botón "Comprar ahora" envía un formulario aquí. Creamos una sesión de
// Stripe Checkout y mandamos al comprador a la página de pago de Stripe.
require __DIR__ . '/_lib.php';

$site = rtrim(cfg('SITE_URL', 'https://crispllay.com'), '/');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $site/#comprar", true, 303);
    exit;
}

[$status, $session] = stripe_post('checkout/sessions', [
    'mode' => 'payment',
    // El precio va aquí, en centavos: no hace falta crear un producto en Stripe.
    // Si lo cambias, cambia también el que se ve en index.html.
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
    // Stripe pide el correo en la página de pago; ahí enviamos el PDF.
    'customer_creation' => 'always',
    'allow_promotion_codes' => 'true',
    'locale' => 'es',
    'success_url' => "$site/gracias.html?session_id={CHECKOUT_SESSION_ID}",
    'cancel_url' => "$site/#comprar",
    'metadata' => ['producto' => 'stream-like-a-pro'],
]);

if ($status === 200 && !empty($session['url'])) {
    header('Location: ' . $session['url'], true, 303);
} else {
    error_log('checkout error: ' . json_encode($session));
    header("Location: $site/?pago=error#comprar", true, 303);
}
