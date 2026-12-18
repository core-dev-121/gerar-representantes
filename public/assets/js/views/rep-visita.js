// Nova Visita (check-in) e Visita em andamento (check-out), com validação de localização por GPS.
import { estado, carregarLookups, ApiErro } from '../core/api.js';
import {
  html, raw, icone, render, $, fmt, toast, erro, confirmar, opcoes, uuid, chipStatus, STATUS, agoraLocal,
  UFS, cidadesSugeridas, ligarCidade, hojeISO, somarDias,
} from '../core/ui.js';
import { acompanharPosicao, distancia, textoErroGps } from '../core/geo.js';
import { enviarOuEnfileirar, medicosCache, filtrarMedicos, kvGet, kvSet, kvDel } from '../core/offline.js';

export default async function (ctx) {
  if (ctx.rota === 'visita/atual') return visitaAtual(ctx);
  const ativa = await kvGet('visita_ativa');
  if (ativa) {
    toast('Você tem uma visita em andamento. Encerre-a antes de iniciar outra.');
    ctx.ir('visita/atual');
    return null;
  }
  return novaVisita(ctx);
}

/** Caixa de status da localização. */
function caixaLocal(tipo, titulo, texto, ic) {
  const icones = { ok: 'pinCheck', info: 'pin', aviso: 'alerta', erro: 'alerta', busca: 'sync' };
  return html`<div class="local ${tipo === 'busca' ? 'info' : tipo}">${icone(ic || icones[tipo], tipo === 'busca' ? 'girando' : '')}
    <div><b>${titulo}</b><small>${texto}</small></div></div>`;
}

// ---------------------------------------------------------------------------------------------
async function novaVisita({ el, query, ir }) {
  const lk = await carregarLookups();
  const cfg = estado.config;
  const unidadeRep = lk.unidades.find((u) => u.id === estado.usuario.unidade_id);
  const limite = cfg.precisao_max_m || 100;
  const raio = cfg.raio_checkin_m || 150;
  let medicos = await medicosCache();
  let medico = query.medico ? medicos.find((m) => m.id === +query.medico) || null : null;
  let pos = null;
  let erroGps = null;
  let enviando = false;

  render(el, html`
    <div class="titulo-pagina"><button class="btn-icone" data-voltar>${icone('voltar')}</button><h1>${icone('pinMais')}Nova Visita</h1></div>
    <form id="f-visita" class="cartao" autocomplete="off" novalidate>
      <div class="campo busca sem-icone" style="margin-bottom:12px">
        <label for="nome">Nome do Médico <span class="obr">*</span></label>
        <input type="text" id="nome" name="nome" placeholder="Digite para buscar ou cadastrar" autocomplete="off">
        <div class="sugestoes oculto" id="sugestoes"></div>
      </div>
      <div id="medico-sel"></div>
      <div id="campos-novo">
        <div class="campo"><label>Especialidade <span class="obr">*</span></label>
          <select name="especialidade_id">${opcoes(lk.especialidades, '', { vazio: 'Selecione' })}</select></div>
        <div class="campo"><label>Consultório / Clínica</label><input type="text" name="clinica"></div>
        <div class="campo"><label>Telefone</label>
          <div class="linha"><input type="tel" name="telefone" inputmode="tel" placeholder="(31) 99999-9999" class="flex1">
          <label class="check">${raw('<input type="checkbox" name="whatsapp" checked>')}WhatsApp</label></div></div>
        <div class="campo"><label>Endereço</label><input type="text" name="endereco" placeholder="Rua e número"></div>
        <div class="grade g2">
          <div class="campo"><label>Cidade <span class="obr">*</span></label><input type="text" name="cidade" list="lista-cidades"></div>
          <div class="campo"><label>Estado (UF)</label><select name="uf">${opcoes(UFS, unidadeRep?.uf || 'MG')}</select></div>
        </div>
        <div class="campo"><label>Bairro</label><input type="text" name="bairro"></div>
        <div class="campo"><label>Unidade</label><select name="unidade_id">${opcoes(lk.unidades, unidadeRep?.id, { vazio: 'Selecione' })}</select></div>
        <datalist id="lista-cidades">${cidadesSugeridas(lk).map((c) => html`<option value="${c}">`)}</datalist>
      </div>
      <div class="campo"><label>Observações da Visita</label><textarea name="observacoes" placeholder="Ex.: Apresentados os serviços da clínica. Demonstrou interesse em parceria."></textarea></div>
      <div id="local"></div>
      <button class="btn bloco grande" id="btn-registrar" type="submit">${icone('check')} Registrar Visita</button>
      <p class="pequeno muted" style="text-align:center;margin:10px 0 0">A localização é usada só agora, para confirmar que você está no consultório.</p>
    </form>`);

  const f = $('#f-visita', el);
  ligarCidade(f, lk.unidades);
  const inpNome = $('#nome', el);
  const sug = $('#sugestoes', el);

  const desenharMedico = () => {
    $('#campos-novo', el).classList.toggle('oculto', !!medico);
    render($('#medico-sel', el), medico ? html`
      <div class="aviso linha" style="align-items:flex-start">
        <div class="flex1"><b>${medico.nome}</b> ${chipStatus(medico.status)}<br>
          <span class="pequeno">${[medico.especialidade, medico.clinica].filter(Boolean).join(' · ')}<br>
          ${[medico.endereco, medico.bairro, medico.cidade].filter(Boolean).join(', ')}</span></div>
        <button type="button" class="btn-link" id="trocar">Trocar</button>
      </div>` : '');
    if (medico) inpNome.value = medico.nome;
    $('#trocar', el)?.addEventListener('click', () => { medico = null; inpNome.value = ''; desenharMedico(); avaliar(); inpNome.focus(); });
    avaliar();
  };

  // Busca de médicos (funciona offline, pela lista salva no celular)
  const sugerir = () => {
    const t = inpNome.value.trim();
    if (medico && t !== medico.nome) { medico = null; desenharMedico(); }
    if (t.length < 2) { sug.classList.add('oculto'); return; }
    const achados = filtrarMedicos(medicos, t).slice(0, 8);
    render(sug, html`${achados.map((m) => html`<button type="button" data-id="${m.id}"><b>${m.nome}</b> ${chipStatus(m.status)}<br>
        <span class="pequeno muted">${[m.especialidade, m.clinica, m.bairro, m.cidade].filter(Boolean).join(' · ')}</span></button>`)}
      <button type="button" data-novo="1">${icone('mais')} <b>Cadastrar novo médico:</b> “${t}”</button>`);
    sug.classList.remove('oculto');
  };
  inpNome.addEventListener('input', sugerir);
  inpNome.addEventListener('focus', sugerir);
  sug.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.id) medico = medicos.find((m) => m.id === +b.dataset.id);
    else medico = null;
    sug.classList.add('oculto');
    desenharMedico();
    if (!medico) f.especialidade_id.focus();
  });
  document.addEventListener('click', fecharSug);
  function fecharSug(e) { if (!e.target.closest('.busca')) sug.classList.add('oculto'); }

  // GPS
  const avaliar = () => {
    const box = $('#local', el);
    const btn = $('#btn-registrar', el);
    if (!box) return;
    if (erroGps && !pos) {
      render(box, caixaLocal('erro', 'Localização indisponível', textoErroGps(erroGps)));
      btn.disabled = true;
      return;
    }
    if (!pos) {
      render(box, caixaLocal('busca', 'Obtendo sua localização…', 'Aguarde alguns segundos. Se demorar, vá para perto de uma janela.'));
      btn.disabled = true;
      return;
    }
    if (pos.precisao > limite) {
      render(box, caixaLocal('aviso', `Sinal de GPS fraco (±${pos.precisao} m)`, `Aguardando precisão melhor que ${limite} m… Ative a "Localização precisa" do celular.`));
      btn.disabled = true;
      return;
    }
    btn.disabled = enviando;
    if (medico && medico.lat && medico.lng) {
      const d = distancia(pos.lat, pos.lng, medico.lat, medico.lng);
      const aproximado = medico.geo_fonte === 'endereco';
      if (d <= raio) {
        render(box, caixaLocal('ok', 'Localização validada', `Você está a ${fmt.dist(d)} do endereço.`));
      } else if (aproximado && d <= (cfg.raio_endereco_m || 1000)) {
        render(box, caixaLocal('info', 'Localização obtida', `Você está a ${fmt.dist(d)} do endereço aproximado. A posição do consultório será confirmada por esta visita.`));
      } else {
        render(box, caixaLocal(cfg.politica_fora_raio === 'bloquear' ? 'erro' : 'aviso', 'Longe do consultório',
          `Você está a ${fmt.dist(d)} do endereço cadastrado (máximo ${raio} m).${cfg.politica_fora_raio === 'bloquear' ? ' Faça o check-in no local da visita.' : ' A visita será sinalizada ao gestor.'}`));
        if (cfg.politica_fora_raio === 'bloquear') btn.disabled = true;
      }
    } else {
      render(box, caixaLocal('ok', `Localização obtida (±${pos.precisao} m)`,
        medico ? 'Este médico ainda não tem localização: ela será definida por esta visita.' : 'A localização do consultório será registrada por esta visita.'));
    }
  };
  const pararGps = acompanharPosicao({
    aoAtualizar: (p) => { pos = p; erroGps = null; avaliar(); },
    aoErro: (e) => { erroGps = e; avaliar(); },
  });

  desenharMedico();
  // Atualiza a lista de médicos em segundo plano
  medicosCache({ atualizar: true }).then((l) => { if (l.length) medicos = l; });

  f.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (enviando || !pos) return;
    const dados = Object.fromEntries(new FormData(f));
    const corpo = {
      uuid: uuid(), lat: pos.lat, lng: pos.lng, precisao: pos.precisao, em: new Date().toISOString(),
      observacoes: dados.observacoes || null,
    };
    if (medico) {
      corpo.medico_id = medico.id;
      corpo.medico_nome = medico.nome;
    } else {
      const nome = inpNome.value.trim();
      if (nome.length < 3) { toast('Informe o nome do médico.', 'erro'); inpNome.focus(); return; }
      if (!dados.especialidade_id) { toast('Selecione a especialidade.', 'erro'); f.especialidade_id.focus(); return; }
      if (!dados.cidade?.trim()) { toast('Informe a cidade.', 'erro'); f.cidade.focus(); return; }
      corpo.novo_medico = {
        nome, especialidade_id: +dados.especialidade_id, clinica: dados.clinica, telefone: dados.telefone,
        whatsapp: f.whatsapp.checked, endereco: dados.endereco, cidade: dados.cidade, bairro: dados.bairro, uf: dados.uf, unidade_id: dados.unidade_id || null,
      };
    }
    enviando = true;
    const btn = $('#btn-registrar', el);
    btn.disabled = true;
    btn.textContent = 'Registrando…';
    try {
      const r = await enviarOuEnfileirar('checkin', corpo.uuid, corpo);
      const v = r.visita;
      await kvSet('visita_ativa', {
        uuid: corpo.uuid,
        medico_id: v?.medico_id || medico?.id || null,
        medico: v?.medico || medico?.nome || corpo.novo_medico.nome,
        clinica: v?.clinica || medico?.clinica || corpo.novo_medico?.clinica || '',
        medico_status: v?.medico_status || medico?.status || 'prospectado',
        medico_lat: v?.medico_lat ?? medico?.lat ?? pos.lat,
        medico_lng: v?.medico_lng ?? medico?.lng ?? pos.lng,
        checkin_em: v?.checkin_em || agoraLocal(),
        checkin_local: new Date().toISOString(),
        distancia: v?.checkin_distancia ?? null,
        observacoes: corpo.observacoes || '',
        retorno_em: medico?.retorno_em || null,
        retorno_motivo: medico?.retorno_motivo || null,
        pendente: !!r.offline,
      });
      toast(r.offline ? 'Sem internet: visita salva no celular e será enviada depois.' : (r.mensagem || 'Check-in registrado.'), r.offline ? '' : 'ok', 5000);
      if (r.visita) medicosCache({ atualizar: true });
      ir('visita/atual');
    } catch (ex) {
      enviando = false;
      btn.disabled = false;
      btn.innerHTML = String(html`${icone('check')} Registrar Visita`);
      if (ex instanceof ApiErro && ex.dados?.codigo === 'visita_ativa') {
        if (await confirmar(ex.message + ' Abrir a visita em andamento?', { texto: 'Abrir' })) ir('visita/atual');
        return;
      }
      if (ex instanceof ApiErro && ex.dados?.codigo) {
        render($('#local', el), caixaLocal('erro', 'Check-in não registrado', ex.message));
      }
      erro(ex);
    }
  });

  el.addEventListener('click', (e) => { if (e.target.closest('[data-voltar]')) history.back(); });
  return () => { pararGps(); document.removeEventListener('click', fecharSug); };
}

// ---------------------------------------------------------------------------------------------
async function visitaAtual({ el, ir }) {
  const v = await kvGet('visita_ativa');
  if (!v) { ir('inicio'); return null; }
  const cfg = estado.config;
  const limite = cfg.precisao_max_m || 100;
  const raio = cfg.raio_checkin_m || 150;
  let pos = null;
  let erroGps = null;
  let status = v.medico_status || 'prospectado';
  let enviando = false;
  // Uma próxima visita marcada para depois de hoje continua valendo; as vencidas recebem baixa com esta visita.
  const manter = v.retorno_em > hojeISO();
  const inicio = new Date(v.checkin_local || v.checkin_em.replace(' ', 'T')).getTime();

  render(el, html`
    <div class="titulo-pagina"><h1>${icone('pinCheck')}Visita em andamento</h1></div>
    <div class="cartao">
      <div class="linha"><div class="ic avatar peq">${fmt.iniciais(v.medico)}</div>
        <div class="flex1"><b style="font-size:17px">${v.medico}</b><div class="muted pequeno">${v.clinica || ''}</div></div></div>
      <div class="cronometro" id="cron">00:00</div>
      <p class="muted pequeno" style="text-align:center;margin:0">Check-in às ${fmt.hora(v.checkin_em)}${v.distancia !== null && v.distancia !== undefined ? ` · a ${fmt.dist(v.distancia)} do consultório` : ''}
        ${v.pendente ? html`<span id="pend"><br><span class="chip alerta">Aguardando internet para enviar</span></span>` : ''}</p>
    </div>
    <form id="f-checkout" class="cartao" novalidate>
      <div class="campo"><label>Observações da visita</label><textarea name="observacoes" placeholder="O que foi conversado, próximos passos…">${v.observacoes || ''}</textarea></div>
      <div class="campo"><label>Classificação do médico</label>
        <div class="segmentado" id="seg">${Object.entries(STATUS).map(([k, t]) => html`<button type="button" data-v="${k}" class="${k === status ? 'ativo' : ''}">${t}</button>`)}</div></div>
      <div class="campo"><label class="check">${raw(`<input type="checkbox" name="tem_retorno" ${manter ? 'checked' : ''}>`)} Precisa receber nova visita</label>
        <div class="${manter ? '' : 'oculto'}" id="campos-retorno" style="margin-top:10px">
          <div style="margin-bottom:12px"><label>Quando</label><input type="date" name="retorno_em" min="${somarDias(hojeISO(), 1)}" value="${manter ? v.retorno_em : somarDias(hojeISO(), 7)}"></div>
          <div><label>Motivo (opcional)</label><input type="text" name="retorno_motivo" maxlength="160" placeholder="Ex.: levar material" value="${manter ? v.retorno_motivo || '' : ''}"></div>
        </div></div>
      <div id="local"></div>
      <button class="btn verde bloco grande" id="btn-checkout" type="submit">${icone('checkCirculo')} Encerrar visita (check-out)</button>
      <button class="btn-link" type="button" id="btn-cancelar" style="width:100%;margin-top:8px">Cancelar esta visita</button>
    </form>`);

  const cron = $('#cron', el);
  const tick = () => {
    const s = Math.max(0, Math.floor((Date.now() - inicio) / 1000));
    const h = Math.floor(s / 3600);
    cron.textContent = `${h ? `${h}:` : ''}${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
  };
  tick();
  const timer = setInterval(tick, 1000);

  $('#seg', el).addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    status = b.dataset.v;
    $('#seg', el).querySelectorAll('button').forEach((x) => x.classList.toggle('ativo', x === b));
  });

  $('#f-checkout', el).tem_retorno.addEventListener('change', (e) => $('#campos-retorno', el).classList.toggle('oculto', !e.target.checked));

  const avaliar = () => {
    const box = $('#local', el);
    const btn = $('#btn-checkout', el);
    if (erroGps && !pos) { render(box, caixaLocal('erro', 'Localização indisponível', textoErroGps(erroGps))); btn.disabled = true; return; }
    if (!pos) { render(box, caixaLocal('busca', 'Obtendo sua localização…', 'Necessária para o check-out.')); btn.disabled = true; return; }
    btn.disabled = enviando;
    if (pos.precisao > limite) { render(box, caixaLocal('aviso', `Sinal de GPS fraco (±${pos.precisao} m)`, 'Aguardando melhorar…')); return; }
    const d = distancia(pos.lat, pos.lng, v.medico_lat, v.medico_lng);
    render(box, d <= raio
      ? caixaLocal('ok', 'Você está no consultório', `A ${fmt.dist(d)} do endereço.`)
      : caixaLocal('aviso', 'Longe do consultório', `Você está a ${fmt.dist(d)}. O ideal é fazer o check-out ainda no local.`));
  };
  const pararGps = acompanharPosicao({
    aoAtualizar: (p) => { pos = p; erroGps = null; avaliar(); },
    aoErro: (e) => { erroGps = e; avaliar(); },
  });
  avaliar();

  const concluir = async (forcar = false) => {
    const f = $('#f-checkout', el);
    const corpo = {
      lat: pos.lat, lng: pos.lng, precisao: pos.precisao, em: new Date().toISOString(),
      observacoes: f.observacoes.value || null, status_medico: status, medico_nome: v.medico,
      retorno: f.tem_retorno.checked ? { retorno_em: f.retorno_em.value, retorno_motivo: f.retorno_motivo.value } : null,
    };
    if (forcar) corpo.forcar = true;
    const r = await enviarOuEnfileirar('checkout', v.uuid, corpo);
    await kvDel('visita_ativa');
    if (!r.offline) medicosCache({ atualizar: true });
    const min = Math.round((Date.now() - inicio) / 60000);
    toast(r.offline ? `Visita encerrada (${min} min). Será enviada quando houver internet.` : (r.mensagem || 'Visita encerrada.'), 'ok', 5000);
    ir('inicio');
  };

  $('#f-checkout', el).addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!pos || enviando) return;
    if (e.target.tem_retorno.checked && !e.target.retorno_em.value) { toast('Informe quando será a nova visita.', 'erro'); e.target.retorno_em.focus(); return; }
    enviando = true;
    const btn = $('#btn-checkout', el);
    btn.disabled = true;
    try {
      await concluir();
    } catch (ex) {
      if (ex instanceof ApiErro && ex.dados?.pode_forcar) {
        const ok = await confirmar(`${ex.message}\n\nEncerrar mesmo assim? O gestor verá um alerta nesta visita.`, { texto: 'Encerrar assim mesmo' });
        if (ok) { try { await concluir(true); return; } catch (ex2) { erro(ex2); } }
      } else if (ex instanceof ApiErro && ex.status === 404) {
        await kvDel('visita_ativa');
        toast('Esta visita não existe mais no servidor (pode ter sido encerrada pelo gestor).', 'erro', 6000);
        ir('inicio');
        return;
      } else erro(ex);
      enviando = false;
      btn.disabled = false;
    }
  });

  $('#btn-cancelar', el).addEventListener('click', async () => {
    if (!(await confirmar('Cancelar esta visita? Use só se o check-in foi feito por engano.', { perigo: true, texto: 'Cancelar visita' }))) return;
    try {
      await enviarOuEnfileirar('cancelar', v.uuid, { motivo: 'Cancelada pelo representante', em: new Date().toISOString(), medico_nome: v.medico });
      await kvDel('visita_ativa');
      toast('Visita cancelada.');
      ir('inicio');
    } catch (ex) { erro(ex); }
  });

  // Quando a fila enviar o check-in, tira o aviso de "aguardando internet".
  const aoMudarFila = async (e) => {
    if (!v.pendente || e.detail.some((i) => i.uuid === v.uuid && i.tipo === 'checkin')) return;
    v.pendente = false;
    const atual = await kvGet('visita_ativa');
    if (atual?.uuid === v.uuid) await kvSet('visita_ativa', { ...atual, pendente: false });
    $('#pend', el)?.remove();
  };
  window.addEventListener('fila', aoMudarFila);

  return () => { clearInterval(timer); pararGps(); window.removeEventListener('fila', aoMudarFila); };
}
