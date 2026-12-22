<?php
// /admin/ : pedidos de la guía, leídos directamente de Stripe.
// La contraseña es ADMIN_PASSWORD en crispllay-config.php (mínimo 12 caracteres).
require __DIR__ . '/../api/_lib.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

const MAX_FALLOS = 6;       // intentos fallidos por dirección
const VENTANA = 900;        // en 15 minutos
const DURACION = 43200;     // la sesión dura 12 horas

session_name('crispllay_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

$clave = (string) cfg('ADMIN_PASSWORD', '');
$lista = strlen($clave) >= 12;

// Cambia si cambias la contraseña: así se cierran las sesiones anteriores.
$huella = hash('sha256', 'crispllay|' . $clave);

function stripe_get(string $path, array $params): array {
    $ch = curl_init('https://api.stripe.com/v1/' . $path . '?' . http_build_query($params));
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . cfg('STRIPE_SECRET_KEY')],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $res = curl_exec($ch);
    $status = $res === false ? 0 : curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, $res === false ? null : json_decode($res, true)];
}

// Suma un intento fallido. Con el archivo bloqueado para que no se pisen.
function fallos(string $ip, bool $sumar): int {
    $f = @fopen(dirname(__DIR__, 2) . '/crispllay-admin-intentos.json', 'c+');
    if (!$f) return 0;
    flock($f, LOCK_EX);
    $todo = json_decode((string) stream_get_contents($f), true);
    if (!is_array($todo)) $todo = [];
    $desde = time() - VENTANA;
    foreach ($todo as $k => $veces) {
        $veces = array_values(array_filter((array) $veces, fn($t) => $t > $desde));
        if ($veces) $todo[$k] = $veces; else unset($todo[$k]);
    }
    $id = hash('sha256', $ip);
    if ($sumar) $todo[$id][] = time();
    rewind($f);
    ftruncate($f, 0);
    fwrite($f, json_encode($todo));
    fflush($f);
    flock($f, LOCK_UN);
    fclose($f);
    return count($todo[$id] ?? []);
}

// Pedidos pagados del último año. Devuelve [pedidos, error, ¿sabemos los reembolsos?].
function pedidos(): array {
    $params = ['limit' => 100, 'status' => 'complete', 'created' => ['gte' => time() - 366 * 86400], 'expand' => ['data.payment_intent.latest_charge']];
    $conReembolsos = true;
    $out = [];
    for ($pag = 0; $pag < 20; $pag++) {
        [$status, $res] = stripe_get('checkout/sessions', $params);
        if ($status !== 200 && $conReembolsos && $pag === 0) {
            // La llave restringida puede no tener permiso para ver los cobros.
            $conReembolsos = false;
            unset($params['expand']);
            [$status, $res] = stripe_get('checkout/sessions', $params);
        }
        if ($status !== 200) {
            error_log('admin: Stripe ' . $status . ' ' . json_encode($res['error']['message'] ?? $res));
            return [[], true, false];
        }
        foreach ($res['data'] as $s) {
            if (($s['metadata']['producto'] ?? '') !== 'stream-like-a-pro' || ($s['payment_status'] ?? '') !== 'paid') continue;
            $pi = $s['payment_intent'] ?? null;
            $cobro = is_array($pi) && is_array($pi['latest_charge'] ?? null) ? $pi['latest_charge'] : [];
            $out[] = [
                'fecha' => (int) $s['created'],
                'nombre' => (string) ($s['customer_details']['name'] ?? $s['customer_details']['individual_name'] ?? $cobro['billing_details']['name'] ?? ''),
                'correo' => (string) ($s['customer_details']['email'] ?? ''),
                'pais' => (string) ($s['customer_details']['address']['country'] ?? ''),
                'total' => (int) $s['amount_total'],
                'devuelto' => (int) ($cobro['amount_refunded'] ?? 0),
                'prueba' => empty($s['livemode']),
                'pago' => is_array($pi) ? (string) $pi['id'] : (string) $pi,
            ];
        }
        if (empty($res['has_more']) || !$res['data']) break;
        $params['starting_after'] = end($res['data'])['id'];
    }
    return [$out, false, $conReembolsos];
}

$dentro = $lista && hash_equals($huella, (string) ($_SESSION['huella'] ?? '')) && time() - (int) ($_SESSION['desde'] ?? 0) < DURACION;
$aviso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['salir'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: /admin/', true, 303);
        exit;
    }
    if ($lista) {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (fallos($ip, false) >= MAX_FALLOS) {
            http_response_code(429);
            $aviso = 'Demasiados intentos. Espera 15 minutos.';
        } elseif (is_string($_POST['clave'] ?? null) && hash_equals($clave, $_POST['clave'])) {
            session_regenerate_id(true);
            $_SESSION = ['huella' => $huella, 'desde' => time()];
            header('Location: /admin/', true, 303);
            exit;
        } else {
            fallos($ip, true);
            http_response_code(401);
            $aviso = 'Contraseña incorrecta.';
        }
    }
}

[$datos, $error, $conReembolsos] = $dentro ? pedidos() : [[], false, false];
$json = json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Pedidos · crispllay</title>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@500;700;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/admin.css">
</head>
<body>
<?php if (!$dentro): ?>
<main class="login">
  <h1>Pedidos</h1>
<?php if (!$lista): ?>
  <p>Falta la contraseña del panel. Agrega <code>ADMIN_PASSWORD</code>, de 12 caracteres o más, en <code>crispllay-config.php</code>.</p>
<?php else: ?>
  <form method="post" action="/admin/">
    <input type="text" name="usuario" value="crispllay" autocomplete="username" hidden>
    <label for="clave">Contraseña</label>
    <input id="clave" name="clave" type="password" autocomplete="current-password" required autofocus>
    <button class="btn" type="submit">Entrar</button>
    <p role="alert"><?= esc($aviso) ?></p>
  </form>
<?php endif; ?>
</main>
<?php else: ?>
<header>
  <h1>Pedidos</h1>
  <form method="post" action="/admin/"><button class="link" name="salir" value="1">Salir</button></form>
</header>
<main id="panel">
<?php if ($error): ?>
  <p class="nota" role="alert">No pudimos leer los pedidos de Stripe. Revisa que la llave tenga permiso para Checkout Sessions y recarga la página.</p>
<?php else: ?>
  <?php if (!$conReembolsos): ?><p class="nota">Los reembolsos no se descuentan aquí: la llave de Stripe no tiene permiso para ver los cobros.</p><?php endif; ?>
  <div id="app"></div>
  <script type="application/json" id="datos"><?= $json ?></script>
  <script src="/admin/admin.js"></script>
<?php endif; ?>
</main>
<?php endif; ?>
</body>
</html>
