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
    'line_items' => [['price' => cfg('STRIPE_PRICE_ID'), 'quantity' => 1]],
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
