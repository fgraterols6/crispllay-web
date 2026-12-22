# crispllay.com · Stream Like a Pro

Sitio de venta de la guía. Cobra con **Stripe Checkout** y, cuando el pago se confirma, envía el **PDF por correo** con **Resend**. Se publica en **Hostinger** automáticamente con cada `git push` a `main`.

```
index.html          la página de venta
gracias.html        página después de pagar
api/checkout.php    crea el pago en Stripe y manda al comprador a pagar
api/webhook.php     Stripe avisa del pago → se envía el PDF por correo
api/session.php     el mismo pago, mostrado dentro de crispllay.com
admin/              panel de pedidos con gráfica (contraseña: ADMIN_PASSWORD)
medir.js            Google Analytics (pega ahí el ID G-...)
api/_lib.php        funciones compartidas (no se puede abrir desde el navegador)
config.example.php  plantilla de llaves (las reales NO van en GitHub)
.htaccess           HTTPS y bloqueo de archivos internos
```

Fuera de este repositorio, en Hostinger, una carpeta arriba de `public_html` (`domains/crispllay.com/`):

```
crispllay-config.php        tus llaves (copia de config.example.php)
guia-stream-like-a-pro.pdf  la guía
```

## Cómo funciona

1. **Comprar ahora** → `api/checkout.php` crea una sesión de Stripe.
2. La persona paga en la página segura de Stripe (ahí pone su correo).
3. Stripe la regresa a `gracias.html` y llama a `api/webhook.php`.
4. El webhook comprueba la firma de Stripe y envía el correo con el PDF.
   Si algo falla, Stripe reintenta solo; nunca se envía dos veces.

## Publicación automática en Hostinger

1. hPanel → **Sitios web → crispllay.com → Avanzado → GIT**.
2. Si el repositorio es privado, copia la **clave SSH** que muestra Hostinger y agrégala en GitHub → repo → **Settings → Deploy keys** (solo lectura).
3. **Crear repositorio**: URL `git@github.com:USUARIO/crispllay-web.git`, rama `main`, directorio vacío (se instala en `public_html`).
   `public_html` tiene que estar vacío la primera vez: borra el `default.php` de Hostinger.
4. Activa **Auto deployment**, copia la **Webhook URL** y pégala en GitHub → repo → **Settings → Webhooks → Add webhook** (Content type `application/json`, evento *Just the push event*).

Desde ahí, cada `git push` a `main` actualiza crispllay.com.

## Configurar el pago (una vez)

Hazlo primero en **modo de prueba** de Stripe y luego repite con las llaves reales.

1. **PDF**: súbelo con el Administrador de archivos a `domains/crispllay.com/guia-stream-like-a-pro.pdf`.
2. **Stripe**: Developers → API keys, copia la **Secret key**. No hace falta crear un producto: el nombre y el precio ($19.99) están en `api/checkout.php`.
3. **Resend**: crea la cuenta, Domains → agrega `crispllay.com` y pon en Hostinger (DNS) los registros que te da. Crea una **API key**.
4. **Stripe webhook**: Developers → Webhooks → Add endpoint `https://crispllay.com/api/webhook.php`, eventos `checkout.session.completed` y `checkout.session.async_payment_succeeded`. Copia el **Signing secret**.
5. **Llaves**: en el Administrador de archivos crea `domains/crispllay.com/crispllay-config.php` con el contenido de `config.example.php` y tus valores.
6. **Prueba**: compra con la tarjeta `4242 4242 4242 4242`, fecha futura y cualquier CVC. Debe llegarte el correo con el PDF.
7. **En vivo**: activa tu cuenta de Stripe y cambia en `crispllay-config.php` a `sk_live_...` y el `whsec_` de un webhook en modo live.

Si algo falla, los errores quedan en hPanel → Avanzado → **Registros de errores de PHP**.
