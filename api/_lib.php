<?php
// Funciones compartidas por checkout.php y webhook.php.
// Las llaves NO están en el repositorio: viven en crispllay-config.php,
// una carpeta arriba de public_html (ver config.example.php).

function cfg(string $key, $default = null) {
    static $c = null;
    if ($c === null) {
        $file = getenv('CRISPLLAY_CONFIG') ?: dirname(__DIR__, 2) . '/crispllay-config.php';
        try {
            $c = is_file($file) ? (require $file) : [];
        } catch (ParseError $e) {
            // Solo el número de línea: el mensaje de PHP podría incluir una llave.
            http_response_code(500);
            exit('crispllay-config.php tiene un error de escritura cerca de la línea ' . $e->getLine());
        }
        if (!is_array($c)) $c = [];
    }
    return $c[$key] ?? getenv($key) ?: $default;
}

// POST a una API con curl. Devuelve [status, cuerpo decodificado].
function http_post(string $url, array $headers, string $body): array {
    if (isset($GLOBALS['__http_stub'])) return ($GLOBALS['__http_stub'])($url, $headers, $body);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    $res = curl_exec($ch);
    $status = $res === false ? 0 : curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$status, $res === false ? ['error' => $err] : json_decode($res, true)];
}

function stripe_post(string $path, array $params): array {
    return http_post(
        'https://api.stripe.com/v1/' . $path,
        ['Authorization: Bearer ' . cfg('STRIPE_SECRET_KEY'), 'Content-Type: application/x-www-form-urlencoded'],
        http_build_query($params)
    );
}

// Verifica la firma Stripe-Signature (t=...,v1=...) igual que las librerías oficiales.
function stripe_verify(string $payload, string $header, string $secret, int $tolerance = 300): bool {
    $t = null; $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') $t = (int) $v;
        if ($k === 'v1') $sigs[] = $v;
    }
    if (!$t || !$sigs || abs(time() - $t) > $tolerance) return false;
    $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
    foreach ($sigs as $s) if (hash_equals($expected, $s)) return true;
    return false;
}

function esc(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
