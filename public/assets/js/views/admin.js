// Painel administrativo: usuários, unidades, especialidades, metas, importação, configurações, auditoria e sistema.
import { estado, get, post, put, del, carregarLookups, ehAdmin } from '../core/api.js';
import { html, raw, icone, render, $, fmt, toast, erro, confirmar, modal, opcoes, dadosForm, mesISO, vazio, marcarErroCampo, UFS } from '../core/ui.js';
import { medicosCache } from '../core/offline.js';

const PAPEIS = { admin: 'Administrador', gestor: 'Gestor', representante: 'Representante', recepcao: 'Recepção' };

export default async function ({ el, params, ir }) {
  el.classList.add('largo');
  const abas = [
    ['usuarios', 'Usuários', 'equipe'], ['metas', 'Metas', 'alvo'], ['importar', 'Importar médicos', 'subir'], ['especialidades', 'Especialidades', 'estetoscopio'],
    ...(ehAdmin() ? [['unidades', 'Unidades', 'predio'], ['config', 'Configurações', 'engrenagem'], ['auditoria', 'Auditoria', 'historico'], ['sistema', 'Sistema', 'escudo']] : []),
  ];
  const aba = abas.some(([a]) => a === params.aba) ? params.aba : 'usuarios';
  render(el, html`<div class="titulo-pagina"><h1>${icone('engrenagem')}Administração</h1></div>
    <nav class="abas">${abas.map(([a, t]) => html`<a href="#/admin/${a}" class="${a === aba ? 'ativo' : ''}">${t}</a>`)}</nav>
    <div id="aba"></div>`);
  const alvo = $('#aba', el);
  const telas = { usuarios, metas, importar, especialidades, unidades, config, auditoria, sistema };
  await telas[aba](alvo, ir);
}

// ---------------------------------------------------------------------------------------------
async function usuarios(el) {
  const lk = await carregarLookups(true);
  const carregar = async () => {
    const r = await get('admin/usuarios');
    render(el, html`<div class="linha entre" style="margin-bottom:12px"><p class="muted pequeno" style="margin:0">Novos usuários recebem uma senha inicial e são obrigados a trocá-la no primeiro acesso.</p>
      <button class="btn" id="novo">${icone('usuarioMais')} Novo usuário</button></div>
      <div class="cartao"><div class="tabela-wrap"><table class="tabela"><thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Unidade</th><th>Último acesso</th><th>Situação</th><th></th></tr></thead>
      <tbody>${r.itens.map((u) => html`<tr>
        <td><b>${u.nome}</b>${u.telefone ? html`<div class="pequeno muted">${u.telefone}</div>` : ''}</td><td>${u.email}</td><td>${PAPEIS[u.papel]}</td><td>${u.unidade || '—'}</td>
        <td>${u.ultimo_login ? fmt.dataHora(u.ultimo_login) : 'nunca'}</td>
        <td>${u.ativo ? html`<span class="chip ok">Ativo</span>` : html`<span class="chip erro">Inativo</span>`}${u.trocar_senha ? html` <span class="chip alerta">troca de senha</span>` : ''}</td>
        <td class="n"><button class="btn peq sec" data-editar="${u.id}">${icone('lapis')} Editar</button></td></tr>`)}</tbody></table></div></div>`);
    el.querySelector('#novo').onclick = () => formUsuario(null);
    el.querySelectorAll('[data-editar]').forEach((b) => { b.onclick = () => formUsuario(r.itens.find((u) => u.id === +b.dataset.editar)); });
  };

  const formUsuario = async (u) => {
    const novo = !u;
    u = u || { papel: 'representante', ativo: 1, unidade_id: estado.usuario.unidade_id };
    const papeis = ehAdmin() ? Object.entries(PAPEIS) : [['representante', 'Representante']];
    const v = await modal({
      titulo: novo ? 'Novo usuário' : `Editar ${u.nome}`,
      corpo: html`<form id="f-usu" autocomplete="off">
        <div class="campo"><label>Nome completo</label><input type="text" name="nome" value="${u.nome || ''}" required></div>
        <div class="grade g2">
          <div class="campo"><label>E-mail (login)</label><input type="email" name="email" value="${u.email || ''}" required></div>
          <div class="campo"><label>Telefone</label><input type="tel" name="telefone" value="${u.telefone || ''}"></div>
        </div>
        <div class="grade g2">
          <div class="campo"><label>Perfil de acesso</label><select name="papel">${opcoes(papeis.map(([id, nome]) => ({ id, nome })), u.papel)}</select></div>
          <div class="campo"><label>Unidade</label><select name="unidade_id">${opcoes(lk.unidades, u.unidade_id, { vazio: 'Nenhuma' })}</select></div>
        </div>
        <div class="campo"><label>${novo ? 'Senha inicial' : 'Nova senha (deixe em branco para manter)'}</label><input type="text" name="senha" autocomplete="new-password" placeholder="mín. 8 caracteres, letras e números"></div>
        <label class="check">${raw('<input type="checkbox" name="trocar_senha" checked>')} Exigir troca de senha no próximo acesso</label>
        ${!novo ? html`<label class="check" style="margin-top:8px">${raw(`<input type="checkbox" name="ativo" ${u.ativo ? 'checked' : ''}>`)} Usuário ativo (desmarque para bloquear o acesso)</label>` : ''}
        <p class="pequeno muted">Perfis: <b>Representante</b> usa o app de campo · <b>Gestor</b> vê painel e relatórios (limitado à unidade, se tiver) · <b>Recepção</b> registra encaminhamentos · <b>Administrador</b> acessa tudo.</p>
      </form>`,
      acoes: [
        ...(!novo && ehAdmin() && u.id !== estado.usuario.id ? [{ texto: 'Excluir dados (LGPD)', valor: 'anonimizar', classe: 'perigo' }] : []),
        { texto: 'Cancelar', valor: null, classe: 'sec' }, { texto: 'Salvar', valor: 'salvar' },
      ],
      antesDeFechar: async (val, m) => {
        if (val !== 'salvar') return true;
        const f = m.querySelector('#f-usu');
        const d = dadosForm(f);
        if (novo) d.ativo = true;
        try {
          await (novo ? post('admin/usuarios', d) : put(`admin/usuarios/${u.id}`, d));
          toast('Usuário salvo.', 'ok');
          return true;
        } catch (ex) { marcarErroCampo(f, ex.dados?.campo); erro(ex); return false; }
      },
    });
    if (v === 'anonimizar') {
      if (await confirmar(`Remover os dados pessoais de ${u.nome}? Nome, e-mail, telefone e as coordenadas de GPS detalhadas serão apagados; os totais de visitas permanecem nas estatísticas. Esta ação não pode ser desfeita.`, { perigo: true, texto: 'Excluir dados pessoais' })) {
        try { await post(`admin/usuarios/${u.id}/anonimizar`); toast('Dados pessoais removidos.', 'ok'); } catch (ex) { erro(ex); }
      }
    }
    if (v) { await carregarLookups(true); await carregar(); }
  };
  await carregar();
}

// ---------------------------------------------------------------------------------------------
async function metas(el) {
  let mes = mesISO();
  const carregar = async () => {
    const r = await get('admin/metas', { mes });
    const meses = [];
    for (let i = -2; i < 12; i++) { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - i); meses.push(mesISO(d)); }
    const cel = (it, k) => html`<td class="n"><input type="number" min="0" max="9999" data-rep="${it.representante_id}" data-k="${k}" value="${it[k] ?? ''}" style="width:86px">
      <div class="pequeno muted">real: ${it.realizado[k]}</div></td>`;
    render(el, html`<div class="cartao">
      <div class="linha quebra entre" style="margin-bottom:12px">
        <div class="linha"><label class="pequeno"><b>Mês</b></label><select id="mes" style="width:auto">${meses.map((m) => html`<option value="${m}" ${m === mes ? 'selected' : ''}>${fmt.mes(m)}</option>`)}</select></div>
        <div class="linha"><button class="btn sec peq" id="copiar">Copiar do mês anterior</button><button class="btn peq" id="salvar">${icone('check')} Salvar metas</button></div>
      </div>
      ${r.itens.length ? html`<div class="tabela-wrap"><table class="tabela"><thead><tr><th>Representante</th><th class="n">Visitas</th><th class="n">Novos médicos</th><th class="n">Novos parceiros</th><th class="n">Encaminhamentos</th></tr></thead>
      <tbody>${r.itens.map((it) => html`<tr><td><b>${it.nome}</b></td>${cel(it, 'visitas')}${cel(it, 'novos_medicos')}${cel(it, 'novos_parceiros')}${cel(it, 'encaminhamentos')}</tr>`)}</tbody></table></div>`
        : vazio('Nenhum representante ativo.', 'equipe')}
      <p class="pequeno muted">As metas aparecem para cada representante na tela inicial e no painel do gestor (% da meta de visitas).</p></div>`);
    el.querySelector('#mes').onchange = (e) => { mes = e.target.value; carregar(); };
    el.querySelector('#salvar').onclick = async () => {
      const itens = {};
      el.querySelectorAll('input[data-rep]').forEach((i) => { (itens[i.dataset.rep] ||= { representante_id: +i.dataset.rep })[i.dataset.k] = +i.value || 0; });
      try { await post('admin/metas', { mes, itens: Object.values(itens) }); toast('Metas salvas.', 'ok'); carregar(); } catch (ex) { erro(ex); }
    };
    el.querySelector('#copiar').onclick = async () => {
      const [y, m] = mes.split('-').map(Number);
      const ant = mesISO(new Date(y, m - 2, 1));
      const a = await get('admin/metas', { mes: ant });
      a.itens.forEach((it) => ['visitas', 'novos_medicos', 'novos_parceiros', 'encaminhamentos'].forEach((k) => {
        const inp = el.querySelector(`input[data-rep="${it.representante_id}"][data-k="${k}"]`);
        if (inp && it[k] !== null) inp.value = it[k];
      }));
      toast(`Valores de ${fmt.mes(ant)} copiados. Clique em Salvar.`);
    };
  };
  await carregar();
}

// ---------------------------------------------------------------------------------------------
async function importar(el) {
  const modelo = 'nome;especialidade;clinica;telefone;whatsapp;email;endereco;bairro;cidade;uf;cep;status;representante;crm;observacoes\n'
    + 'Dra. Maria Exemplo;Ginecologia;Clínica Exemplo;(31) 99999-0000;sim;;Rua Exemplo, 100;Savassi;Belo Horizonte;MG;30140-000;prospectado;representante@email.com;CRM-MG 12345;\n';
  render(el, html`<div class="grade g-auto">
    <div class="cartao"><h3 class="cartao-titulo">Importar planilha de médicos</h3>
      <p class="pequeno">Salve a planilha do Excel como <b>CSV (separado por ponto e vírgula)</b> e selecione abaixo. A primeira linha deve ter os nomes das colunas.
      Colunas aceitas: nome (obrigatória), especialidade, clinica, telefone, whatsapp (sim/não), email, endereco, bairro, cidade, uf, cep, status (prospectado, negociação, parceiro),
      representante (e-mail do responsável), crm, observacoes.</p>
      <p class="pequeno">Médicos já cadastrados com o mesmo nome na mesma cidade são ignorados.</p>
      <div class="acoes"><button class="btn sec" id="modelo">${icone('baixar')} Baixar modelo</button>
        <label class="btn">${icone('subir')} Escolher arquivo CSV<input type="file" id="arq" accept=".csv,text/csv" hidden></label></div>
      <div id="res" style="margin-top:12px"></div></div>
    <div class="cartao"><h3 class="cartao-titulo">Localizar endereços no mapa</h3>
      <p class="pequeno">Médicos importados ainda não têm posição no mapa. O sistema pode localizá-los pelo endereço (serviço gratuito OpenStreetMap, cerca de 1 por segundo).
      Médicos não localizados recebem a posição automaticamente no primeiro check-in.</p>
      <button class="btn" id="geo">${icone('pin')} Localizar endereços pendentes</button><div id="geo-res" class="pequeno" style="margin-top:10px"></div></div>
  </div>`);
  el.querySelector('#modelo').onclick = () => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + modelo], { type: 'text/csv;charset=utf-8' }));
    a.download = 'modelo-importacao-medicos.csv';
    a.click();
  };
  el.querySelector('#arq').onchange = async (e) => {
    const arq = e.target.files[0];
    if (!arq) return;
    const buf = await arq.arrayBuffer();
    let texto = new TextDecoder('utf-8').decode(buf);
    if (texto.includes('�')) texto = new TextDecoder('windows-1252').decode(buf);
    try {
      const r = await post('medicos/importar', { csv: texto });
      render(el.querySelector('#res'), html`<div class="aviso verde"><b>${r.criados}</b> médico(s) importado(s), <b>${r.duplicados}</b> já existiam.</div>
        ${r.erros.length ? html`<div class="aviso ambar">${r.erros.map((x) => html`${x}<br>`)}</div>` : ''}`);
      carregarLookups(true);
      medicosCache({ atualizar: true });
    } catch (ex) { erro(ex); }
    e.target.value = '';
  };
  el.querySelector('#geo').onclick = async (e) => {
    const b = e.target.closest('button');
    b.disabled = true;
    const res = el.querySelector('#geo-res');
    let apos = 0, total = 0;
    try {
      for (;;) {
        const r = await post('medicos/geocodificar', { apos });
        total += r.localizados;
        apos = r.ultimo_id;
        res.textContent = `${total} localizado(s)… ${r.restantes} restante(s).`;
        if (!r.processados || !r.restantes) break;
      }
      res.textContent = `Concluído: ${total} médico(s) localizado(s).`;
    } catch (ex) { erro(ex); }
    b.disabled = false;
  };
}

// ---------------------------------------------------------------------------------------------
async function especialidades(el) {
  const carregar = async () => {
    const r = await get('admin/especialidades');
    render(el, html`<div class="cartao" style="max-width:640px">
      <form class="linha" id="f-esp" style="margin-bottom:12px"><input type="text" name="nome" placeholder="Nova especialidade" class="flex1" required><button class="btn">${icone('mais')} Adicionar</button></form>
      <ul class="lista">${r.itens.map((e) => html`<li><div class="flex1"><div class="t" style="${e.ativo ? '' : 'opacity:.5'}">${e.nome}</div><div class="s">${e.medicos} médico(s)</div></div>
        <button class="btn peq sec" data-ren="${e.id}" data-nome="${e.nome}">Renomear</button>
        <button class="btn peq ${e.ativo ? 'perigo' : 'sec'}" data-tog="${e.id}" data-nome="${e.nome}" data-ativo="${e.ativo}">${e.ativo ? 'Desativar' : 'Ativar'}</button></li>`)}</ul></div>`);
    el.querySelector('#f-esp').onsubmit = async (ev) => {
      ev.preventDefault();
      try { await post('admin/especialidades', dadosForm(ev.target)); toast('Adicionada.', 'ok'); carregarLookups(true); carregar(); } catch (ex) { erro(ex); }
    };
    el.querySelectorAll('[data-ren]').forEach((b) => { b.onclick = async () => {
      const nome = prompt('Novo nome:', b.dataset.nome);
      if (!nome) return;
      try { await put(`admin/especialidades/${b.dataset.ren}`, { nome }); carregarLookups(true); carregar(); } catch (ex) { erro(ex); }
    }; });
    el.querySelectorAll('[data-tog]').forEach((b) => { b.onclick = async () => {
      try { await put(`admin/especialidades/${b.dataset.tog}`, { nome: b.dataset.nome, ativo: b.dataset.ativo !== '1' }); carregarLookups(true); carregar(); } catch (ex) { erro(ex); }
    }; });
  };
  await carregar();
}

// ---------------------------------------------------------------------------------------------
async function unidades(el) {
  const carregar = async () => {
    const r = await get('admin/unidades');
    render(el, html`<div class="linha entre" style="margin-bottom:12px"><span></span><button class="btn" id="nova">${icone('mais')} Nova unidade</button></div>
      <div class="cartao"><div class="tabela-wrap"><table class="tabela"><thead><tr><th>Unidade</th><th>Cidade</th><th>Endereço</th><th class="n">Usuários</th><th class="n">Médicos</th><th>Situação</th><th></th></tr></thead>
      <tbody>${r.itens.map((u) => html`<tr><td><b>${u.nome}</b></td><td>${u.cidade || ''}${u.uf ? ` (${u.uf})` : ''}</td><td>${u.endereco || ''}</td><td class="n">${u.usuarios}</td><td class="n">${u.medicos}</td>
        <td>${u.ativo ? html`<span class="chip ok">Ativa</span>` : html`<span class="chip erro">Inativa</span>`}</td><td class="n"><button class="btn peq sec" data-ed="${u.id}">Editar</button></td></tr>`)}</tbody></table></div></div>`);
    const form = (u) => modal({
      titulo: u ? 'Editar unidade' : 'Nova unidade',
      corpo: html`<form id="f-un"><div class="campo"><label>Nome</label><input type="text" name="nome" value="${u?.nome || ''}" placeholder="Gerar in Vitro Cidade"></div>
        <div class="grade g2"><div class="campo"><label>Cidade</label><input type="text" name="cidade" value="${u?.cidade || ''}"></div>
        <div class="campo"><label>Estado (UF)</label><select name="uf">${opcoes(UFS, u ? u.uf : 'MG', { vazio: '—' })}</select></div></div>
        <div class="campo"><label>Endereço</label><input type="text" name="endereco" value="${u?.endereco || ''}"></div>
        <label class="check">${raw(`<input type="checkbox" name="ativo" ${!u || u.ativo ? 'checked' : ''}>`)} Ativa</label></form>`,
      acoes: [{ texto: 'Cancelar', valor: null, classe: 'sec' }, { texto: 'Salvar', valor: 'ok' }],
      antesDeFechar: async (v, m) => {
        try { const d = dadosForm(m.querySelector('#f-un')); await (u ? put(`admin/unidades/${u.id}`, d) : post('admin/unidades', d)); toast('Unidade salva.', 'ok'); return true; } catch (ex) { erro(ex); return false; }
      },
    }).then((v) => { if (v) { carregarLookups(true); carregar(); } });
    el.querySelector('#nova').onclick = () => form(null);
    el.querySelectorAll('[data-ed]').forEach((b) => { b.onclick = () => form(r.itens.find((x) => x.id === +b.dataset.ed)); });
  };
  await carregar();
}

// ---------------------------------------------------------------------------------------------
async function config(el) {
  const { config: c } = await get('admin/config');
  const num = (k, rot, ajuda, unid = '') => html`<div class="campo"><label>${rot}${unid ? ` (${unid})` : ''}</label><input type="number" name="${k}" value="${c[k]}" step="any">${ajuda ? html`<div class="ajuda">${ajuda}</div>` : ''}</div>`;
  const sel = (k, rot, ops, ajuda) => html`<div class="campo"><label>${rot}</label><select name="${k}">${opcoes(ops.map(([id, nome]) => ({ id, nome })), c[k])}</select>${ajuda ? html`<div class="ajuda">${ajuda}</div>` : ''}</div>`;
  const txt = (k, rot, ajuda, tipo = 'text') => html`<div class="campo"><label>${rot}</label><input type="${tipo}" name="${k}" value="${c[k]}">${ajuda ? html`<div class="ajuda">${ajuda}</div>` : ''}</div>`;
  render(el, html`<form id="f-cfg"><div class="grade g-auto">
    <div class="cartao"><h3 class="cartao-titulo">Validação de check-in (GPS)</h3>
      ${num('raio_checkin_m', 'Distância máxima até o consultório', 'Check-ins mais longe que isso são recusados (ou sinalizados).', 'metros')}
      ${num('precisao_max_m', 'Precisão mínima do GPS', 'Leituras com erro maior que isso são recusadas.', 'metros')}
      ${sel('politica_fora_raio', 'Check-in fora do raio', [['bloquear', 'Recusar o registro'], ['sinalizar', 'Aceitar e sinalizar ao gestor']])}
      ${num('raio_endereco_m', 'Tolerância para endereço aproximado', 'Quando a posição do consultório veio só do endereço, aceita até esta distância e corrige a posição pela visita.', 'metros')}
      ${num('velocidade_max_kmh', 'Velocidade máxima plausível entre visitas', 'Acima disso, a visita é marcada como “deslocamento impossível”.', 'km/h')}
    </div>
    <div class="cartao"><h3 class="cartao-titulo">Quilometragem e mapas</h3>
      ${sel('roteamento', 'Cálculo de rotas', [['osrm', 'OSRM (gratuito, padrão)'], ['ors', 'OpenRouteService (chave gratuita)'], ['linha', 'Linha reta × fator']])}
      ${txt('osrm_url', 'Servidor OSRM', 'Padrão: https://router.project-osrm.org', 'url')}
      ${txt('ors_api_key', 'Chave OpenRouteService', 'Crie gratuitamente em openrouteservice.org (2.000 rotas/dia).')}
      ${num('fator_linha_reta', 'Fator sobre a linha reta', 'Usado quando o serviço de rotas não responde (1,3 = 30% a mais que a linha reta).')}
      ${sel('geocodificacao', 'Localizar endereços automaticamente', [['nominatim', 'Sim (OpenStreetMap)'], ['desligado', 'Não']])}
      ${txt('contato_tecnico', 'E-mail de contato técnico', 'Informado ao OpenStreetMap conforme a política de uso do serviço.', 'email')}
    </div>
    <div class="cartao"><h3 class="cartao-titulo">Pontuação do ranking</h3>
      ${num('pontos_visita', 'Pontos por visita')}${num('pontos_novo_medico', 'Pontos por novo médico cadastrado')}
      ${num('pontos_parceiro', 'Pontos por novo parceiro')}${num('pontos_encaminhamento', 'Pontos por paciente encaminhado')}
    </div>
    <div class="cartao"><h3 class="cartao-titulo">Segurança e LGPD</h3>
      ${txt('empresa_nome', 'Nome da empresa')}
      ${txt('encarregado_lgpd', 'Encarregado de dados (DPO)', 'Nome e e-mail exibidos no aviso de privacidade.')}
      ${num('retencao_gps_meses', 'Guardar coordenadas detalhadas por', 'Depois disso, as coordenadas de GPS são apagadas e ficam só os totais.', 'meses')}
      ${num('sessao_dias', 'Manter conectado por', 'Sem uso por este período, é preciso fazer login de novo.', 'dias')}
      <div class="campo"><label>Aviso de privacidade (mostrado a todos os usuários)</label><textarea name="aviso_privacidade" rows="10">${c.aviso_privacidade}</textarea></div>
    </div>
  </div><button class="btn grande">${icone('check')} Salvar configurações</button></form>`);
  el.querySelector('#f-cfg').onsubmit = async (e) => {
    e.preventDefault();
    try { await put('admin/config', dadosForm(e.target)); toast('Configurações salvas. Os celulares recebem os novos valores no próximo acesso.', 'ok', 5000); } catch (ex) { erro(ex); }
  };
}

// ---------------------------------------------------------------------------------------------
async function auditoria(el) {
  let pagina = 1;
  let acao = '';
  const carregar = async () => {
    const r = await get('admin/auditoria', { pagina, acao, limite: 100 });
    render(el, html`<div class="cartao">
      <div class="linha" style="margin-bottom:10px"><select id="acao" style="width:auto">${opcoes(r.acoes, acao, { vazio: 'Todas as ações' })}</select><span class="muted pequeno">${fmt.num(r.total)} registro(s)</span></div>
      <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Data</th><th>Usuário</th><th>Ação</th><th>Registro</th><th>Detalhes</th><th>IP</th></tr></thead>
      <tbody>${r.itens.map((a) => html`<tr><td>${fmt.dataHora(a.created_at)}</td><td>${a.usuario || '—'}</td><td>${a.acao.replace(/_/g, ' ')}</td>
        <td>${a.entidade ? `${a.entidade} #${a.entidade_id ?? ''}` : ''}</td><td class="pequeno" style="max-width:320px;word-break:break-word">${a.detalhes || ''}</td><td class="pequeno">${a.ip}</td></tr>`)}</tbody></table></div>
      <div class="paginacao"><button class="btn peq sec" id="ant" ${pagina <= 1 ? raw('disabled') : ''}>Anterior</button><span class="pequeno">Página ${pagina}</span>
        <button class="btn peq sec" id="prox" ${pagina * 100 >= r.total ? raw('disabled') : ''}>Próxima</button></div></div>`);
    el.querySelector('#acao').onchange = (e) => { acao = e.target.value; pagina = 1; carregar(); };
    el.querySelector('#ant').onclick = () => { pagina--; carregar(); };
    el.querySelector('#prox').onclick = () => { pagina++; carregar(); };
  };
  await carregar();
}

// ---------------------------------------------------------------------------------------------
async function sistema(el) {
  const s = await get('admin/sistema');
  const ok = (b) => (b ? html`<span class="chip ok">OK</span>` : html`<span class="chip erro">Não</span>`);
  render(el, html`<div class="grade g-auto">
    <div class="cartao"><h3 class="cartao-titulo">Servidor</h3><dl class="kv">
      <dt>Versão do sistema</dt><dd>${s.versao}</dd><dt>PHP</dt><dd>${s.php}</dd><dt>Banco de dados</dt><dd>${s.mysql}</dd>
      <dt>Conexão segura (HTTPS)</dt><dd>${ok(s.https)}</dd><dt>cURL (rotas e mapas)</dt><dd>${ok(s.curl)}</dd><dt>Zip (Excel)</dt><dd>${ok(s.zip)}</dd></dl></div>
    <div class="cartao"><h3 class="cartao-titulo">Dados</h3><dl class="kv">
      <dt>Usuários</dt><dd>${fmt.num(s.contagem.usuarios)}</dd><dt>Médicos ativos</dt><dd>${fmt.num(s.contagem.medicos)}</dd>
      <dt>Visitas</dt><dd>${fmt.num(s.contagem.visitas)}</dd><dt>Encaminhamentos</dt><dd>${fmt.num(s.contagem.encaminhamentos)}</dd></dl></div>
    <div class="cartao"><h3 class="cartao-titulo">Manutenção (LGPD)</h3>
      <p class="pequeno">Roda automaticamente uma vez por dia: apaga coordenadas de GPS mais antigas que o prazo de retenção, sessões expiradas e registros técnicos antigos.</p>
      <button class="btn sec" id="manut">Executar agora</button><div id="manut-res" class="pequeno" style="margin-top:8px"></div></div>
    <div class="cartao"><h3 class="cartao-titulo">Backup</h3>
      <p class="pequeno">Faça cópias do banco de dados pelo cPanel da HostGator (Backup › Baixar backup do banco MySQL) pelo menos uma vez por semana e guarde em local seguro.</p></div>
    ${s.demo || s.pode_demo ? html`<div class="cartao"><h3 class="cartao-titulo">Dados de exemplo</h3>
      ${s.demo ? html`<p class="pequeno">O sistema está com representantes, médicos e visitas <b>fictícios</b>. Ao apagar, saem também as visitas e os encaminhamentos
        lançados para os médicos fictícios. Os usuários, médicos e unidades reais são mantidos.</p>
        <button class="btn perigo" id="demo-apagar">${icone('lixo')} Apagar dados de exemplo</button>`
      : html`<p class="pequeno">Carrega representantes, médicos e visitas com <b>nomes fictícios</b>, para conhecer o painel e treinar a equipe. Só funciona enquanto não houver
        médicos cadastrados, e depois pode ser apagado aqui mesmo.</p>
        <button class="btn sec" id="demo-gerar">${icone('usuarioMais')} Carregar dados de exemplo</button>`}</div>` : ''}
  </div>`);
  const demo = async (b, acao, texto) => {
    b.disabled = true;
    b.textContent = 'Aguarde, pode levar um minuto…';
    try { toast(texto((await acao()).resultado), 'ok', 5000); await carregarLookups(true); } catch (ex) { erro(ex); }
    await sistema(el);
  };
  el.querySelector('#demo-gerar')?.addEventListener('click', (e) => demo(e.currentTarget, () => post('admin/demo'), (r) => `Exemplo carregado: ${r.medicos} médicos e ${r.visitas} visitas.`));
  el.querySelector('#demo-apagar')?.addEventListener('click', async (e) => {
    const b = e.currentTarget;
    if (!(await confirmar('Apagar todos os dados de exemplo? Esta ação não pode ser desfeita.', { perigo: true, texto: 'Apagar' }))) return;
    demo(b, () => del('admin/demo'), (r) => `Apagados ${r.medicos} médicos e ${r.visitas} visitas de exemplo.`);
  });
  el.querySelector('#manut').onclick = async () => {
    try {
      const r = await post('admin/manutencao');
      el.querySelector('#manut-res').textContent = `Visitas anonimizadas: ${r.resultado.visitas_anonimizadas} · sessões removidas: ${r.resultado.sessoes} · cache limpo: ${r.resultado.cache}`;
    } catch (ex) { erro(ex); }
  };
}
