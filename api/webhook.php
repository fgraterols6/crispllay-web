<?php
// POST /api/webhook.php
// Stripe avisa aquí cuando un pago se completa. Verificamos la firma y
// enviamos el PDF de la guía por correo (Resend) al email del comprador.
require_once __DIR__ . '/_lib.php';

// Resend solo envía desde un dominio verificado, nunca desde @gmail.com.
const REMITENTE = 'crispllay <guia@crispllay.com>';

function respond(int $code, string $msg) {
    http_response_code($code);
    echo $msg;
    return $code;
}

function dinero(int $centavos, string $moneda): string {
    $n = number_format($centavos / 100, 2);
    return $moneda === 'usd' ? '$' . $n . ' USD' : $n . ' ' . strtoupper($moneda);
}

// Aviso de venta para crispllay. Si falla no pasa nada: el comprador ya tiene su guía.
// El correo que lo recibe está en crispllay-avisos.txt, arriba de public_html.
function avisar_venta(array $session, string $email, string $name, array $datos): void {
    $para = trim((string) @file_get_contents(dirname(__DIR__, 2) . '/crispllay-avisos.txt'));
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        error_log('webhook: falta el correo en crispllay-avisos.txt');
        return;
    }
    [$status, $res] = http_post('https://api.resend.com/emails', [
        'Authorization: Bearer ' . cfg('RESEND_API_KEY'),
        'Content-Type: application/json',
        'Idempotency-Key: venta-' . ($session['id'] ?? ''),
    ], json_encode([
        'from' => REMITENTE,
        'to' => [$para],
        'reply_to' => $email,
        'subject' => 'Nueva venta: ' . html_entity_decode($datos['{{total}}'], ENT_QUOTES, 'UTF-8') . ($name !== '' ? ' · ' . preg_replace('/\s+/', ' ', $name) : ''),
        'html' => strtr((string) file_get_contents(__DIR__ . '/email-venta.html'), $datos),
    ]));
    if ($status < 200 || $status >= 300) error_log("webhook: aviso de venta $status " . json_encode($res));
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

    $name = trim((string) ($session['customer_details']['name'] ?? $session['customer_details']['individual_name'] ?? ''));
    $datos = [
        '{{hola}}' => $name !== '' ? 'Hola ' . esc(explode(' ', $name)[0]) . ',' : 'Hola,',
        '{{nombre}}' => $name !== '' ? esc($name) : 'Sin nombre',
        '{{correo}}' => esc($email),
        '{{pais}}' => esc((string) ($session['customer_details']['address']['country'] ?? '')) ?: 'Sin dato',
        '{{total}}' => esc(dinero((int) ($session['amount_total'] ?? 0), (string) ($session['currency'] ?? 'usd'))),
    ];
    $html = strtr((string) file_get_contents(__DIR__ . '/email-comprador.html'), $datos);

    [$status, $res] = http_post('https://api.resend.com/emails', [
        'Authorization: Bearer ' . cfg('RESEND_API_KEY'),
        'Content-Type: application/json',
        // Si Stripe reintenta, Resend no manda el correo dos veces.
        'Idempotency-Key: guia-' . ($session['id'] ?? ''),
    ], json_encode([
        'from' => REMITENTE,
        'to' => [$email],
        // Resend no puede enviar desde @gmail.com; las respuestas del comprador llegan a este correo.
        'reply_to' => 'contacto.crispllay@gmail.com',
        'subject' => 'Tu guía Stream Like a Pro 🎮',
        'html' => $html,
        'attachments' => [['filename' => 'Stream-Like-a-Pro-crispllay.pdf', 'content' => base64_encode($pdf)]],
    ]));

    if ($status < 200 || $status >= 300) {
        error_log("webhook: Resend $status " . json_encode($res));
        return respond(500, 'Error enviando correo'); // Stripe reintenta
    }
    avisar_venta($session, $email, $name, $datos);
    return respond(200, 'ok');
}

if (!defined('CRISPLLAY_TEST')) {
    handle_webhook(file_get_contents('php://input'), $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
}
