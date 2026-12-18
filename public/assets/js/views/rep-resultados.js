// Resultados do representante: metas, produtividade do mês, carteira e histórico de visitas.
import { get } from '../core/api.js';
import { html, icone, render, $, fmt, mesISO, chipsAlertas, STATUS } from '../core/ui.js';
import { grafico, eixos } from '../core/graficos.js';
import { blocoMetas } from './rep-inicio.js';

export default async function ({ el, query, ir }) {
  let mes = query.mes || mesISO();

  const carregar = async () => {
    const d = await get('rep/resultados', { mes });
    const totalVis = d.por_dia.reduce((s, x) => s + x.visitas, 0);
    const km = d.por_dia.reduce((s, x) => s + x.km, 0);
    const min = d.por_dia.reduce((s, x) => s + x.minutos, 0);
    const meses = [];
    for (let i = 0; i < 12; i++) { const dt = new Date(); dt.setDate(1); dt.setMonth(dt.getMonth() - i); meses.push(mesISO(dt)); }
    const carteira = { prospectado: 0, negociacao: 0, parceiro: 0 };
    d.carteira.forEach((c) => { carteira[c.status] = c.qtd; });

    render(el, html`
      <div class="titulo-pagina"><h1>${icone('grafico')}Resultados</h1>
        <select id="mes" style="width:auto">${meses.map((m) => html`<option value="${m}" ${m === mes ? 'selected' : ''}>${fmt.mes(m)}</option>`)}</select></div>
      <div class="grade g3 trio">
        <div class="indicador"><div class="rot">Visitas</div><div class="val">${fmt.num(totalVis)}</div></div>
        <div class="indicador"><div class="rot">Km</div><div class="val">${fmt.num(km, 0)}</div></div>
        <div class="indicador"><div class="rot">Em visitas</div><div class="val">${fmt.min(min)}</div></div>
      </div>
      <div style="margin-top:14px">${blocoMetas(d.metas)}</div>
      <div class="cartao"><h3 class="cartao-titulo">Visitas por dia</h3><div class="grafico baixo"><canvas id="g-dia"></canvas></div></div>
      <div class="cartao"><h3 class="cartao-titulo">Minha carteira de médicos</h3>
        ${Object.entries(carteira).map(([k, n]) => {
          const tot = Object.values(carteira).reduce((a, b) => a + b, 0) || 1;
          return html`<div class="barra-h"><span class="nome">${STATUS[k]}</span><div class="barra ${k === 'parceiro' ? 'verde' : ''}"><i style="width:${(n / tot) * 100}%"></i></div><b>${n}</b></div>`;
        })}
      </div>
      <div class="cartao"><h3 class="cartao-titulo">Histórico de visitas <span class="muted pequeno">${d.historico.length}</span></h3>
        ${d.historico.length ? html`<ul class="lista">${d.historico.map((v) => html`
          <li class="clicavel" data-medico="${v.medico_id}">
            <div class="flex1"><div class="t">${v.medico}</div>
              <div class="s">${fmt.diaSemana(v.checkin_em)} ${fmt.hora(v.checkin_em)} · ${v.status === 'em_andamento' ? 'em andamento' : fmt.min(v.duracao_min)}${v.trecho_km ? ` · ${fmt.km(v.trecho_km)}` : ''}</div>
              ${chipsAlertas(v.alertas)}</div>${icone('seta', 'seta')}</li>`)}</ul>` : html`<p class="muted pequeno" style="margin:0">Nenhuma visita neste mês.</p>`}
      </div>`);

    const dias = d.por_dia;
    grafico($('#g-dia', el), {
      type: 'bar',
      data: { labels: dias.map((x) => fmt.data(x.dia).slice(0, 5)), datasets: [{ label: 'Visitas', data: dias.map((x) => x.visitas), backgroundColor: '#7d4fb0', borderRadius: 6 }] },
      options: { scales: eixos(), plugins: { legend: { display: false } } },
    });
  };

  el.addEventListener('change', (e) => { if (e.target.id === 'mes') { mes = e.target.value; carregar(); } });
  el.addEventListener('click', (e) => { const li = e.target.closest('[data-medico]'); if (li) ir(`medicos/${li.dataset.medico}`); });
  await carregar();
}
