// Início do representante: Nova Visita, indicadores do mês, jornada, metas e próximas visitas.
import { estado, get } from '../core/api.js';
import { html, icone, render, fmt, chipStatus, chipRetorno } from '../core/ui.js';
import { kvGet, kvSet, kvDel } from '../core/offline.js';

export function blocoMetas(metas) {
  if (!metas?.meta) return '';
  const itens = [
    ['Visitas', 'visitas'], ['Novos médicos', 'novos_medicos'], ['Novos parceiros', 'novos_parceiros'], ['Encaminhamentos', 'encaminhamentos'],
  ].filter(([, k]) => metas.meta[k] > 0);
  if (!itens.length) return '';
  return html`<div class="cartao"><h3 class="cartao-titulo">Metas do mês ${icone('alvo')}</h3>
    ${itens.map(([rot, k]) => {
      const real = metas.realizado[k] || 0;
      const meta = metas.meta[k];
      const pct = Math.min(100, Math.round((real / meta) * 100));
      return html`<div class="meta"><div class="linha entre"><span>${rot}</span><span class="muted">${real} de ${meta}</span></div>
        <div class="barra ${pct >= 100 ? 'verde' : ''}"><i style="width:${pct}%"></i></div></div>`;
    })}</div>`;
}

export default async function ({ el, ir }) {
  const u = estado.usuario;
  let d;
  try {
    d = await get('rep/inicio');
    await kvSet('inicio', d);
  } catch (e) {
    d = await kvGet('inicio');
    if (!d) throw e;
  }
  // Visita em andamento: a versão local (pode estar aguardando envio) tem prioridade.
  let ativa = await kvGet('visita_ativa');
  if (d.ativa && (!ativa || ativa.uuid !== d.ativa.uuid)) {
    ativa = { ...d.ativa, distancia: d.ativa.checkin_distancia };
    await kvSet('visita_ativa', ativa);
  } else if (!d.ativa && ativa && !ativa.pendente && estado.online) {
    await kvDel('visita_ativa');
    ativa = null;
  }
  const i = d.indicadores;
  const hora = new Date().getHours();
  const saud = hora < 12 ? 'Bom dia' : hora < 18 ? 'Boa tarde' : 'Boa noite';

  render(el, html`
    <div class="saudacao">
      <div class="avatar">${fmt.iniciais(u.nome)}</div>
      <div><div>${saud}, <b>${fmt.primeiroNome(u.nome)}</b></div><div class="muted">Representante Comercial</div></div>
    </div>

    ${ativa ? html`
      <button class="nova-visita ativa" data-ir="visita/atual">${icone('pinCheck')}
        <div><b>Visita em andamento</b><span>${ativa.medico} · desde ${fmt.hora(ativa.checkin_em)} — toque para encerrar</span></div>
      </button>` : html`
      <button class="nova-visita" data-ir="visita/nova">${icone('pinMais')}
        <div><b>Nova Visita</b><span>Registrar atendimento</span></div>
      </button>`}

    <div class="grade g2">
      <div class="indicador clicavel" data-ir="resultados">${icone('calendario')}<div class="rot">Visitas</div><div class="val">${fmt.num(i.visitas)}</div></div>
      <div class="indicador clicavel" data-ir="medicos?meus=1">${icone('usuarioMais')}<div class="rot">Novos Médicos</div><div class="val">${fmt.num(i.novos_medicos)}</div></div>
      <div class="indicador clicavel" data-ir="medicos?status=parceiro&meus=1">${icone('aperto')}<div class="rot">Parceiros</div><div class="val">${fmt.num(i.parceiros)}</div></div>
      <div class="indicador">${icone('sinal')}<div class="rot">Conversão</div><div class="val">${fmt.pct(i.conversao)}</div></div>
    </div>

    <div class="cartao jornada" style="margin-top:14px">
      <h3 class="cartao-titulo">Minha Jornada <span class="muted pequeno">(${fmt.mes(d.mes)})</span></h3>
      <div class="grade g2">
        <div class="linha">${icone('rota')}<div><b style="font-size:20px">${fmt.km(i.km)}</b><div class="muted pequeno">Percorridos entre visitas</div></div></div>
        <div class="linha">${icone('relogio')}<div><b style="font-size:20px">${fmt.min(i.tempo_medio)}</b><div class="muted pequeno">Tempo médio de visita</div></div></div>
      </div>
    </div>

    ${blocoMetas(d.metas)}

    ${d.retornos?.total ? html`<div class="cartao">
      <h3 class="cartao-titulo">Precisam de Nova Visita <a class="pequeno" href="#/medicos?retorno=1&meus=1">Ver todos (${fmt.num(d.retornos.total)})</a></h3>
      <ul class="lista">${d.retornos.itens.map((m) => html`
        <li class="clicavel" data-ir="medicos/${m.id}">
          <div class="ic">${icone('calendario')}</div>
          <div class="flex1"><div class="t">${m.nome}</div><div class="s">${[m.especialidade, m.cidade].filter(Boolean).join(' – ')}</div>
            ${m.retorno_motivo ? html`<div class="s">${m.retorno_motivo}</div>` : ''}${chipRetorno(m.retorno_em)}</div>
          ${icone('seta', 'seta')}
        </li>`)}</ul></div>` : ''}

    <div class="cartao">
      <h3 class="cartao-titulo">Próximas Visitas da Rota <a class="pequeno" href="#/rota">Planejar</a></h3>
      ${d.proximas.length ? html`<ul class="lista">${d.proximas.map((p) => html`
        <li class="clicavel" data-ir="visita/nova?medico=${p.medico_id}">
          <div class="ic">${icone('pin')}</div>
          <div class="flex1"><div class="t">${p.medico}</div><div class="s">${p.especialidade || ''}${p.cidade ? ` – ${p.cidade}` : ''}</div></div>
          ${chipStatus(p.status)}${icone('seta', 'seta')}
        </li>`)}</ul>` : html`<p class="muted pequeno" style="margin:0">Nenhuma visita planejada para hoje. Monte seu roteiro na aba <a href="#/rota">Rota</a>.</p>`}
    </div>
  `);
  el.addEventListener('click', (e) => {
    const alvo = e.target.closest('[data-ir]');
    if (alvo) ir(alvo.dataset.ir);
  });
}
