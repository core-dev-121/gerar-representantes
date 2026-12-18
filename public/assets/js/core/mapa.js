// Mapas com Leaflet + OpenStreetMap (gratuito, sem chave de API).

export const CORES = ['#6a3d9a', '#2fa85a', '#e08a1a', '#2f6fd6', '#cf3f3f', '#9b6fd0', '#138a8a', '#8a6d3b', '#d6338a', '#5c6b7a'];
export const corDe = (i) => CORES[Math.abs(i) % CORES.length];

export function criarMapa(el, { centro = [-19.92, -43.94], zoom = 12 } = {}) {
  if (!window.L) {
    el.innerHTML = '<div class="vazio">Mapa indisponível sem conexão.</div>';
    return null;
  }
  const mapa = L.map(el, { zoomControl: true, attributionControl: true }).setView(centro, zoom);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
  }).addTo(mapa);
  // Recalcula o tamanho depois do layout, só se o mapa ainda estiver na tela.
  setTimeout(() => { if (mapa._container?.isConnected && mapa._loaded) mapa.invalidateSize({ animate: false }); }, 200);
  return mapa;
}

export function iconeNumero(n, { ok = false, cor = null } = {}) {
  return L.divIcon({
    className: '',
    html: `<div class="mk-num ${ok ? 'ok' : ''}" style="${cor ? `background:${cor}` : ''}">${n}</div>`,
    iconSize: [28, 28],
    iconAnchor: [14, 14],
  });
}

/** Decodifica polyline (precisão 5) → [[lat, lng], ...]. */
export function decodificar(str) {
  if (!str) return [];
  let i = 0, lat = 0, lng = 0;
  const pts = [];
  while (i < str.length) {
    for (const eixo of [0, 1]) {
      let b, shift = 0, res = 0;
      do { b = str.charCodeAt(i++) - 63; res |= (b & 0x1f) << shift; shift += 5; } while (b >= 0x20);
      const d = res & 1 ? ~(res >> 1) : res >> 1;
      if (eixo === 0) lat += d; else lng += d;
    }
    pts.push([lat / 1e5, lng / 1e5]);
  }
  return pts;
}

export function enquadrar(mapa, pontos, zoomMax = 16) {
  const v = pontos.filter((p) => p && p[0] && p[1]);
  if (!mapa || !v.length) return;
  if (v.length === 1) mapa.setView(v[0], zoomMax, { animate: false });
  else mapa.fitBounds(L.latLngBounds(v), { padding: [30, 30], maxZoom: zoomMax, animate: false });
}

export const escHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
