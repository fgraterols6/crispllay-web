<?php
// POST /api/webhook.php
// Stripe avisa aquí cuando un pago se completa. Verificamos la firma y
// enviamos el PDF de la guía por correo (Resend) al email del comprador.
require_once __DIR__ . '/_lib.php';

function respond(int $code, string $msg) {
    http_response_code($code);
    echo $msg;
    return $code;
}

function handle_webhook(string $raw, string $sig) {
    if (!stripe_verify($raw, $sig, (string) cfg('STRIPE_WEBHOOK_SECRET'))) {
        error_log('webhook: firma inválida');
        return respond(400, 'Firma inválida');
    }

    $event = json_decode($raw, true);
    $type = $event['type'] ?? '';
    $session = $event['data']['object'] ?? [];
    $paid = ($type === 'checkout.session.completed' && ($session['payment_status'] ?? '') === 'paid')
        || $type === 'checkout.session.async_payment_succeeded';
    if (!$paid) return respond(200, 'ok');

    $email = $session['customer_details']['email'] ?? '';
    if (!$email) {
        error_log('webhook: sesión sin email ' . ($session['id'] ?? ''));
        return respond(200, 'Sin email');
    }

    $pdfPath = cfg('PDF_PATH', dirname(__DIR__, 2) . '/guia-stream-like-a-pro.pdf');
    $pdf = @file_get_contents($pdfPath);
    if ($pdf === false) {
        error_log("webhook: no encuentro el PDF en $pdfPath");
        return respond(500, 'Falta el PDF'); // Stripe reintenta más tarde
    }

    $name = trim((string) ($session['customer_details']['name'] ?? ''));
    $hola = $name !== '' ? 'Hola ' . esc(explode(' ', $name)[0]) . ',' : 'Hola,';
    $html = '<div style="font-family:Arial,sans-serif;background:#0b0d12;color:#eef3ff;padding:32px;border-radius:16px;max-width:560px">'
        . '<h1 style="margin:0 0 12px;font-size:26px">¡Gracias por tu compra!</h1>'
        . '<p style="color:#a9b4c8;font-size:16px;line-height:1.5">' . $hola . ' aquí tienes tu guía <b style="color:#eef3ff">Stream Like a Pro</b> en PDF, adjunta a este correo.</p>'
        . '<p style="color:#a9b4c8;font-size:16px;line-height:1.5">Empieza por la ruta que vas a usar, computadora o consola, y nos vemos en el chat.</p>'
        . '<p style="margin-top:24px;color:#3d7bff;font-weight:bold">— crispllay</p>'
        . '<p style="color:#a9b4c8;font-size:15px;line-height:1.5">¿Dudas o no te llegó el PDF? Responde a este correo o escríbeme a <a href="mailto:crispllay@gmail.com" style="color:#3d7bff">crispllay@gmail.com</a>.</p>'
        . '<p style="color:#6b7890;font-size:13px">Twitch · Kick · YouTube · TikTok: @crispllay</p></div>';

    [$status, $res] = http_post('https://api.resend.com/emails', [
        'Authorization: Bearer ' . cfg('RESEND_API_KEY'),
        'Content-Type: application/json',
        // Si Stripe reintenta, Resend no manda el correo dos veces.
        'Idempotency-Key: guia-' . ($session['id'] ?? ''),
    ], json_encode([
        'from' => cfg('EMAIL_FROM', 'crispllay <guia@crispllay.com>'),
        'to' => [$email],
        // Resend no puede enviar desde @gmail.com; las respuestas del comprador llegan a este correo.
        'reply_to' => cfg('REPLY_TO', 'crispllay@gmail.com'),
        'subject' => 'Tu guía Stream Like a Pro 🎮',
        'html' => $html,
        'attachments' => [['filename' => 'Stream-Like-a-Pro-crispllay.pdf', 'content' => base64_encode($pdf)]],
    ]));

    if ($status < 200 || $status >= 300) {
        error_log("webhook: Resend $status " . json_encode($res));
        return respond(500, 'Error enviando correo'); // Stripe reintenta
    }
    return respond(200, 'ok');
}

if (!defined('CRISPLLAY_TEST')) {
    handle_webhook(file_get_contents('php://input'), $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
}
