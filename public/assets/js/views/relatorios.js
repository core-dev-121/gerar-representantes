// Relatórios em PDF e Excel com os filtros de período, representante, cidade e unidade.
import { qs } from '../core/api.js';
import { html, icone, render, $ } from '../core/ui.js';
import { barraFiltros, filtroAtual, paramsFiltro, textoPeriodo } from './filtros.js';

const RELATORIOS = [
  ['desempenho', 'Desempenho dos representantes', 'Ranking, visitas, novos médicos e parceiros, encaminhamentos, metas e resultados por cidade.', 'equipe'],
  ['visitas', 'Visitas', 'Todas as visitas com horários de check-in e check-out, duração, distância do consultório, km e alertas.', 'calendario'],
  ['quilometragem', 'Quilometragem e deslocamento', 'Km, tempo de deslocamento e tempo em campo por representante e por dia.', 'carro'],
  ['medicos', 'Cadastro de médicos', 'Médicos com classificação, responsável, visitas e encaminhamentos no período.', 'estetoscopio'],
  ['encaminhamentos', 'Encaminhamentos', 'Pacientes encaminhados por médico e lançamentos da recepção.', 'aperto'],
];

export default async function ({ el, query }) {
  el.classList.add('largo');
  const f = filtroAtual(query);
  render(el, html`<div class="titulo-pagina"><h1>${icone('grafico')}Relatórios</h1></div>
    <div id="filtros"></div><p class="subtitulo" id="per"></p><div class="grade g-auto" id="cards"></div>`);
  const desenhar = () => {
    $('#per', el).textContent = `Os relatórios usam os filtros acima (${textoPeriodo(f)}).`;
    render($('#cards', el), html`${RELATORIOS.map(([tipo, titulo, desc, ic]) => {
      const p = qs(paramsFiltro(f));
      const base = `api/relatorios/${tipo}${p}${p ? '&' : '?'}formato=`;
      return html`<div class="cartao">
        <div class="linha" style="align-items:flex-start"><div class="ic avatar peq">${icone(ic)}</div>
          <div class="flex1"><h3>${titulo}</h3><p class="pequeno muted" style="margin:4px 0 12px">${desc}</p></div></div>
        <div class="acoes">
          <a class="btn" href="${base}pdf" download>${icone('arquivo')} PDF</a>
          <a class="btn verde" href="${base}xlsx" download>${icone('planilha')} Excel</a>
        </div></div>`;
    })}`);
  };
  await barraFiltros($('#filtros', el), f, desenhar);
  desenhar();
}
