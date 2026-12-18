// Cadastro de médicos: lista com busca e filtros, ficha com histórico e formulário.
import { estado, get, post, put, del, carregarLookups, ehGestao, ApiErro } from '../core/api.js';
import {
  html, raw, icone, render, $, fmt, chipStatus, chipsAlertas, STATUS, opcoes, dadosForm, toast, erro, confirmar, modal,
  vazio, linkMapa, linkWhats, debounce, marcarErroCampo, hojeISO, somarDias, chipRetorno, UFS, cidadesSugeridas, ligarCidade,
} from '../core/ui.js';
import { medicosCache, filtrarMedicos } from '../core/offline.js';
import { criarMapa, enquadrar } from '../core/mapa.js';

export default async function (ctx) {
  if (ctx.rota === 'medicos/novo') return formulario(ctx, null);
  if (ctx.rota === 'medicos/:id/editar') return formulario(ctx, +ctx.params.id);
  if (ctx.rota === 'medicos/:id') return ficha(ctx, +ctx.params.id);
  return lista(ctx);
}

const podeEditar = () => estado.usuario.papel !== 'recepcao';
const GEO = { endereco: 'aproximada pelo endereço', checkin: 'confirmada em visita', manual: 'definida manualmente' };

// ---------------------------------------------------------------------------------------------
async function lista({ el, query, ir }) {
  const lk = await carregarLookups();
  const gestao = ehGestao();
  const f = {
    q: query.q || '', status: query.status || '', cidade: query.cidade || '', rep: query.rep || '',
    especialidade: query.especialidade || '', ordem: query.ordem || 'nome', meus: query.meus || '', retorno: query.retorno || '', pagina: 1,
  };
  let itens = [];
  let total = 0;
  let offline = false;

  render(el, html`
    <div class="titulo-pagina">
      <h1>${icone('estetoscopio')}Médicos</h1>
      ${podeEditar() ? html`<button class="btn peq" data-ir="medicos/novo">${icone('mais')} Novo</button>` : ''}
      ${gestao ? html`<a class="btn peq sec" href="#/admin/importar">${icone('subir')} Importar</a>` : ''}
    </div>
    <div class="busca">${icone('busca')}<input type="search" id="q" placeholder="Buscar médico, clínica ou cidade" value="${f.q}"></div>
    ${gestao ? html`<div class="filtros">
      <div class="campo"><label>Cidade</label><select data-f="cidade">${opcoes(lk.cidades, f.cidade, { vazio: 'Todas' })}</select></div>
      <div class="campo"><label>Representante</label><select data-f="rep">${opcoes(lk.representantes || [], f.rep, { vazio: 'Todos' })}</select></div>
      <div class="campo"><label>Especialidade</label><select data-f="especialidade">${opcoes(lk.especialidades, f.especialidade, { vazio: 'Todas' })}</select></div>
      <div class="campo"><label>Ordenar por</label><select data-f="ordem">${opcoes([
        { id: 'nome', nome: 'Nome' }, { id: 'recentes', nome: 'Cadastro mais recente' }, { id: 'visita', nome: 'Visita mais recente' },
        { id: 'sem_visita', nome: 'Há mais tempo sem visita' }, { id: 'encaminhamentos', nome: 'Mais encaminhamentos' }, { id: 'cidade', nome: 'Cidade' },
      ], f.ordem)}</select></div>
    </div>` : html`<label class="check" style="margin-bottom:10px">${raw(`<input type="checkbox" id="meus" ${f.meus ? 'checked' : ''}>`)} Somente minha carteira</label>`}
    <div class="chips" id="chips"></div>
    <div class="cartao" style="padding:6px 12px"><ul class="lista" id="lista"></ul></div>
    <div class="paginacao" id="mais"></div>`);

  const desenhar = (cont) => {
    const chip = ([k, t, n]) => html`<button data-status="${k}" class="${f.status === k && !f.retorno ? 'ativo' : ''}">${t} (${fmt.num(n)})</button>`;
    render($('#chips', el), html`${chip(['', 'Todos', cont.todos])}
      <button data-retorno class="${f.retorno ? 'ativo' : ''}">Nova visita (${fmt.num(cont.retorno)})</button>
      ${[['parceiro', 'Parceiros', cont.parceiro], ['negociacao', 'Negociação', cont.negociacao], ['prospectado', 'Prospectados', cont.prospectado]].map(chip)}`);
    render($('#lista', el), itens.length ? html`${itens.map((m) => html`
      <li class="clicavel" data-ir="medicos/${m.id}">
        <div class="ic">${icone('estetoscopio')}</div>
        <div class="flex1">
          <div class="t">${m.nome}</div>
          <div class="s">${m.especialidade || 'Sem especialidade'}</div>
          <div class="s">${[m.cidade, m.bairro].filter(Boolean).join(' / ')}
            ${gestao && m.representante ? html` · ${m.representante}` : ''}
            ${m.visitas !== undefined ? html` · ${fmt.num(m.visitas)} visita(s)${m.ultima_visita ? `, última ${fmt.relativo(m.ultima_visita)}` : ''}` : ''}
            ${m.encaminhamentos ? html` · <b style="color:var(--verde-escuro)">${m.encaminhamentos} encam.</b>` : ''}</div>
          ${chipRetorno(m.retorno_em)}${f.retorno && m.retorno_motivo ? html` <span class="s">${m.retorno_motivo}</span>` : ''}
        </div>
        ${chipStatus(m.status)}${icone('seta', 'seta')}
      </li>`)}` : vazio(f.q ? 'Nenhum médico encontrado para esta busca.' : f.retorno ? 'Nenhum médico marcado para receber nova visita.' : 'Nenhum médico cadastrado ainda.', 'estetoscopio'));
    render($('#mais', el), itens.length < total ? html`<button class="btn sec" id="carregar-mais">Carregar mais (${fmt.num(total - itens.length)} restantes)</button>` : (offline ? html`<span class="chip alerta">Sem internet: mostrando a lista salva no celular</span>` : ''));
  };

  const buscar = async (acrescentar = false) => {
    try {
      const r = await get('medicos', { ...f, limite: 50 });
      offline = false;
      itens = acrescentar ? itens.concat(r.itens) : r.itens;
      total = r.total;
      desenhar(r.contagem);
    } catch (e) {
      if (!(e instanceof ApiErro && e.offline)) throw e;
      offline = true;
      let l = filtrarMedicos(await medicosCache(), f.q);
      if (f.meus) l = l.filter((m) => m.representante_id === estado.usuario.id);
      const cont = { todos: l.length, parceiro: 0, negociacao: 0, prospectado: 0, retorno: l.filter((m) => m.retorno_em).length };
      l.forEach((m) => { cont[m.status]++; });
      if (f.status) l = l.filter((m) => m.status === f.status);
      if (f.retorno) l = l.filter((m) => m.retorno_em).sort((a, b) => a.retorno_em.localeCompare(b.retorno_em));
      itens = l.slice(0, 200);
      total = itens.length;
      desenhar(cont);
    }
  };
  const atualizarUrl = () => history.replaceState(null, '', `#/medicos?${new URLSearchParams(Object.entries(f).filter(([k, v]) => v && k !== 'pagina' && !(k === 'ordem' && v === 'nome')))}`);

  $('#q', el).addEventListener('input', debounce((e) => { f.q = e.target.value; f.pagina = 1; atualizarUrl(); buscar().catch(erro); }, 300));
  el.addEventListener('change', (e) => {
    if (e.target.dataset.f) { f[e.target.dataset.f] = e.target.value; f.pagina = 1; atualizarUrl(); buscar().catch(erro); }
    if (e.target.id === 'meus') { f.meus = e.target.checked ? '1' : ''; atualizarUrl(); buscar().catch(erro); }
  });
  el.addEventListener('click', (e) => {
    const s = e.target.closest('[data-status]');
    if (s) { f.status = s.dataset.status; f.retorno = ''; f.pagina = 1; atualizarUrl(); buscar().catch(erro); return; }
    if (e.target.closest('[data-retorno]')) { f.retorno = '1'; f.status = ''; f.pagina = 1; atualizarUrl(); buscar().catch(erro); return; }
    if (e.target.closest('#carregar-mais')) { f.pagina++; buscar(true).catch(erro); return; }
    const a = e.target.closest('[data-ir]');
    if (a) ir(a.dataset.ir);
  });
  await buscar();
}

// ---------------------------------------------------------------------------------------------
async function ficha({ el, params, ir }) {
  const id = +params.id;
  let mapa = null;
  const d = await get(`medicos/${id}`);
  const m = d.medico;
  const gestao = ehGestao();
  const rep = estado.usuario.papel === 'representante';
  const endereco = [m.endereco, m.bairro, m.cidade, m.uf].filter(Boolean).join(', ');

  render(el, html`
    <div class="titulo-pagina"><button class="btn-icone" data-voltar>${icone('voltar')}</button><h1 class="flex1">Ficha do médico</h1>
      ${podeEditar() ? html`<button class="btn peq sec" data-ir="medicos/${id}/editar">${icone('lapis')} Editar</button>` : ''}</div>
    ${!m.ativo ? html`<div class="aviso ambar">Este médico está inativo.</div>` : ''}
    <div class="cartao">
      <div class="linha" style="align-items:flex-start">
        <div class="avatar">${fmt.iniciais(m.nome)}</div>
        <div class="flex1"><h2>${m.nome}</h2><div class="muted">${[m.especialidade, m.crm].filter(Boolean).join(' · ')}</div>
          <div style="margin-top:6px">${chipStatus(m.status)}</div></div>
      </div>
      <dl class="kv" style="margin-top:14px">
        ${m.clinica ? html`<dt>Consultório</dt><dd>${m.clinica}</dd>` : ''}
        ${endereco ? html`<dt>Endereço</dt><dd>${endereco}</dd>` : ''}
        ${m.telefone ? html`<dt>Telefone</dt><dd>${m.telefone}</dd>` : ''}
        ${m.email ? html`<dt>E-mail</dt><dd>${m.email}</dd>` : ''}
        <dt>Responsável</dt><dd>${m.representante || '—'}</dd>
        ${m.unidade ? html`<dt>Unidade</dt><dd>${m.unidade}</dd>` : ''}
        <dt>Cadastro</dt><dd>${fmt.data(m.created_at)}${m.criado_por_nome ? ` por ${m.criado_por_nome}` : ''}</dd>
      </dl>
      ${m.observacoes ? html`<p class="pequeno" style="white-space:pre-line">${m.observacoes}</p>` : ''}
      <div class="acoes" style="margin-top:12px">
        ${m.telefone ? html`<a class="btn sec peq" href="tel:${m.telefone.replace(/[^\d+]/g, '')}">${icone('telefone')} Ligar</a>` : ''}
        ${m.telefone && m.whatsapp ? html`<a class="btn sec peq" href="${linkWhats(m.telefone)}" target="_blank" rel="noopener">${icone('whatsapp')} WhatsApp</a>` : ''}
        ${endereco || m.lat ? html`<a class="btn sec peq" href="${linkMapa(m)}" target="_blank" rel="noopener">${icone('navegar')} Como chegar</a>` : ''}
      </div>
      ${rep && m.ativo ? html`<div class="acoes" style="margin-top:8px">
        <button class="btn" data-ir="visita/nova?medico=${id}">${icone('pinMais')} Registrar visita</button>
        <button class="btn contorno" id="btn-roteiro">${icone('rota')} Roteiro de hoje</button></div>` : ''}
    </div>

    ${m.ativo && (podeEditar() || m.retorno_em) ? html`<div class="cartao">
      <h3 class="cartao-titulo">Próxima visita ${podeEditar() ? html`<button class="btn peq sec" id="btn-retorno">${icone('calendario')} ${m.retorno_em ? 'Alterar' : 'Marcar nova visita'}</button>` : ''}</h3>
      ${m.retorno_em ? html`${chipRetorno(m.retorno_em)}${m.retorno_motivo ? html`<p class="pequeno" style="margin:8px 0 0">${m.retorno_motivo}</p>` : ''}`
        : html`<p class="muted pequeno" style="margin:0">Este médico não está marcado para receber nova visita.</p>`}
    </div>` : ''}

    <div class="grade g3 trio">
      <div class="indicador"><div class="rot">Visitas</div><div class="val">${fmt.num(d.visitas.length)}</div><div class="muted pequeno">${d.visitas[0] ? `última ${fmt.relativo(d.visitas[0].checkin_em)}` : 'nenhuma'}</div></div>
      <div class="indicador"><div class="rot">Encaminhamentos</div><div class="val">${fmt.num(d.encaminhamentos.total)}</div><div class="muted pequeno">${d.encaminhamentos.ult30} nos últimos 30 dias</div></div>
      <div class="indicador"><div class="rot">Último encaminh.</div><div class="val" style="font-size:18px">${d.encaminhamentos.ultimo ? fmt.data(d.encaminhamentos.ultimo) : '—'}</div></div>
    </div>

    <div class="cartao" style="margin-top:14px">
      <h3 class="cartao-titulo">Localização do consultório ${gestao ? html`<button class="btn peq sec" id="btn-local">${icone('pin')} Ajustar no mapa</button>` : ''}</h3>
      ${m.lat ? html`<div class="mapa" id="mapa" style="height:220px"></div><p class="pequeno muted" style="margin-bottom:0">Posição ${GEO[m.geo_fonte] || ''}. O check-in só é aceito a até ${estado.config.raio_checkin_m || 150} m deste ponto.</p>`
        : html`<p class="muted pequeno" style="margin:0">Ainda sem localização. Ela será definida automaticamente no primeiro check-in${gestao ? ' ou pode ser marcada no mapa' : ''}.</p>`}
    </div>

    <div class="cartao">
      <h3 class="cartao-titulo">Histórico de visitas</h3>
      ${d.visitas.length ? html`<ul class="lista">${d.visitas.map((v) => html`<li>
        <div class="ic">${icone('calendario')}</div>
        <div class="flex1"><div class="t">${fmt.dataHora(v.checkin_em)} · ${v.representante}</div>
          <div class="s">${v.status === 'em_andamento' ? 'Em andamento' : fmt.min(v.duracao_min)}${v.checkin_distancia !== null ? ` · check-in a ${fmt.dist(v.checkin_distancia)}` : ''}</div>
          ${v.observacoes ? html`<div class="pequeno" style="white-space:pre-line;margin-top:4px">${v.observacoes}</div>` : ''}
          ${gestao ? chipsAlertas(v.alertas) : ''}</div></li>`)}</ul>` : html`<p class="muted pequeno" style="margin:0">Nenhuma visita registrada.</p>`}
    </div>

    <div class="cartao">
      <h3 class="cartao-titulo">Classificação ao longo do tempo</h3>
      <ul class="lista">${d.historico_status.map((h) => html`<li><div class="flex1"><div class="t">${h.status_anterior ? html`${STATUS[h.status_anterior]} → ` : 'Cadastrado como '}${STATUS[h.status_novo]}</div>
        <div class="s">${fmt.dataHora(h.created_at)}${h.usuario ? ` · ${h.usuario}` : ''}</div></div></li>`)}</ul>
    </div>
    ${gestao ? html`<button class="btn perigo bloco" id="btn-excluir">${icone('lixo')} ${m.ativo ? 'Inativar / excluir médico' : 'Excluir definitivamente'}</button>` : ''}`);

  if (m.lat) {
    mapa = criarMapa($('#mapa', el), { centro: [m.lat, m.lng], zoom: 16 });
    if (mapa) {
      L.marker([m.lat, m.lng]).addTo(mapa);
      L.circle([m.lat, m.lng], { radius: estado.config.raio_checkin_m || 150, color: '#2fa85a', weight: 1, fillOpacity: 0.1 }).addTo(mapa);
    }
  }

  el.addEventListener('click', async (e) => {
    if (e.target.closest('[data-voltar]')) { history.back(); return; }
    const a = e.target.closest('[data-ir]');
    if (a) { ir(a.dataset.ir); return; }
    if (e.target.closest('#btn-roteiro')) {
      try { await post('roteiro', { medico_id: id, data: hojeISO() }); toast('Adicionado ao roteiro de hoje.', 'ok'); } catch (ex) { erro(ex); }
    }
    if (e.target.closest('#btn-retorno')) {
      const novo = await marcarRetorno(m);
      if (novo) {
        try {
          await put(`medicos/${id}`, novo);
          toast(novo.retorno_em ? 'Nova visita marcada.' : 'Marcação removida.', 'ok');
          medicosCache({ atualizar: true });
          ir(`medicos/${id}`);
        } catch (ex) { erro(ex); }
      }
    }
    if (e.target.closest('#btn-local')) {
      const novo = await escolherNoMapa(m);
      if (novo) {
        try { await put(`medicos/${id}`, novo); toast('Localização atualizada.', 'ok'); ir(`medicos/${id}`); } catch (ex) { erro(ex); }
      }
    }
    if (e.target.closest('#btn-excluir')) {
      if (!(await confirmar('Médicos com visitas ou encaminhamentos são apenas inativados (o histórico é mantido). Continuar?', { perigo: true, texto: 'Confirmar' }))) return;
      try {
        const r = await del(`medicos/${id}`);
        toast(r.inativado ? 'Médico inativado.' : 'Médico excluído.', 'ok');
        ir('medicos');
      } catch (ex) { erro(ex); }
    }
  });
  return () => mapa?.remove();
}

/** Modal para marcar (ou desmarcar) que o médico precisa receber nova visita. */
function marcarRetorno(m) {
  let dados = null;
  return modal({
    titulo: 'Próxima visita',
    corpo: html`<form id="f-ret"><p class="muted pequeno" style="margin-top:0">${m.nome}</p>
      <div class="campo"><label>Quando</label><input type="date" name="retorno_em" min="${hojeISO()}" value="${m.retorno_em || somarDias(hojeISO(), 7)}"></div>
      <div class="campo"><label>Motivo (opcional)</label><input type="text" name="retorno_motivo" maxlength="160" value="${m.retorno_motivo || ''}" placeholder="Ex.: levar material, retomar conversa"></div></form>`,
    acoes: [...(m.retorno_em ? [{ texto: 'Remover', valor: 'remover', classe: 'perigo' }] : []), { texto: 'Cancelar', valor: null, classe: 'sec' }, { texto: 'Salvar', valor: 'salvar' }],
    antesDeFechar: (v, el) => {
      dados = v === 'remover' ? { retorno_em: null } : dadosForm(el.querySelector('#f-ret'));
      if (v === 'salvar' && !dados.retorno_em) { toast('Informe a data.', 'erro'); return false; }
      return true;
    },
  }).then((v) => (v ? dados : null));
}

/** Modal com mapa para marcar a posição do consultório. */
function escolherNoMapa(m) {
  let ponto = m.lat ? [m.lat, m.lng] : null;
  let mapa = null;
  return modal({
    titulo: 'Localização do consultório',
    largo: true,
    corpo: html`<p class="pequeno muted">Toque no mapa sobre a entrada do consultório. ${m.endereco ? html`<br>Endereço: <b>${[m.endereco, m.bairro, m.cidade].filter(Boolean).join(', ')}</b>` : ''}</p>
      <div class="mapa" id="mapa-escolha" style="height:380px"></div>`,
    acoes: [{ texto: 'Remover localização', valor: 'remover', classe: 'perigo' }, { texto: 'Cancelar', valor: null, classe: 'sec' }, { texto: 'Salvar', valor: 'salvar' }],
    aoAbrir: (el) => {
      setTimeout(() => {
        mapa = criarMapa(el.querySelector('#mapa-escolha'), { centro: ponto || [-19.92, -43.94], zoom: ponto ? 17 : 12 });
        if (!mapa) return;
        let mk = ponto ? L.marker(ponto, { draggable: true }).addTo(mapa) : null;
        mapa.on('click', (ev) => {
          ponto = [ev.latlng.lat, ev.latlng.lng];
          if (mk) mk.setLatLng(ev.latlng); else mk = L.marker(ev.latlng, { draggable: true }).addTo(mapa);
          mk.on('dragend', () => { const ll = mk.getLatLng(); ponto = [ll.lat, ll.lng]; });
        });
        mk?.on('dragend', () => { const ll = mk.getLatLng(); ponto = [ll.lat, ll.lng]; });
      }, 50);
    },
  }).then((v) => {
    mapa?.remove();
    if (v === 'salvar' && ponto) return { lat: ponto[0], lng: ponto[1] };
    if (v === 'remover') return { lat: null, lng: null };
    return null;
  });
}

// ---------------------------------------------------------------------------------------------
async function formulario({ el, ir }, id) {
  const lk = await carregarLookups();
  const gestao = ehGestao();
  const m = id ? (await get(`medicos/${id}`)).medico : { status: 'prospectado', uf: lk.unidades.find((u) => u.id === estado.usuario.unidade_id)?.uf || 'MG', whatsapp: 1, ativo: 1, unidade_id: estado.usuario.unidade_id };

  render(el, html`
    <div class="titulo-pagina"><button class="btn-icone" data-voltar>${icone('voltar')}</button><h1>${id ? 'Editar médico' : 'Novo médico'}</h1></div>
    <form class="cartao" id="f-med" novalidate>
      <div class="campo"><label>Nome <span class="obr">*</span></label><input type="text" name="nome" value="${m.nome || ''}" required placeholder="Dr(a). Nome Sobrenome"></div>
      <div class="grade g2">
        <div class="campo"><label>Especialidade</label><select name="especialidade_id">${opcoes(lk.especialidades, m.especialidade_id, { vazio: 'Selecione' })}</select></div>
        <div class="campo"><label>CRM</label><input type="text" name="crm" value="${m.crm || ''}"></div>
      </div>
      <div class="campo"><label>Consultório / Clínica</label><input type="text" name="clinica" value="${m.clinica || ''}"></div>
      <div class="grade g2">
        <div class="campo"><label>Telefone</label><input type="tel" name="telefone" value="${m.telefone || ''}" inputmode="tel"></div>
        <div class="campo"><label>E-mail</label><input type="email" name="email" value="${m.email || ''}"></div>
      </div>
      <label class="check" style="margin-bottom:12px">${raw(`<input type="checkbox" name="whatsapp" ${m.whatsapp ? 'checked' : ''}>`)} O telefone tem WhatsApp</label>
      <div class="campo"><label>Endereço (rua e número)</label><input type="text" name="endereco" value="${m.endereco || ''}"></div>
      <div class="grade g2">
        <div class="campo"><label>Bairro</label><input type="text" name="bairro" value="${m.bairro || ''}"></div>
        <div class="campo"><label>Cidade</label><input type="text" name="cidade" value="${m.cidade || ''}" list="cidades-f"></div>
      </div>
      <div class="grade g2">
        <div class="campo"><label>UF</label><select name="uf">${opcoes(UFS, m.uf, { vazio: '—' })}</select></div>
        <div class="campo"><label>CEP</label><input type="text" name="cep" value="${m.cep || ''}" inputmode="numeric"></div>
      </div>
      <datalist id="cidades-f">${cidadesSugeridas(lk).map((c) => html`<option value="${c}">`)}</datalist>
      <div class="campo"><label>Classificação</label><select name="status">${opcoes(Object.entries(STATUS).map(([k, v]) => ({ id: k, nome: v })), m.status)}</select></div>
      <div class="campo"><label>Unidade</label><select name="unidade_id">${opcoes(lk.unidades, m.unidade_id, { vazio: 'Nenhuma' })}</select></div>
      <div class="grade g2">
        <div class="campo"><label>Próxima visita em</label><input type="date" name="retorno_em" value="${m.retorno_em || ''}"><div class="ajuda">Preencha se o médico precisa receber nova visita.</div></div>
        <div class="campo"><label>Motivo da próxima visita</label><input type="text" name="retorno_motivo" maxlength="160" value="${m.retorno_motivo || ''}"></div>
      </div>
      ${gestao ? html`
          <div class="campo"><label>Representante responsável</label><select name="representante_id">${opcoes((lk.representantes || []).filter((r) => r.ativo || r.id === m.representante_id), m.representante_id, { vazio: 'Nenhum' })}</select></div>
        ${id ? html`<label class="check" style="margin-bottom:12px">${raw(`<input type="checkbox" name="ativo" ${m.ativo ? 'checked' : ''}>`)} Ativo</label>` : ''}` : ''}
      <div class="campo"><label>Observações</label><textarea name="observacoes">${m.observacoes || ''}</textarea></div>
      <button class="btn bloco grande" type="submit">${icone('check')} Salvar</button>
    </form>`);

  const f = $('#f-med', el);
  ligarCidade(f, lk.unidades);
  el.addEventListener('click', (e) => { if (e.target.closest('[data-voltar]')) history.back(); });
  f.addEventListener('submit', async (e) => {
    e.preventDefault();
    const dados = dadosForm(f);
    const salvar = async (extra = {}) => (id ? put(`medicos/${id}`, { ...dados, ...extra }) : post('medicos', { ...dados, ...extra }));
    try {
      const r = await salvar();
      toast('Médico salvo.', 'ok');
      medicosCache({ atualizar: true });
      carregarLookups(true);
      ir(`medicos/${r.medico.id}`);
    } catch (ex) {
      if (ex instanceof ApiErro && ex.status === 409 && ex.dados.duplicado) {
        const dup = ex.dados.duplicado;
        const v = await modal({
          titulo: 'Possível duplicidade',
          corpo: html`<p>${ex.message}</p><p class="muted pequeno">${dup.nome} · ${dup.clinica || ''} ${dup.cidade || ''}</p>`,
          acoes: [{ texto: 'Abrir cadastro existente', valor: 'abrir', classe: 'sec' }, { texto: 'Cadastrar mesmo assim', valor: 'criar' }],
        });
        if (v === 'abrir') ir(`medicos/${dup.id}`);
        if (v === 'criar') {
          try { const r = await salvar({ ignorar_duplicado: true }); toast('Médico salvo.', 'ok'); ir(`medicos/${r.medico.id}`); } catch (ex2) { erro(ex2); }
        }
        return;
      }
      marcarErroCampo(f, ex.dados?.campo);
      erro(ex);
    }
  });
}
