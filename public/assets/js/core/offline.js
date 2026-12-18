// Funcionamento sem internet: fila de check-ins/check-outs (IndexedDB) enviada automaticamente
// quando a conexão volta, e cache local da lista de médicos para busca offline.
import { api, post, get, ApiErro, estado } from './api.js';

const DB = 'gerar-reps';
let dbPromise = null;

function abrir() {
  if (!dbPromise) {
    dbPromise = new Promise((resolve, reject) => {
      const req = indexedDB.open(DB, 1);
      req.onupgradeneeded = () => {
        const db = req.result;
        if (!db.objectStoreNames.contains('fila')) db.createObjectStore('fila', { keyPath: 'id', autoIncrement: true });
        if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv', { keyPath: 'k' });
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }
  return dbPromise;
}

async function tx(store, modo, fn) {
  const db = await abrir();
  return new Promise((resolve, reject) => {
    const t = db.transaction(store, modo);
    const s = t.objectStore(store);
    const r = fn(s);
    t.oncomplete = () => resolve(r?.result);
    t.onerror = () => reject(t.error);
  });
}

// Chaves separadas por usuário, para não misturar dados se o celular for compartilhado.
const chave = (k) => `${estado.usuario?.id || 0}:${k}`;
export const kvGet = async (k) => (await tx('kv', 'readonly', (s) => s.get(chave(k))))?.v ?? null;
export const kvSet = (k, v) => tx('kv', 'readwrite', (s) => s.put({ k: chave(k), v }));
export const kvDel = (k) => tx('kv', 'readwrite', (s) => s.delete(chave(k)));

export async function filaListar() {
  const todos = (await tx('fila', 'readonly', (s) => s.getAll())) || [];
  return todos.filter((i) => i.usuario === estado.usuario?.id);
}
const filaAdd = (item) => tx('fila', 'readwrite', (s) => s.add({ ...item, usuario: estado.usuario?.id, criado: new Date().toISOString() }));
const filaPut = (item) => tx('fila', 'readwrite', (s) => s.put(item));
export const filaRemover = (id) => tx('fila', 'readwrite', (s) => s.delete(id)).then(avisarFila);

async function avisarFila() {
  const fila = await filaListar();
  window.dispatchEvent(new CustomEvent('fila', { detail: fila }));
  return fila;
}

const ROTAS = {
  checkin: () => 'visitas/checkin',
  checkout: (u) => `visitas/${u}/checkout`,
  cancelar: (u) => `visitas/${u}/cancelar`,
};

let sincronizando = null;
/** Envia a fila em ordem. Para no primeiro erro de conexão; erros de validação ficam marcados. */
export function sincronizar() {
  if (sincronizando) return sincronizando;
  sincronizando = (async () => {
    let enviados = 0;
    try {
      const fila = await filaListar();
      const falhou = new Set();
      for (const item of fila) {
        if (item.erro && !item.tentarDeNovo) { falhou.add(item.uuid); continue; }
        if (falhou.has(item.uuid)) continue; // check-out de um check-in que falhou
        try {
          await post(ROTAS[item.tipo](item.uuid), { ...item.payload, offline: true });
          await filaRemover(item.id);
          enviados++;
        } catch (e) {
          if (e instanceof ApiErro && e.offline) break;
          if (e instanceof ApiErro && e.status === 401) break;
          item.erro = e.message;
          item.tentarDeNovo = false;
          falhou.add(item.uuid);
          await filaPut(item);
        }
      }
    } finally {
      sincronizando = null;
      await avisarFila();
    }
    if (enviados) window.dispatchEvent(new CustomEvent('sincronizado', { detail: enviados }));
    return enviados;
  })();
  return sincronizando;
}

/**
 * Tenta enviar agora; sem internet (ou com itens anteriores ainda na fila), guarda para enviar depois.
 * Retorna {offline:true} quando ficou na fila, ou a resposta da API.
 */
export async function enviarOuEnfileirar(tipo, uuid, payload) {
  let pendentes = await filaListar();
  if (pendentes.some((i) => !i.erro)) {
    await sincronizar();
    pendentes = await filaListar();
  }
  if (!pendentes.some((i) => !i.erro && i.uuid === uuid) && !pendentes.some((i) => !i.erro)) {
    try {
      return await post(ROTAS[tipo](uuid), payload);
    } catch (e) {
      if (!(e instanceof ApiErro && e.offline)) throw e;
    }
  }
  await filaAdd({ tipo, uuid, payload });
  await avisarFila();
  return { offline: true };
}

export async function tentarDeNovo(id) {
  const item = (await filaListar()).find((i) => i.id === id);
  if (item) { item.erro = null; item.tentarDeNovo = true; await filaPut(item); }
  return sincronizar();
}

export function iniciarSincronizacao() {
  window.addEventListener('online', () => sincronizar());
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') sincronizar(); });
  setInterval(async () => { if ((await filaListar()).some((i) => !i.erro)) sincronizar(); }, 45000);
  sincronizar();
}

// ---------- Cache de médicos ----------
let atualizando = null;
export async function medicosCache({ atualizar = false } = {}) {
  let cache = await kvGet('medicos');
  const velho = !cache || Date.now() - new Date(cache.em).getTime() > 10 * 60 * 1000;
  if ((atualizar || velho) && !atualizando) {
    atualizando = get('medicos/sync')
      .then(async (r) => { cache = { itens: r.itens, em: new Date().toISOString() }; await kvSet('medicos', cache); return cache; })
      .catch(() => cache)
      .finally(() => { atualizando = null; });
    if (!cache || atualizar) cache = await atualizando;
  }
  return cache?.itens || [];
}

export function normalizar(s) {
  return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/^(dra?\.?\s+)/, '').trim();
}

export function filtrarMedicos(lista, termo) {
  const t = normalizar(termo);
  if (!t) return lista;
  const partes = t.split(/\s+/);
  return lista.filter((m) => {
    const alvo = normalizar([m.nome, m.clinica, m.cidade, m.bairro, m.especialidade].join(' '));
    return partes.every((p) => alvo.includes(p));
  });
}

export { api };
