{
const pedidos = JSON.parse(document.getElementById('datos').textContent);
const app = document.getElementById('app');
const usd = c => new Intl.NumberFormat('es-US', { style: 'currency', currency: 'USD', currencyDisplay: 'narrowSymbol' }).format(c / 100);
const fecha = (d, o) => new Intl.DateTimeFormat('es', o).format(d);
const el = (t, p = {}, ...h) => { const n = Object.assign(document.createElement(t), p); n.append(...h); return n; };
const svg = (t, a = {}, ...h) => { const n = document.createElementNS('http://www.w3.org/2000/svg', t); for (const k in a) n.setAttribute(k, a[k]); n.append(...h); return n; };
const neto = p => p.total - p.devuelto;
const RANGOS = [[7, '7 días'], [30, '30 días'], [90, '90 días'], [365, '12 meses']];
let dias = 30, busca = '';

// Un grupo por día; por semana en 90 días y por mes en 12 meses.
function grupos() {
  const hoy = new Date(); hoy.setHours(0, 0, 0, 0);
  const g = [];
  if (dias === 365) {
    for (let i = 11; i >= 0; i--) g.push({ ini: new Date(hoy.getFullYear(), hoy.getMonth() - i, 1) });
  } else {
    const paso = dias === 90 ? 7 : 1, n = dias === 90 ? 13 : dias;
    for (let i = n - 1; i >= 0; i--) g.push({ ini: new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() - i * paso - (paso - 1)) });
  }
  g.forEach((x, i) => { x.fin = g[i + 1] ? g[i + 1].ini : new Date(8.64e15); x.total = 0; x.n = 0; });
  for (const p of pedidos) {
    const x = g.find(x => p.fecha * 1000 >= x.ini && p.fecha * 1000 < x.fin);
    if (x) { x.total += neto(p); x.n++; }
  }
  return g;
}
const nombre = x => dias === 365 ? fecha(x.ini, { month: 'long', year: 'numeric' })
  : dias === 90 ? 'Semana del ' + fecha(x.ini, { day: 'numeric', month: 'short' })
  : fecha(x.ini, { weekday: 'short', day: 'numeric', month: 'short' });
const corto = x => dias === 365 ? fecha(x.ini, { month: 'short' }) : fecha(x.ini, { day: 'numeric', month: 'short' });

function grafica(g) {
  const caja = el('section', { className: 'graf' }, el('h2', { textContent: 'Ventas en dólares por ' + (dias === 365 ? 'mes' : dias === 90 ? 'semana' : 'día') }));
  app.append(caja);
  const W = Math.max(260, caja.clientWidth - 42), H = 240, L = 48, B = 26, T = 8, alto = H - B - T;
  const max = Math.max(...g.map(x => x.total), 2000) / 100;
  const e = 10 ** Math.floor(Math.log10(max / 3)), paso = [1, 2, 5, 10].map(m => m * e).find(s => s * 4 >= max);
  const tope = Math.ceil(max / paso) * paso, y = v => T + alto - v / tope * alto;
  const s = svg('svg', { viewBox: `0 0 ${W} ${H}`, role: 'group', 'aria-label': 'Gráfica de ventas' });
  for (let v = 0; v <= tope; v += paso) {
    const t = svg('text', { x: L - 8, y: y(v) + 4, 'text-anchor': 'end' }); t.textContent = '$' + v.toLocaleString('es-US');
    s.append(svg('line', { class: 'rej', x1: L, x2: W, y1: y(v), y2: y(v) }), t);
  }
  const an = (W - L) / g.length, bw = Math.min(28, Math.max(3, an - 2)), cada = Math.ceil(g.length / Math.floor((W - L) / 62));
  const tip = el('div', { className: 'tip', hidden: true });
  g.forEach((x, i) => {
    const cx = L + an * i + an / 2, yy = y(x.total / 100), h = T + alto - yy, r = Math.min(4, h, bw / 2);
    const k = svg('g', { tabindex: 0, role: 'img', 'aria-label': `${nombre(x)}: ${usd(x.total)}, ${x.n} pedidos` }, svg('rect', { x: L + an * i, y: T, width: an, height: alto, fill: 'transparent' }));
    if (h > 0) k.append(svg('path', { class: 'bar', d: `M${cx - bw / 2} ${T + alto}v${-(h - r)}q0 ${-r} ${r} ${-r}h${bw - 2 * r}q${r} 0 ${r} ${r}v${h - r}z` }));
    const ver = () => {
      tip.replaceChildren(el('b', { textContent: usd(x.total) }), `${nombre(x)} · ${x.n} ${x.n === 1 ? 'pedido' : 'pedidos'}`);
      tip.hidden = false;
      const mitad = tip.offsetWidth / 2;
      tip.style.left = Math.min(caja.clientWidth - mitad - 4, Math.max(mitad + 4, cx + 20)) + 'px';
      tip.style.top = s.getBoundingClientRect().top - caja.getBoundingClientRect().top + yy - 8 + 'px';
    };
    const no = () => { tip.hidden = true; };
    k.addEventListener('pointerenter', ver); k.addEventListener('pointerleave', no);
    k.addEventListener('focus', ver); k.addEventListener('blur', no);
    s.append(k);
    if ((g.length - 1 - i) % cada === 0) { const t = svg('text', { x: cx, y: H - 6, 'text-anchor': i === g.length - 1 && g.length > 12 ? 'end' : 'middle' }); t.textContent = corto(x); s.append(t); }
  });
  caja.append(s, tip);
}

function filas(cuerpo, lista) {
  const q = busca.trim().toLowerCase();
  const v = lista.filter(p => !q || (p.nombre + ' ' + p.correo).toLowerCase().includes(q));
  cuerpo.replaceChildren(...v.map(p => {
    const estado = p.devuelto >= p.total && p.total > 0 ? 'Reembolsado' : p.devuelto > 0 ? 'Reembolso parcial' : 'Pagado';
    return el('tr', {},
      el('td', { textContent: fecha(new Date(p.fecha * 1000), { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) }),
      el('td', {}, p.nombre || 'Sin nombre', el('small', { textContent: p.correo })),
      el('td', { textContent: p.pais }),
      el('td', { textContent: estado + (p.prueba ? ' (prueba)' : '') }),
      el('td', { className: 'num', textContent: usd(p.total) }));
  }));
  if (!v.length) cuerpo.append(el('tr', {}, el('td', { colSpan: 5, className: 'vacio', textContent: q ? 'Ningún pedido coincide con la búsqueda.' : 'Todavía no hay pedidos en este periodo.' })));
}

function pintar() {
  const g = grupos(), lista = pedidos.filter(p => p.fecha * 1000 >= g[0].ini);
  const total = lista.reduce((a, p) => a + neto(p), 0);
  const cifra = (t, v) => el('div', {}, el('span', { textContent: t }), el('b', { textContent: v }));
  app.replaceChildren(
    el('div', { className: 'filtros' }, ...RANGOS.map(([d, t]) => {
      const b = el('button', { type: 'button', textContent: t, onclick: () => { dias = d; pintar(); app.querySelector('[aria-pressed=true]').focus(); } });
      b.setAttribute('aria-pressed', d === dias); return b;
    })),
    el('div', { className: 'cifras' }, cifra('Ventas', usd(total)), cifra('Pedidos', lista.length)));
  grafica(g);
  const cuerpo = el('tbody');
  const buscar = el('input', { type: 'search', placeholder: 'Buscar por nombre o correo', value: busca, oninput: e => { busca = e.target.value; filas(cuerpo, lista); } });
  buscar.setAttribute('aria-label', 'Buscar pedidos');
  app.append(el('div', { className: 'cab' }, el('h2', { textContent: 'Lista de pedidos' }), buscar),
    el('div', { className: 'tabla' }, el('table', {}, el('thead', {}, el('tr', {}, ...['Fecha', 'Cliente', 'País', 'Estado', 'Total'].map((t, i) => el('th', { textContent: t, scope: 'col', className: i === 4 ? 'num' : '' })))), cuerpo)));
  filas(cuerpo, lista);
}
pintar();
let ancho = innerWidth, t;
addEventListener('resize', () => { if (innerWidth !== ancho) { ancho = innerWidth; clearTimeout(t); t = setTimeout(pintar, 150); } });
}
