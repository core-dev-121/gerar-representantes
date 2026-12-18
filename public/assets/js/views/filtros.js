// Barra de filtros do gestor (período, representante, cidade, unidade), compartilhada entre as telas.
import { estado, carregarLookups } from '../core/api.js';
import { html, render, opcoes, hojeISO, somarDias } from '../core/ui.js';

const CHAVE = 'gv_filtro';

function periodo(p) {
  const hoje = hojeISO();
  const d = new Date();
  const inicioMes = hojeISO(new Date(d.getFullYear(), d.getMonth(), 1));
  switch (p) {
    case 'hoje': return [hoje, hoje];
    case 'semana': { const dow = (d.getDay() + 6) % 7; return [somarDias(hoje, -dow), hoje]; }
    case 'mes': return [inicioMes, hoje];
    case 'mes_passado': {
      const i = new Date(d.getFullYear(), d.getMonth() - 1, 1);
      const f = new Date(d.getFullYear(), d.getMonth(), 0);
      return [hojeISO(i), hojeISO(f)];
    }
    case '30': return [somarDias(hoje, -29), hoje];
    case '90': return [somarDias(hoje, -89), hoje];
    case 'ano': return [`${d.getFullYear()}-01-01`, hoje];
    default: return null;
  }
}

export function filtroAtual(query = {}) {
  let f = { p: 'mes', de: '', ate: '', rep: '', cidade: '', unidade: '' };
  try { f = { ...f, ...JSON.parse(sessionStorage.getItem(CHAVE) || '{}') }; } catch { /* ignora */ }
  for (const k of ['de', 'ate', 'rep', 'cidade', 'unidade']) if (query[k] !== undefined) f[k] = query[k];
  if (query.de || query.ate) f.p = 'personalizado';
  if (f.p !== 'personalizado') { const r = periodo(f.p); if (r) [f.de, f.ate] = r; }
  return f;
}

export function paramsFiltro(f) {
  return { de: f.de, ate: f.ate, rep: f.rep, cidade: f.cidade, unidade: f.unidade };
}

/** Desenha a barra no elemento e chama aoMudar(filtro) a cada alteração. */
export async function barraFiltros(el, f, aoMudar, { rep = true, cidade = true } = {}) {
  const lk = await carregarLookups();
  const unidadeFixa = estado.usuario.papel === 'gestor' && estado.usuario.unidade_id;
  render(el, html`<div class="filtros">
    <div class="campo"><label>Período</label><select data-k="p">${opcoes([
      { id: 'hoje', nome: 'Hoje' }, { id: 'semana', nome: 'Esta semana' }, { id: 'mes', nome: 'Este mês' }, { id: 'mes_passado', nome: 'Mês passado' },
      { id: '30', nome: 'Últimos 30 dias' }, { id: '90', nome: 'Últimos 90 dias' }, { id: 'ano', nome: 'Este ano' }, { id: 'personalizado', nome: 'Personalizado' },
    ], f.p)}</select></div>
    <div class="campo datas"><label>De / até</label><div class="linha"><input type="date" data-k="de" value="${f.de}"><input type="date" data-k="ate" value="${f.ate}"></div></div>
    ${rep ? html`<div class="campo"><label>Representante</label><select data-k="rep">${opcoes(lk.representantes || [], f.rep, { vazio: 'Todos' })}</select></div>` : ''}
    ${cidade ? html`<div class="campo"><label>Cidade</label><select data-k="cidade">${opcoes(lk.cidades, f.cidade, { vazio: 'Todas' })}</select></div>` : ''}
    ${!unidadeFixa && lk.unidades.length > 1 ? html`<div class="campo"><label>Unidade</label><select data-k="unidade">${opcoes(lk.unidades, f.unidade, { vazio: 'Todas' })}</select></div>` : ''}
  </div>`);
  el.addEventListener('change', (e) => {
    const k = e.target.dataset.k;
    if (!k) return;
    f[k] = e.target.value;
    if (k === 'p' && f.p !== 'personalizado') {
      [f.de, f.ate] = periodo(f.p);
      el.querySelector('[data-k=de]').value = f.de;
      el.querySelector('[data-k=ate]').value = f.ate;
    }
    if (k === 'de' || k === 'ate') { f.p = 'personalizado'; el.querySelector('[data-k=p]').value = 'personalizado'; }
    sessionStorage.setItem(CHAVE, JSON.stringify(f));
    aoMudar(f);
  });
}

export const textoPeriodo = (f) => (f.de === f.ate ? f.de.split('-').reverse().join('/') : `${f.de.split('-').reverse().join('/')} a ${f.ate.split('-').reverse().join('/')}`);
