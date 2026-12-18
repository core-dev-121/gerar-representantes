// Painel do gestor: indicadores, ranking, conversão, quilometragem, gráficos e alertas.
import { get } from '../core/api.js';
import { html, icone, render, $, fmt, chipStatus, chipsAlertas, vazio, esqueleto } from '../core/ui.js';
import { grafico, cor, eixos, transparente } from '../core/graficos.js';
import { barraFiltros, filtroAtual, paramsFiltro, textoPeriodo } from './filtros.js';

function variacao(atual, anterior, { pp = false, inverso = false } = {}) {
  if (anterior === null || anterior === undefined || atual === null || atual === undefined) return html`<div class="var neutro">&nbsp;</div>`;
  if (pp) {
    const d = Math.round((atual - anterior) * 10) / 10;
    const cls = d === 0 ? 'neutro' : (d > 0) !== inverso ? '' : 'neg';
    return html`<div class="var ${cls}">${d > 0 ? '↑ +' : d < 0 ? '↓ ' : ''}${fmt.num(d, 1)} p.p.</div>`;
  }
  if (!anterior) return html`<div class="var neutro">${atual ? 'novo' : '—'}</div>`;
  const pct = Math.round(((atual - anterior) / anterior) * 100);
  const cls = pct === 0 ? 'neutro' : (pct > 0) !== inverso ? '' : 'neg';
  return html`<div class="var ${cls}" title="Período anterior: ${fmt.num(anterior)}">${pct > 0 ? '↑ +' : pct < 0 ? '↓ ' : ''}${pct}%</div>`;
}

export default async function ({ el, query, ir }) {
  el.classList.add('largo');
  const f = filtroAtual(query);
  render(el, html`
    <div class="titulo-pagina"><h1>${icone('casa')}Painel de Gestão</h1></div>
    <div id="filtros"></div>
    <div id="painel">${esqueleto(4)}</div>`);
  await barraFiltros($('#filtros', el), f, () => carregar());

  async function carregar() {
    const painel = $('#painel', el);
    const d = await get('dashboard', paramsFiltro(f));
    const k = d.kpis;
    const reps = d.representantes;
    const maxVis = Math.max(1, ...reps.map((r) => r.visitas));
    render(painel, html`
      <p class="subtitulo" style="margin-top:-6px">${textoPeriodo(f)} · comparado a ${textoPeriodo(d.anterior)}</p>
      <div class="grade g4">
        <div class="indicador clicavel" data-ir="visitas">${icone('calendario')}<div class="rot">Visitas</div><div class="val">${fmt.num(k.visitas.atual)}</div>${variacao(k.visitas.atual, k.visitas.anterior)}</div>
        <div class="indicador clicavel" data-ir="medicos?ordem=recentes">${icone('usuario')}<div class="rot">Médicos</div><div class="val">${fmt.num(k.medicos.total)}</div><div class="var neutro">+${fmt.num(k.medicos.novos)} novos</div></div>
        <div class="indicador clicavel" data-ir="medicos?status=parceiro">${icone('aperto')}<div class="rot">Parceiros</div><div class="val">${fmt.num(k.parceiros.total)}</div>${variacao(k.parceiros.total, k.parceiros.anterior)}</div>
        <div class="indicador">${icone('alvo')}<div class="rot">Conversão</div><div class="val">${fmt.pct(k.conversao.atual)}</div>${variacao(k.conversao.atual, k.conversao.anterior, { pp: true })}</div>
        <div class="indicador clicavel" data-ir="encaminhamentos">${icone('predio')}<div class="rot">Encaminhamentos</div><div class="val">${fmt.num(k.encaminhamentos.atual)}</div>${variacao(k.encaminhamentos.atual, k.encaminhamentos.anterior)}</div>
        <div class="indicador">${icone('carro')}<div class="rot">Km entre visitas</div><div class="val">${fmt.num(k.km.atual, 0)}</div>${variacao(k.km.atual, k.km.anterior)}</div>
        <div class="indicador">${icone('relogio')}<div class="rot">Tempo médio de visita</div><div class="val">${fmt.min(k.tempo_medio.atual)}</div>${variacao(k.tempo_medio.atual, k.tempo_medio.anterior)}</div>
        <div class="indicador clicavel" data-ir="visitas?alertas=1">${icone('alerta')}<div class="rot">Alertas a revisar</div><div class="val" style="color:${k.alertas ? 'var(--ambar)' : ''}">${fmt.num(k.alertas)}</div><div class="var neutro">${k.em_andamento} visita(s) em andamento</div></div>
      </div>

      <div class="grade g-auto" style="margin-top:14px">
        <div class="cartao"><h3 class="cartao-titulo">Visitas por representante</h3>
          ${reps.length ? reps.slice().sort((a, b) => b.visitas - a.visitas).map((r) => html`
            <div class="barra-h clicavel" data-ir="equipe/${r.id}" style="cursor:pointer"><span class="nome">${r.nome}</span>
              <div class="barra"><i style="width:${(r.visitas / maxVis) * 100}%"></i></div><b>${r.visitas}</b></div>`) : vazio('Sem representantes.')}
        </div>
        <div class="cartao"><h3 class="cartao-titulo">Produtividade <span class="muted pequeno">visitas por ${d.serie.granularidade}</span></h3>
          <div class="grafico"><canvas id="g-serie"></canvas></div></div>
        <div class="cartao"><h3 class="cartao-titulo">Funil de médicos</h3><div class="grafico baixo"><canvas id="g-funil"></canvas></div>
          <p class="pequeno muted" style="margin-bottom:0">${fmt.num(k.encaminhamentos.medicos)} médico(s) encaminharam pacientes no período · ${fmt.num(k.medicos_visitados.atual)} médicos visitados.</p></div>
      </div>

      <div class="cartao"><h3 class="cartao-titulo">Ranking de desempenho</h3>
        <div class="tabela-wrap"><table class="tabela"><thead><tr><th>#</th><th>Representante</th><th class="n">Visitas</th><th class="n">Médicos visitados</th>
          <th class="n">Novos médicos</th><th class="n">Novos parceiros</th><th class="n">Encaminh.</th><th class="n">Meta</th><th class="n">Pontos</th></tr></thead>
        <tbody>${reps.map((r) => html`<tr class="clicavel" data-ir="equipe/${r.id}">
          <td><span class="num" style="background:${r.posicao === 1 ? 'var(--verde)' : 'var(--roxo-2)'}">${r.posicao}</span></td>
          <td><b>${r.nome}</b>${r.alertas ? html` <span class="chip alerta">${r.alertas} alerta(s)</span>` : ''}</td>
          <td class="n">${r.visitas}</td><td class="n">${r.medicos_visitados}</td><td class="n">${r.novos_medicos}</td><td class="n">${r.novos_parceiros}</td>
          <td class="n">${r.encaminhamentos}</td><td class="n">${r.meta_pct !== null ? `${r.meta_pct}%` : '—'}</td><td class="n"><b>${r.pontos}</b></td></tr>`)}</tbody></table></div>
      </div>

      <div class="grade g-auto">
        <div class="cartao"><h3 class="cartao-titulo">Quilometragem e tempo</h3>
          <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Representante</th><th class="n">Km</th><th class="n">Km/dia</th><th class="n" title="Tempo de deslocamento">Desloc.</th><th class="n">Em visitas</th><th class="n" title="Tempo médio por visita">Média</th></tr></thead>
          <tbody>${reps.map((r) => html`<tr><td>${r.nome}</td><td class="n">${fmt.num(r.km, 1)}</td><td class="n">${r.dias_campo ? fmt.num(r.km / r.dias_campo, 1) : '—'}</td>
            <td class="n">${fmt.min(r.deslocamento_min)}</td><td class="n">${fmt.min(r.visita_min)}</td><td class="n">${fmt.min(r.tempo_medio)}</td></tr>`)}</tbody></table></div>
          <p class="pequeno muted" style="margin-bottom:0">Km calculados pela rota real entre visitas consecutivas do mesmo dia.</p>
        </div>
        <div class="cartao"><h3 class="cartao-titulo">Médicos que mais encaminharam</h3>
          ${d.top_encaminhadores.length ? html`<ul class="lista">${d.top_encaminhadores.map((t) => html`<li class="clicavel" data-ir="medicos/${t.id}">
            <div class="flex1"><div class="t">${t.nome}</div><div class="s">${[t.especialidade, t.cidade, t.representante].filter(Boolean).join(' · ')}</div></div>
            <b style="font-size:18px;color:var(--verde-escuro)">${t.qtd}</b></li>`)}</ul>` : vazio('Nenhum encaminhamento no período.', 'aperto')}
        </div>
      </div>

      <div class="grade g-auto">
        <div class="cartao"><h3 class="cartao-titulo">Por cidade</h3>
          <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Cidade</th><th class="n">Médicos</th><th class="n">Visitados</th><th class="n">Parceiros</th><th class="n">Conversão</th><th class="n">Encaminh.</th></tr></thead>
          <tbody>${d.cidades.map((c) => html`<tr><td>${c.cidade}</td><td class="n">${c.medicos}</td><td class="n">${c.visitados}</td><td class="n">${c.parceiros}</td>
            <td class="n">${c.medicos ? fmt.pct((c.parceiros / c.medicos) * 100) : '—'}</td><td class="n">${c.encaminhamentos}</td></tr>`)}</tbody></table></div>
        </div>
        <div class="cartao"><h3 class="cartao-titulo">Alertas recentes <a class="pequeno" href="#/visitas?alertas=1">Ver todos</a></h3>
          ${d.alertas.length ? html`<ul class="lista">${d.alertas.map((a) => html`<li class="clicavel" data-ir="visitas?alertas=1&abrir=${a.id}">
            <div class="ic" style="background:var(--ambar-claro);color:var(--ambar)">${icone('alerta')}</div>
            <div class="flex1"><div class="t">${a.representante} → ${a.medico}</div><div class="s">${fmt.dataHora(a.checkin_em)}</div>${chipsAlertas(a.alertas)}</div></li>`)}</ul>`
            : vazio('Nenhum alerta pendente. 👍', 'checkCirculo')}
        </div>
      </div>`);

    const s = d.serie;
    const rotulo = (l) => (s.granularidade === 'mes' ? fmt.mes(l.slice(0, 7)) : fmt.data(l).slice(0, 5));
    grafico($('#g-serie', el), {
      type: 'line',
      data: {
        labels: s.labels.map(rotulo),
        datasets: s.series.map((x, i) => ({ label: x.nome, data: x.dados, borderColor: cor(i), backgroundColor: transparente(cor(i)), cubicInterpolationMode: 'monotone', pointRadius: 2, fill: s.series.length === 1 })),
      },
      options: { scales: eixos(), interaction: { mode: 'index', intersect: false } },
    });
    grafico($('#g-funil', el), {
      type: 'bar',
      data: {
        labels: ['Prospectados', 'Em negociação', 'Parceiros'],
        datasets: [{ data: [d.funil.prospectado, d.funil.negociacao, d.funil.parceiro], backgroundColor: ['#b99ae0', '#f6c64a', '#2fa85a'], borderRadius: 8 }],
      },
      options: { indexAxis: 'y', scales: eixos({ x: { beginAtZero: true, grid: { color: '#f0ebf6' } }, y: { grid: { display: false } } }), plugins: { legend: { display: false } } },
    });
  }

  el.addEventListener('click', (e) => { const a = e.target.closest('[data-ir]'); if (a) ir(a.dataset.ir); });
  await carregar();
}

export { chipStatus };
