const input = $input.first().json;
const body = input.body || input;
const normalize = t => String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const msg = normalize(body.message);
const catalog = Array.isArray(body.catalog) ? body.catalog.filter(p => p && typeof p.name === 'string' && Number.isFinite(p.number)).slice(0, 100) : [];
const format = p => '• ' + p.name + ' — ' + p.price + (p.specs ? ' (' + p.specs + ')' : '');
let reply;
const brands = [...new Set(catalog.map(p => p.brand).filter(Boolean))];
const requestedBrand = brands.find(b => msg.includes(normalize(b))) || (msg.includes('iphone') ? 'Apple' : msg.includes('redmi') || msg.includes('poco') ? 'Xiaomi' : msg.includes('moto') ? 'Motorola' : null);
const budget = msg.match(/(?:hasta|menos de|presupuesto(?: de)?|maximo)[\s:s/]*([\d.,]+)/);
const hasBudget = budget && Number.isFinite(Number(budget[1].replace(/[.,]/g, '')));
const limit = hasBudget ? Number(budget[1].replace(/[.,]/g, '')) : Infinity;
if (/\b(salir|adios|gracias)\b/.test(msg)) {
  reply = '¡Gracias por visitar ALEZAK! Si necesitas encontrar otro equipo, aquí estoy.';
} else if (/pago|yape|plin|tarjeta|transferencia|efectivo/.test(msg) && !requestedBrand && !hasBudget) {
  reply = 'En la pantalla de pago puedes elegir Yape, tarjeta de crédito o débito. No se aplican cargos bancarios. No transfieras dinero ni compartas datos bancarios, claves o códigos en el chat.';
} else if (/envio|entrega|delivery|recojo|despacho/.test(msg)) {
  reply = 'La entrega se coordina al registrar el pedido. Puedes elegir recojo o envío por coordinar en el formulario. No se realizan despachos efectivos desde esta tienda.';
} else if (/como compr|pedido|carrito|comprar|checkout/.test(msg) && !requestedBrand && !hasBudget) {
  reply = '1. Elige un celular y pulsa Comprar ahora.\n2. Completa tus datos y revisa el carrito.\n3. Continúa al pago y selecciona Yape o tarjeta.\n4. Confirma tu pedido sin cargo bancario y descarga tu recibo interno.';
} else if (/garantia|devolucion|cambio/.test(msg)) {
  reply = 'Consulta la garantía específica del equipo y las condiciones de venta antes de pagar. No puedo garantizar plazos ni cobertura desde este chat.';
} else {
  let results = catalog.filter(p => (!requestedBrand || normalize(p.brand) === normalize(requestedBrand)) && p.number <= limit);
  if (!requestedBrand && !hasBudget) {
    const modelTokens = msg.split(/\s+/).filter(w=>w.length>=3 && /\d/.test(w));
    if (modelTokens.length) results = results.filter(p => modelTokens.some(t => normalize(p.name).includes(t)));
  }
  if (/barato|economico|menor/.test(msg) || hasBudget) results.sort((a,b)=>a.number-b.number);
  const wantsCatalog = requestedBrand || hasBudget || /celular|telefono|modelo|precio|catalogo|recom|barato|economico|iphone|redmi|poco|moto/.test(msg);
  if (wantsCatalog) {
    reply = results.length ? 'Estos equipos están publicados en nuestro catálogo:\n' + results.slice(0,5).map(format).join('\n') + '\nAbre el catálogo para ver los detalles. Confirma disponibilidad antes de pagar.' : 'No encontré equipos publicados con ese criterio. Intenta otra marca o presupuesto.';
  } else {
    reply = '¡Hola! Puedo ayudarte a encontrar celulares por marca o presupuesto, consultar precios publicados y explicarte cómo comprar. Por ejemplo: «Samsung hasta 1500 soles».';
  }
}
return [{json:{reply}}];
