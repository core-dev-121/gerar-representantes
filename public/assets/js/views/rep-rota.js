// Minha Rota: mapa do dia com as visitas ligadas pela rota real, quilometragem e roteiro planejado.
import { get, post, del } from '../core/api.js';
import { html, icone, render, $, fmt, hojeISO, somarDias, modal, erro, toast, chipStatus, linkMapa, chipsAlertas } from '../core/ui.js';
import { criarMapa, iconeNumero, decodificar, enquadrar } from '../core/mapa.js';
import { medicosCache, filtrarMedicos } from '../core/offline.js';

export default async function ({ el, query, ir }) {
  let data = query.data || hojeISO();
  let mapa = null;

  const carregar = async () => {
    const d = await get('rep/rota', { data });
    mapa?.remove();
    mapa = null;
    const ehHoje = data === hojeISO();
    render(el, html`
      <div class="titulo-pagina">
        <h1>${icone('rota')}Minha Rota – ${ehHoje ? 'Hoje' : fmt.diaSemana(data)}</h1>
      </div>
      <div class="linha" style="margin-bottom:12px">
        <button class="btn-icone" data-dia="-1" aria-label="Dia anterior">${icone('voltar')}</button>
        <input type="date" id="data" value="${data}" max="${somarDias(hojeISO(), 30)}" class="flex1">
        <button class="btn-icone" data-dia="1" aria-label="Próximo dia">${icone('seta')}</button>
      </div>
      <div class="cartao" style="padding:8px"><div class="mapa" id="mapa"></div></div>
      <div class="grade g2">
        <div class="indicador esq linha">${icone('carro')}<div><div class="val" style="font-size:22px">${fmt.km(d.totais.km)}</div><div class="muted pequeno">Percorridos</div></div></div>
        <div class="indicador esq linha">${icone('relogio')}<div><div class="val" style="font-size:22px">${fmt.min(d.totais.campo_min)}</div><div class="muted pequeno">Em campo</div></div></div>
      </div>
      <div class="cartao" style="margin-top:14px">
        <h3 class="cartao-titulo">Visitas realizadas <span class="muted pequeno">${d.visitas.length}</span></h3>
        ${d.visitas.length ? html`<ul class="lista">${d.visitas.map((v, i) => html`
          <li class="clicavel" data-medico="${v.medico_id}">
            <span class="num" style="${v.status === 'concluida' ? '' : 'background:var(--ambar)'}">${i + 1}</span>
            <div class="flex1"><div class="t">${v.medico}</div>
              <div class="s">${fmt.hora(v.checkin_em)} – ${v.checkout_em ? fmt.hora(v.checkout_em) : 'em andamento'}${v.duracao_min !== null ? ` (${fmt.min(v.duracao_min)})` : ''}
              ${v.trecho_km !== null ? html` · ${icone('carro', '')} ${fmt.km(v.trecho_km)}` : ''}</div>
              ${chipsAlertas(v.alertas)}</div>
            ${v.status === 'concluida' ? html`<span style="color:var(--verde)">${icone('checkCirculo')}</span>` : html`<span class="chip alerta">Aberta</span>`}
          </li>`)}</ul>` : html`<p class="muted pequeno" style="margin:0">Nenhuma visita registrada neste dia.</p>`}
      </div>
      <div class="cartao">
        <h3 class="cartao-titulo">Roteiro planejado <button class="btn peq sec" id="add-roteiro">${icone('mais')} Adicionar</button></h3>
        ${d.roteiro.length ? html`<ul class="lista">${d.roteiro.map((r, i) => html`
          <li>
            <span class="num" style="background:${r.visitado ? 'var(--verde)' : 'var(--roxo-2)'}">${r.visitado ? '✓' : i + 1}</span>
            <div class="flex1"><div class="t">${r.medico}</div>
              <div class="s">${[r.especialidade, r.bairro, r.cidade].filter(Boolean).join(' · ')}</div></div>
            <a class="btn-icone" href="${linkMapa(r)}" target="_blank" rel="noopener" title="Como chegar">${icone('navegar')}</a>
            ${!r.visitado && ehHoje ? html`<button class="btn peq" data-visitar="${r.medico_id}">Visitar</button>` : ''}
            <button class="btn-icone" data-remover="${r.id}" title="Remover">${icone('lixo')}</button>
          </li>`)}</ul>` : html`<p class="muted pequeno" style="margin:0">Planeje os médicos que pretende visitar neste dia. Eles aparecem em “Próximas visitas” na tela inicial.</p>`}
      </div>`);

    mapa = criarMapa($('#mapa', el));
    if (mapa) {
      const pts = [];
      d.visitas.forEach((v, i) => {
        if (v.trecho_geometria) {
          const linha = decodificar(v.trecho_geometria);
          L.polyline(linha, { color: '#6a3d9a', weight: 5, opacity: 0.8, dashArray: v.trecho_fonte === 'linha' ? '6 8' : null }).addTo(mapa);
          pts.push(...linha);
        }
        const p = [v.checkin_lat, v.checkin_lng];
        pts.push(p);
        L.marker(p, { icon: iconeNumero(i + 1, { ok: v.status === 'concluida' }) }).addTo(mapa)
          .bindPopup(`<b>${i + 1}. ${v.medico.replace(/</g, '&lt;')}</b><br>${fmt.hora(v.checkin_em)} – ${v.checkout_em ? fmt.hora(v.checkout_em) : '…'}`);
      });
      d.roteiro.filter((r) => !r.visitado && r.lat).forEach((r) => {
        const p = [r.lat, r.lng];
        pts.push(p);
        L.circleMarker(p, { radius: 8, color: '#9b6fd0', fillColor: '#fff', fillOpacity: 1, weight: 3 }).addTo(mapa)
          .bindPopup(`<b>Planejado:</b> ${r.medico.replace(/</g, '&lt;')}`);
      });
      enquadrar(mapa, pts, 15);
    }
  };

  el.addEventListener('click', async (e) => {
    const dia = e.target.closest('[data-dia]');
    if (dia) { data = somarDias(data, +dia.dataset.dia); await carregar(); return; }
    const vis = e.target.closest('[data-visitar]');
    if (vis) { ir(`visita/nova?medico=${vis.dataset.visitar}`); return; }
    const rem = e.target.closest('[data-remover]');
    if (rem) { try { await del(`roteiro/${rem.dataset.remover}`); await carregar(); } catch (ex) { erro(ex); } return; }
    if (e.target.closest('#add-roteiro')) { await adicionar(); return; }
    const med = e.target.closest('[data-medico]');
    if (med) ir(`medicos/${med.dataset.medico}`);
  });
  el.addEventListener('change', async (e) => {
    if (e.target.id === 'data' && e.target.value) { data = e.target.value; await carregar(); }
  });

  async function adicionar() {
    const lista = await medicosCache();
    await modal({
      titulo: 'Adicionar ao roteiro',
      corpo: html`<div class="busca">${icone('busca')}<input type="search" id="b-rot" placeholder="Buscar médico, bairro ou cidade"></div><ul class="lista" id="res-rot"></ul>`,
      aoAbrir: (m, fechar) => {
        const inp = m.querySelector('#b-rot');
        const res = m.querySelector('#res-rot');
        const desenhar = () => render(res, html`${filtrarMedicos(lista, inp.value).slice(0, 30).map((x) => html`
          <li class="clicavel" data-add="${x.id}"><div class="flex1"><div class="t">${x.nome}</div><div class="s">${[x.especialidade, x.bairro, x.cidade].filter(Boolean).join(' · ')}</div></div>${chipStatus(x.status)}</li>`)}`);
        inp.addEventListener('input', desenhar);
        desenhar();
        res.addEventListener('click', async (ev) => {
          const li = ev.target.closest('[data-add]');
          if (!li) return;
          try { await post('roteiro', { medico_id: +li.dataset.add, data }); toast('Adicionado ao roteiro.', 'ok'); fechar(null); await carregar(); } catch (ex) { erro(ex); }
        });
      },
    });
  }

  await carregar();
  return () => mapa?.remove();
}
