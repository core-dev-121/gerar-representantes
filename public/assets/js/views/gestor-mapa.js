// Mapa interativo de visitas e rotas, com cores por representante.
import { get, carregarLookups } from '../core/api.js';
import { html, raw, icone, render, $, fmt, STATUS } from '../core/ui.js';
import { criarMapa, decodificar, enquadrar, corDe, escHtml } from '../core/mapa.js';
import { barraFiltros, filtroAtual, paramsFiltro } from './filtros.js';

export default async function ({ el, query }) {
  el.classList.add('largo');
  const f = filtroAtual(query);
  const lk = await carregarLookups();
  const corRep = {};
  (lk.representantes || []).forEach((r, i) => { corRep[r.id] = corDe(i); });
  let mostrarRotas = true;
  let mostrarMedicos = false;
  const ocultos = new Set();

  render(el, html`
    <div class="titulo-pagina"><h1>${icone('mapa')}Mapa de visitas</h1></div>
    <div id="filtros"></div>
    <div class="cartao" style="padding:8px">
      <div class="linha quebra" style="padding:4px 6px 10px">
        <label class="check">${raw('<input type="checkbox" id="c-rotas" checked>')} Trajetos entre visitas</label>
        <label class="check">${raw('<input type="checkbox" id="c-medicos">')} Médicos cadastrados (por classificação)</label>
        <span class="muted pequeno flex1" id="resumo" style="text-align:right"></span>
      </div>
      <div class="mapa alto" id="mapa"></div>
      <div class="legenda" id="legenda"></div>
    </div>`);

  const mapa = criarMapa($('#mapa', el));
  const camada = window.L ? L.layerGroup().addTo(mapa) : null;
  let dados = null;

  const desenhar = () => {
    if (!mapa || !dados) return;
    camada.clearLayers();
    const pts = [];
    const porRep = {};
    dados.visitas.forEach((v) => { (porRep[v.representante_id] ||= { nome: v.representante, n: 0, km: 0 }).n++; porRep[v.representante_id].km += v.trecho_km || 0; });
    dados.visitas.filter((v) => !ocultos.has(v.representante_id)).forEach((v) => {
      const c = corRep[v.representante_id] || '#6a3d9a';
      if (mostrarRotas && v.trecho_geometria) {
        L.polyline(decodificar(v.trecho_geometria), { color: c, weight: 3, opacity: 0.65 }).addTo(camada);
      }
      const p = [v.checkin_lat, v.checkin_lng];
      pts.push(p);
      L.circleMarker(p, { radius: 7, color: '#fff', weight: 2, fillColor: c, fillOpacity: 0.95 }).addTo(camada).bindPopup(
        `<b>${escHtml(v.medico)}</b><br>${escHtml(v.especialidade || '')} · ${escHtml(v.cidade || '')}<br>` +
        `${escHtml(v.representante)}<br>${fmt.dataHora(v.checkin_em)} · ${v.duracao_min !== null ? fmt.min(v.duracao_min) : 'em andamento'}` +
        `${v.alertas ? '<br><span style="color:#b26b00">⚠ alerta</span>' : ''}<br><a href="#/medicos/${v.medico_id}">Abrir ficha</a>`);
    });
    if (mostrarMedicos) {
      const cores = { prospectado: '#b99ae0', negociacao: '#e0a628', parceiro: '#2fa85a' };
      dados.medicos.forEach((m) => {
        L.circleMarker([m.lat, m.lng], { radius: 5, color: cores[m.status], weight: 2, fillColor: '#fff', fillOpacity: 1 }).addTo(camada)
          .bindPopup(`<b>${escHtml(m.nome)}</b><br>${STATUS[m.status]}<br><a href="#/medicos/${m.id}">Abrir ficha</a>`);
        pts.push([m.lat, m.lng]);
      });
    }
    enquadrar(mapa, pts, 15);
    render($('#legenda', el), html`${Object.entries(porRep).map(([id, r]) => html`
      <label>${raw(`<input type="checkbox" data-rep="${id}" ${ocultos.has(+id) ? '' : 'checked'}>`)}<i style="background:${corRep[id] || '#6a3d9a'}"></i>${r.nome} · ${r.n} visitas · ${fmt.km(r.km)}</label>`)}
      ${mostrarMedicos ? html`<span class="pequeno muted">Contorno: <b style="color:#b99ae0">prospectado</b>, <b style="color:#e0a628">negociação</b>, <b style="color:#2fa85a">parceiro</b></span>` : ''}`);
    $('#resumo', el).textContent = `${dados.visitas.length} visitas${dados.limite ? ' (limite de 3.000 atingido — reduza o período)' : ''}`;
  };

  const carregar = async () => {
    dados = await get('mapa', { ...paramsFiltro(f), medicos: mostrarMedicos ? 1 : '' });
    desenhar();
  };

  await barraFiltros($('#filtros', el), f, carregar);
  el.addEventListener('change', async (e) => {
    if (e.target.id === 'c-rotas') { mostrarRotas = e.target.checked; desenhar(); }
    if (e.target.id === 'c-medicos') { mostrarMedicos = e.target.checked; await carregar(); }
    if (e.target.dataset.rep) { const id = +e.target.dataset.rep; if (e.target.checked) ocultos.delete(id); else ocultos.add(id); desenhar(); }
  });
  await carregar();
  return () => mapa?.remove();
}
