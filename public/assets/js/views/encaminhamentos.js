// Encaminhamentos: a recepção registra qual médico indicou cada paciente (sem dados do paciente — LGPD).
import { estado, get, post, del, carregarLookups } from '../core/api.js';
import { html, icone, render, $, fmt, toast, erro, confirmar, opcoes, hojeISO, debounce, vazio, chipStatus, marcarErroCampo } from '../core/ui.js';
import { barraFiltros, filtroAtual, paramsFiltro } from './filtros.js';

export default async function ({ el, query }) {
  el.classList.add('largo');
  const lk = await carregarLookups();
  const f = filtroAtual(query);
  let medico = null;

  render(el, html`
    <div class="titulo-pagina"><h1>${icone('aperto')}Encaminhamentos</h1></div>
    <div class="grade g-auto">
      <form class="cartao" id="f-enc" autocomplete="off" novalidate>
        <h3 class="cartao-titulo">Registrar paciente encaminhado</h3>
        <div class="campo busca sem-icone"><label>Médico que indicou <span class="obr">*</span></label>
          <input type="text" id="b-med" placeholder="Digite o nome do médico" name="medico_id">
          <div class="sugestoes oculto" id="sug"></div></div>
        <div id="med-sel"></div>
        <div class="grade g2">
          <div class="campo"><label>Data do atendimento</label><input type="date" name="data" value="${hojeISO()}" max="${hojeISO()}"></div>
          <div class="campo"><label>Quantidade de pacientes</label><input type="number" name="quantidade" value="1" min="1" max="50"></div>
        </div>
        <div class="grade g2">
          <div class="campo"><label>Código interno (opcional)</label><input type="text" name="paciente_ref" maxlength="40" placeholder="Nº do prontuário"></div>
          <div class="campo"><label>Unidade</label><select name="unidade_id">${opcoes(lk.unidades, estado.usuario.unidade_id, { vazio: '—' })}</select></div>
        </div>
        <div class="campo"><label>Observação</label><input type="text" name="observacao" maxlength="255"></div>
        <div class="aviso ambar pequeno">LGPD: não informe nome, CPF ou dados de saúde do paciente. Use, se quiser, apenas o código interno do prontuário.</div>
        <button class="btn bloco">${icone('check')} Registrar encaminhamento</button>
      </form>
      <div class="cartao"><h3 class="cartao-titulo">Por que registrar?</h3>
        <p class="pequeno">Cada encaminhamento mostra quais médicos realmente indicam pacientes para a clínica. Esse dado alimenta a <b>taxa de conversão</b>,
        o <b>ranking dos representantes</b> e os relatórios do painel do gestor.</p>
        <p class="pequeno">Registre no momento do atendimento, perguntando ao paciente: <i>“Qual médico indicou a Gerar in Vitro?”</i></p></div>
    </div>
    <div id="filtros"></div>
    <div class="cartao"><h3 class="cartao-titulo">Lançamentos <span class="muted pequeno" id="total"></span></h3><div class="tabela-wrap" id="tabela"></div></div>`);

  const form = $('#f-enc', el);
  const inp = $('#b-med', el);
  const sug = $('#sug', el);
  const selecionar = (m) => {
    medico = m;
    render($('#med-sel', el), m ? html`<div class="aviso linha"><div class="flex1"><b>${m.nome}</b> ${chipStatus(m.status)}<br><span class="pequeno">${[m.especialidade, m.cidade, m.representante].filter(Boolean).join(' · ')}</span></div>
      <button type="button" class="btn-link" id="trocar">Trocar</button></div>` : '');
    inp.closest('.campo').classList.toggle('oculto', !!m);
    if (!m) { inp.value = ''; inp.focus(); }
  };
  inp.addEventListener('input', debounce(async () => {
    const q = inp.value.trim();
    if (q.length < 2) { sug.classList.add('oculto'); return; }
    try {
      const r = await get('medicos', { q, limite: 10 });
      sug._itens = r.itens;
      render(sug, r.itens.length ? html`${r.itens.map((m, i) => html`<button type="button" data-i="${i}"><b>${m.nome}</b> ${chipStatus(m.status)}<br>
        <span class="pequeno muted">${[m.especialidade, m.clinica, m.cidade].filter(Boolean).join(' · ')}</span></button>`)}`
        : html`<div class="vazio pequeno">Nenhum médico encontrado. Peça ao gestor para cadastrá-lo.</div>`);
      sug.classList.remove('oculto');
    } catch (e) { erro(e); }
  }, 250));
  sug.addEventListener('click', (e) => { const b = e.target.closest('[data-i]'); if (b) { selecionar(sug._itens[+b.dataset.i]); sug.classList.add('oculto'); } });
  el.addEventListener('click', (e) => { if (e.target.closest('#trocar')) selecionar(null); });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!medico) { toast('Selecione o médico.', 'erro'); inp.focus(); return; }
    const d = Object.fromEntries(new FormData(form));
    try {
      await post('encaminhamentos', { ...d, medico_id: medico.id, quantidade: +d.quantidade || 1, unidade_id: d.unidade_id || null });
      toast(`Encaminhamento registrado para ${medico.nome}.`, 'ok');
      form.paciente_ref.value = '';
      form.observacao.value = '';
      form.quantidade.value = 1;
      selecionar(null);
      carregar();
    } catch (ex) { marcarErroCampo(form, ex.dados?.campo); erro(ex); }
  });

  const podeExcluir = (x) => estado.usuario.papel !== 'recepcao'
    || (x.registrado_por_id === estado.usuario.id && Date.now() - new Date(x.created_at.replace(' ', 'T')).getTime() < 86400000);
  const carregar = async () => {
    const r = await get('encaminhamentos', { ...paramsFiltro(f), limite: 200 });
    $('#total', el).textContent = `${fmt.num(r.total)} no período`;
    render($('#tabela', el), r.itens.length ? html`<table class="tabela"><thead><tr><th>Data</th><th>Médico</th><th class="so-largo">Cidade</th><th>Representante</th><th class="so-largo">Unidade</th><th class="so-largo">Código</th><th class="so-largo">Registrado por</th><th></th></tr></thead>
      <tbody>${r.itens.map((x) => html`<tr><td>${fmt.data(x.data)}</td><td><a href="#/medicos/${x.medico_id}"><b>${x.medico}</b></a><div class="pequeno muted">${x.especialidade || ''}</div></td>
        <td class="so-largo">${x.cidade || ''}</td><td>${x.representante || '—'}</td><td class="so-largo">${x.unidade || ''}</td><td class="so-largo">${x.paciente_ref || ''}</td><td class="so-largo">${x.registrado_por || ''}</td>
        <td>${podeExcluir(x) ? html`<button class="btn-icone" data-excluir="${x.id}" title="Excluir">${icone('lixo')}</button>` : ''}</td></tr>`)}</tbody></table>`
      : vazio('Nenhum encaminhamento no período.', 'aperto'));
  };
  el.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-excluir]');
    if (b && await confirmar('Excluir este lançamento?', { perigo: true, texto: 'Excluir' })) {
      try { await del(`encaminhamentos/${b.dataset.excluir}`); toast('Excluído.'); carregar(); } catch (ex) { erro(ex); }
    }
  });
  await barraFiltros($('#filtros', el), f, carregar, { rep: estado.usuario.papel !== 'recepcao' });
  await carregar();
}
