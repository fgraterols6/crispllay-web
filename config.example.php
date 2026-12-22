<?php
// PLANTILLA. No pongas llaves reales aquí: este archivo está en GitHub.
//
// En Hostinger → Administrador de archivos, crea un archivo llamado
//   crispllay-config.php
// en la carpeta de ARRIBA de public_html (domains/crispllay.com/),
// copia este contenido y rellena tus valores. Así las llaves nunca
// quedan en GitHub ni se pueden abrir desde el navegador.
// Empieza con las llaves de PRUEBA (sk_test_...).

return [
    // Stripe → Developers → API keys
    'STRIPE_SECRET_KEY'     => 'sk_test_xxx',
    // La clave publicable (pk_...). Muestra el pago dentro de crispllay.com;
    // sin ella, el pago se abre en la página de Stripe.
    'STRIPE_PUBLISHABLE_KEY' => 'pk_test_xxx',
    // Contraseña de crispllay.com/admin, de 12 caracteres o más
    'ADMIN_PASSWORD'        => '',
    // Stripe → Developers → Webhooks → tu endpoint → Signing secret
    'STRIPE_WEBHOOK_SECRET' => 'whsec_xxx',
    // Resend → API Keys
    'RESEND_API_KEY'        => 're_xxx',
    // Remitente; el dominio debe estar verificado en Resend
    'EMAIL_FROM'            => 'crispllay <guia@crispllay.com>',
    // Cuando el comprador responde el correo, llega aquí
    'REPLY_TO'              => 'crispllay@gmail.com',
    'SITE_URL'              => 'https://crispllay.com',
    // El PDF también va arriba de public_html, para que nadie lo descargue gratis
    'PDF_PATH'              => __DIR__ . '/guia-stream-like-a-pro.pdf',
];
