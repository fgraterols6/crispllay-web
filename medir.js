// Google Analytics 4. Pega aquí tu ID de medición (G-XXXXXXXXXX). No es secreto.
// Mientras esté vacío, no se carga nada.
const GA_ID = '';

window.track = () => {};
if (GA_ID) {
  window.dataLayer = window.dataLayer || [];
  window.gtag = function () { dataLayer.push(arguments); };
  // En Europa no se guardan cookies de analítica sin permiso.
  gtag('consent', 'default', {
    ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied',
    region: ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE','IS','LI','NO','GB','CH']
  });
  gtag('js', new Date());
  // La dirección de gracias.html lleva el número del pago: no lo mandamos a Google.
  gtag('config', GA_ID, { page_location: location.origin + location.pathname });
  const s = document.createElement('script');
  s.async = true;
  s.src = 'https://www.googletagmanager.com/gtag/js?id=' + GA_ID;
  document.head.appendChild(s);
  window.track = (name, data) => gtag('event', name, data || {});
}
