// Visitas e alertas: lista filtrável, detalhe com mapa (consultório × check-in × check-out) e revisão.
import { get, post, estado } from '../core/api.js';
import { html, raw, icone, render, $, fmt, chipsAlertas, ALERTAS, modal, toast, erro, confirmar, vazio, chipStatus } from '../core/ui.js';
import { criarMapa, enquadrar } from '../core/mapa.js';
import { barraFiltros, filtroAtual, paramsFiltro } from './filtros.js';

export default async function ({ el, query }) {
  el.classList.add('largo');
  const f = filtroAtual(query);
  let soAlertas = !!query.alertas;
  let pagina = 1;
  render(el, html`
    <div class="titulo-pagina"><h1>${icone('calendario')}Visitas</h1>
      <label class="check">${raw(`<input type="checkbox" id="so-alertas" ${soAlertas ? 'checked' : ''}>`)} Somente alertas a revisar</label></div>
    <div id="filtros"></div>
    <div class="cartao"><div class="tabela-wrap" id="tabela"></div><div class="paginacao" id="pag"></div></div>`);

  const carregar = async () => {
    const r = await get('visitas', { ...paramsFiltro(f), alertas: soAlertas ? 1 : '', pagina, limite: 50 });
    render($('#tabela', el), r.itens.length ? html`<table class="tabela"><thead><tr><th>Check-in</th><th>Representante</th><th>Médico</th><th>Cidade</th>
      <th class="n">Duração</th><th class="n">Dist. consultório</th><th class="n">Km</th><th>Alertas</th></tr></thead><tbody>
      ${r.itens.map((v) => html`<tr class="clicavel" data-id="${v.id}">
        <td>${fmt.dataHora(v.checkin_em)}</td><td>${v.representante}</td><td><b>${v.medico}</b><div class="pequeno muted">${v.especialidade || ''}</div></td>
        <td>${v.cidade || ''}</td><td class="n">${v.status === 'em_andamento' ? html`<span class="chip alerta">aberta</span>` : fmt.min(v.duracao_min)}</td>
        <td class="n">${fmt.dist(v.checkin_distancia)}</td><td class="n">${v.trecho_km !== null ? fmt.num(v.trecho_km, 1) : ''}</td>
        <td>${chipsAlertas(v.alertas)}${v.alerta_revisado_em && v.alertas ? html` <span class="chip ok">revisado</span>` : ''}</td></tr>`)}
      </tbody></table>` : vazio(soAlertas ? 'Nenhum alerta pendente no período. 👍' : 'Nenhuma visita no período.', soAlertas ? 'checkCirculo' : 'calendario'));
    const paginas = Math.ceil(r.total / 50);
    render($('#pag', el), paginas > 1 ? html`<button class="btn peq sec" data-pag="-1" ${pagina <= 1 ? raw('disabled') : ''}>Anterior</button>
      <span class="pequeno muted">Página ${pagina} de ${paginas} · ${fmt.num(r.total)} visitas</span>
      <button class="btn peq sec" data-pag="1" ${pagina >= paginas ? raw('disabled') : ''}>Próxima</button>` : html`<span class="pequeno muted">${fmt.num(r.total)} visita(s)</span>`);
  };

  await barraFiltros($('#filtros', el), f, () => { pagina = 1; carregar(); });
  el.addEventListener('change', (e) => { if (e.target.id === 'so-alertas') { soAlertas = e.target.checked; pagina = 1; carregar(); } });
  el.addEventListener('click', async (e) => {
    const p = e.target.closest('[data-pag]');
    if (p) { pagina += +p.dataset.pag; await carregar(); return; }
    const tr = e.target.closest('[data-id]');
    if (tr) { if (await abrirVisita(+tr.dataset.id)) carregar(); }
  });
  await carregar();
  if (query.abrir) { if (await abrirVisita(+query.abrir)) carregar(); }
}

/** Detalhe da visita. Retorna true se algo mudou. */
export async function abrirVisita(id) {
  const { visita: v } = await get(`visitas/${id}`);
  let mapa = null;
  const raio = estado.config.raio_checkin_m || 150;
  const alertas = (v.alertas || '').split(',').filter(Boolean);
  const acoes = [{ texto: 'Fechar', valor: null, classe: 'sec' }];
  if (v.status === 'em_andamento') acoes.unshift({ texto: 'Encerrar visita', valor: 'encerrar', classe: 'contorno' });
  if (alertas.length && !v.alerta_revisado_em) acoes.push({ texto: 'Marcar como revisado', valor: 'revisar', classe: 'verde' });
  acoes.unshift({ texto: 'Cancelar visita', valor: 'cancelar', classe: 'perigo' });

  const r = await modal({
    titulo: `Visita · ${v.medico}`,
    largo: true,
    corpo: html`
      <div class="grade g2">
        <dl class="kv">
          <dt>Representante</dt><dd>${v.representante}</dd>
          <dt>Médico</dt><dd><a href="#/medicos/${v.medico_id}">${v.medico}</a> ${chipStatus(v.medico_status)}</dd>
          <dt>Local</dt><dd>${[v.clinica, v.endereco, v.bairro, v.cidade].filter(Boolean).join(', ') || '—'}</dd>
          <dt>Check-in</dt><dd>${fmt.dataHora(v.checkin_em)} · ±${v.checkin_precisao ?? '?'} m · ${v.checkin_distancia == null ? 'consultório sem localização' : `a ${fmt.dist(v.checkin_distancia)} do consultório`}</dd>
          <dt>Check-out</dt><dd>${v.checkout_em ? html`${fmt.dataHora(v.checkout_em)} · ${v.checkout_distancia !== null ? `a ${fmt.dist(v.checkout_distancia)}` : ''}` : 'em andamento'}</dd>
          <dt>Duração</dt><dd>${fmt.min(v.duracao_min)}</dd>
          <dt>Trecho</dt><dd>${v.trecho_km !== null ? `${fmt.km(v.trecho_km)} desde a visita anterior (${fmt.min(v.trecho_min)})${v.trecho_fonte === 'linha' ? ' · estimado' : ''}` : 'primeira visita do dia'}</dd>
          <dt>Recebido</dt><dd>${fmt.dataHora(v.recebido_em)}</dd>
        </dl>
        <div class="mapa" id="mapa-visita" style="height:260px"></div>
      </div>
      ${v.observacoes ? html`<div class="aviso" style="margin-top:12px;white-space:pre-line">${v.observacoes}</div>` : ''}
      ${alertas.length ? html`<h3 style="margin:14px 0 6px">Alertas</h3><ul class="lista">${alertas.map((a) => html`<li>
        <div class="ic" style="background:var(--ambar-claro);color:var(--ambar)">${icone('alerta')}</div>
        <div class="flex1"><div class="t">${(ALERTAS[a] || [a])[0]}</div><div class="s">${(ALERTAS[a] || ['', ''])[1]}</div></div></li>`)}</ul>
        ${v.alerta_revisado_em ? html`<p class="pequeno muted">Revisado por ${v.revisado_por || '—'} em ${fmt.dataHora(v.alerta_revisado_em)}.</p>` : ''}` : ''}
      <p class="pequeno muted">No mapa: <b style="color:#6a3d9a">●</b> consultório (raio de ${raio} m), <b style="color:#2f6fd6">●</b> check-in, <b style="color:#2fa85a">●</b> check-out.</p>`,
    acoes,
    aoAbrir: (el) => setTimeout(() => {
      mapa = criarMapa(el.querySelector('#mapa-visita'));
      if (!mapa) return;
      const pts = [];
      if (v.medico_lat) {
        L.circle([v.medico_lat, v.medico_lng], { radius: raio, color: '#6a3d9a', weight: 1, fillOpacity: 0.08 }).addTo(mapa);
        L.circleMarker([v.medico_lat, v.medico_lng], { radius: 8, color: '#fff', weight: 2, fillColor: '#6a3d9a', fillOpacity: 1 }).addTo(mapa).bindTooltip('Consultório');
        pts.push([v.medico_lat, v.medico_lng]);
      }
      L.circleMarker([v.checkin_lat, v.checkin_lng], { radius: 7, color: '#fff', weight: 2, fillColor: '#2f6fd6', fillOpacity: 1 }).addTo(mapa).bindTooltip('Check-in');
      pts.push([v.checkin_lat, v.checkin_lng]);
      if (v.checkout_lat) {
        L.circleMarker([v.checkout_lat, v.checkout_lng], { radius: 7, color: '#fff', weight: 2, fillColor: '#2fa85a', fillOpacity: 1 }).addTo(mapa).bindTooltip('Check-out');
        pts.push([v.checkout_lat, v.checkout_lng]);
      }
      enquadrar(mapa, pts, 17);
    }, 60),
  });
  mapa?.remove();
  try {
    if (r === 'revisar') { await post(`visitas/${id}/revisar`); toast('Alerta marcado como revisado.', 'ok'); return true; }
    if (r === 'cancelar' && await confirmar('Cancelar esta visita? Ela deixa de contar nos indicadores.', { perigo: true, texto: 'Cancelar visita' })) {
      await post(`visitas/${v.uuid}/cancelar`, { motivo: 'Cancelada pelo gestor' }); toast('Visita cancelada.'); return true;
    }
    if (r === 'encerrar') {
      let saida = '';
      const hora = await modal({
        titulo: 'Encerrar visita',
        corpo: html`<p class="pequeno">Informe o horário aproximado em que o representante saiu do consultório.</p>
          <div class="campo"><label>Saída</label><input type="datetime-local" id="saida" value="${v.checkin_em.replace(' ', 'T').slice(0, 16)}"></div>`,
        acoes: [{ texto: 'Voltar', valor: null, classe: 'sec' }, { texto: 'Encerrar', valor: 'ok' }],
        antesDeFechar: async (val, m) => { saida = m.querySelector('#saida').value; return true; },
        aoAbrir: (m) => { m.querySelector('#saida').value = v.checkin_em.replace(' ', 'T').slice(0, 16); },
      });
      if (hora === 'ok') {
        await post(`visitas/${id}/encerrar`, { checkout_em: saida ? new Date(saida).toISOString() : null });
        toast('Visita encerrada.', 'ok');
        return true;
      }
    }
  } catch (ex) { erro(ex); }
  return false;
}
