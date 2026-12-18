// Equipe: desempenho de cada representante, rota de um dia e últimas visitas.
import { get } from '../core/api.js';
import { html, icone, render, $, fmt, hojeISO, chipsAlertas, vazio } from '../core/ui.js';
import { criarMapa, iconeNumero, decodificar, enquadrar } from '../core/mapa.js';
import { grafico, eixos } from '../core/graficos.js';
import { barraFiltros, filtroAtual, paramsFiltro, textoPeriodo } from './filtros.js';

export default async function (ctx) {
  ctx.el.classList.add('largo');
  return ctx.params.id ? detalhe(ctx) : lista(ctx);
}

async function lista({ el, query, ir }) {
  const f = filtroAtual(query);
  render(el, html`<div class="titulo-pagina"><h1>${icone('equipe')}Equipe</h1><a class="btn peq sec" href="#/admin/usuarios">${icone('usuarioMais')} Cadastrar representante</a></div>
    <div id="filtros"></div><div id="conteudo"></div>`);
  const carregar = async () => {
    const d = await get('dashboard', paramsFiltro(f));
    render($('#conteudo', el), html`<p class="subtitulo">${textoPeriodo(f)}</p>
      <div class="grade g-auto">${d.representantes.map((r) => html`
        <div class="cartao clicavel" data-ir="equipe/${r.id}" style="cursor:pointer">
          <div class="linha"><div class="avatar">${fmt.iniciais(r.nome)}</div>
            <div class="flex1"><h3>${r.nome}</h3><div class="muted pequeno">${r.posicao}º no ranking · ${r.pontos} pontos${r.ativo ? '' : ' · inativo'}</div></div>
            ${r.alertas ? html`<span class="chip alerta">${r.alertas} alerta(s)</span>` : ''}</div>
          <div class="grade g3" style="margin-top:12px;text-align:center">
            <div><b style="font-size:20px">${r.visitas}</b><div class="muted pequeno">visitas</div></div>
            <div><b style="font-size:20px">${r.novos_parceiros}</b><div class="muted pequeno">novos parceiros</div></div>
            <div><b style="font-size:20px">${r.encaminhamentos}</b><div class="muted pequeno">encaminham.</div></div>
            <div><b style="font-size:20px">${fmt.num(r.km, 0)}</b><div class="muted pequeno">km</div></div>
            <div><b style="font-size:20px">${fmt.min(r.tempo_medio)}</b><div class="muted pequeno">tempo médio</div></div>
            <div><b style="font-size:20px">${r.meta_pct !== null ? `${r.meta_pct}%` : '—'}</b><div class="muted pequeno">da meta</div></div>
          </div>
          ${r.meta_visitas ? html`<div class="barra" style="margin-top:10px"><i style="width:${Math.min(100, r.meta_pct)}%"></i></div>` : ''}
        </div>`)}</div>
      ${d.representantes.length ? '' : vazio('Nenhum representante cadastrado.', 'equipe')}`);
  };
  await barraFiltros($('#filtros', el), f, carregar, { rep: false });
  el.addEventListener('click', (e) => { const a = e.target.closest('[data-ir]'); if (a) ir(a.dataset.ir); });
  await carregar();
}

async function detalhe({ el, params, query, ir }) {
  const id = +params.id;
  const f = { ...filtroAtual(query), rep: String(id) };
  let dia = query.data || hojeISO();
  let mapa = null;
  render(el, html`<div class="titulo-pagina"><button class="btn-icone" data-voltar>${icone('voltar')}</button><h1 id="nome-rep">Representante</h1></div>
    <div id="filtros"></div><div id="conteudo"></div>`);

  const carregar = async () => {
    const [d, vis] = await Promise.all([
      get('dashboard', paramsFiltro(f)),
      get('visitas', { ...paramsFiltro(f), limite: 50 }),
    ]);
    const r = d.representantes.find((x) => x.id === id) || { nome: '—', visitas: 0 };
    $('#nome-rep', el).textContent = r.nome;
    mapa?.remove();
    render($('#conteudo', el), html`
      <div class="grade g4">
        <div class="indicador"><div class="rot">Visitas</div><div class="val">${r.visitas}</div><div class="var neutro">${r.dias_campo || 0} dias em campo</div></div>
        <div class="indicador"><div class="rot">Médicos visitados</div><div class="val">${r.medicos_visitados || 0}</div><div class="var neutro">${r.novos_medicos || 0} novos</div></div>
        <div class="indicador"><div class="rot">Novos parceiros</div><div class="val">${r.novos_parceiros || 0}</div><div class="var neutro">${r.encaminhamentos || 0} encaminhamentos</div></div>
        <div class="indicador"><div class="rot">Km</div><div class="val">${fmt.num(r.km || 0, 0)}</div><div class="var neutro">tempo médio ${fmt.min(r.tempo_medio)}</div></div>
      </div>
      <div class="grade g-auto" style="margin-top:14px">
        <div class="cartao"><h3 class="cartao-titulo">Visitas no período</h3><div class="grafico baixo"><canvas id="g-rep"></canvas></div></div>
        <div class="cartao"><h3 class="cartao-titulo">Rota do dia <input type="date" id="dia" value="${dia}" style="width:auto;min-height:36px;padding:4px 8px"></h3>
          <div class="mapa" id="mapa-dia" style="height:260px"></div><p class="pequeno muted" id="resumo-dia" style="margin-bottom:0"></p></div>
      </div>
      <div class="cartao"><h3 class="cartao-titulo">Últimas visitas <a class="pequeno" href="#/visitas?rep=${id}">Ver todas</a></h3>
        <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Data</th><th>Médico</th><th>Cidade</th><th class="n">Duração</th><th class="n">Km</th><th>Alertas</th></tr></thead>
        <tbody>${vis.itens.map((v) => html`<tr class="clicavel" data-ir="medicos/${v.medico_id}"><td>${fmt.dataHora(v.checkin_em)}</td><td>${v.medico}</td><td>${v.cidade || ''}</td>
          <td class="n">${v.status === 'em_andamento' ? 'aberta' : fmt.min(v.duracao_min)}</td><td class="n">${v.trecho_km !== null ? fmt.num(v.trecho_km, 1) : ''}</td><td>${chipsAlertas(v.alertas)}</td></tr>`)}</tbody></table></div>
        ${vis.itens.length ? '' : vazio('Nenhuma visita no período.')}
      </div>`);
    const serie = d.serie.series[0] || { dados: [] };
    grafico($('#g-rep', el), {
      type: 'bar',
      data: { labels: d.serie.labels.map((l) => fmt.data(l).slice(0, 5)), datasets: [{ label: 'Visitas', data: serie.dados, backgroundColor: '#7d4fb0', borderRadius: 6 }] },
      options: { scales: eixos(), plugins: { legend: { display: false } } },
    });
    await rotaDia();
  };

  async function rotaDia() {
    const r = await get('rep/rota', { rep: id, data: dia });
    mapa?.remove();
    mapa = criarMapa($('#mapa-dia', el));
    $('#resumo-dia', el).textContent = r.visitas.length
      ? `${r.visitas.length} visita(s) · ${fmt.km(r.totais.km)} · ${fmt.min(r.totais.campo_min)} em campo (${fmt.hora(r.visitas[0].checkin_em)} às ${fmt.hora(r.visitas[r.visitas.length - 1].checkout_em || r.visitas[r.visitas.length - 1].checkin_em)})`
      : 'Nenhuma visita neste dia.';
    if (!mapa) return;
    const pts = [];
    r.visitas.forEach((v, i) => {
      if (v.trecho_geometria) { const l = decodificar(v.trecho_geometria); L.polyline(l, { color: '#6a3d9a', weight: 4, opacity: 0.8 }).addTo(mapa); pts.push(...l); }
      pts.push([v.checkin_lat, v.checkin_lng]);
      L.marker([v.checkin_lat, v.checkin_lng], { icon: iconeNumero(i + 1, { ok: v.status === 'concluida' }) }).addTo(mapa)
        .bindPopup(`<b>${i + 1}. ${v.medico.replace(/</g, '&lt;')}</b><br>${fmt.hora(v.checkin_em)} – ${v.checkout_em ? fmt.hora(v.checkout_em) : '…'}`);
    });
    enquadrar(mapa, pts, 15);
  }

  await barraFiltros($('#filtros', el), f, carregar, { rep: false });
  el.addEventListener('click', (e) => {
    if (e.target.closest('[data-voltar]')) { history.back(); return; }
    const a = e.target.closest('[data-ir]'); if (a) ir(a.dataset.ir);
  });
  el.addEventListener('change', (e) => { if (e.target.id === 'dia' && e.target.value) { dia = e.target.value; rotaDia(); } });
  await carregar();
  return () => mapa?.remove();
}
