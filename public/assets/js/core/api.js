// Comunicação com a API (cookie de sessão + cabeçalho CSRF) e estado global da sessão.

export const estado = {
  usuario: null,
  csrf: null,
  config: {},
  avisoPrivacidade: '',
  versao: '',
  lookups: null,
  online: navigator.onLine,
};

export class ApiErro extends Error {
  constructor(mensagem, status, dados = {}) {
    super(mensagem);
    this.status = status;
    this.dados = dados;
    this.offline = status === 0;
  }
}

export function qs(params = {}) {
  const p = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) {
    if (v !== null && v !== undefined && v !== '' && v !== false) p.set(k, v);
  }
  const s = p.toString();
  return s ? `?${s}` : '';
}

export async function api(caminho, { metodo = 'GET', corpo, timeout = 25000 } = {}) {
  const headers = { Accept: 'application/json' };
  const opts = { method: metodo, headers, credentials: 'same-origin' };
  if (corpo !== undefined) {
    headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(corpo);
  }
  if (metodo !== 'GET') headers['X-CSRF-Token'] = estado.csrf || '';
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), timeout);
  opts.signal = ctrl.signal;
  let resp;
  try {
    resp = await fetch(`api/${caminho}`, opts);
  } catch (e) {
    clearTimeout(t);
    definirOnline(false);
    throw new ApiErro('Sem conexão com a internet.', 0, { offline: true });
  }
  clearTimeout(t);
  definirOnline(true);
  let dados = {};
  try { dados = await resp.json(); } catch { dados = {}; }
  if (!resp.ok) {
    if (resp.status === 401 && estado.usuario) window.dispatchEvent(new CustomEvent('sessao-expirada'));
    throw new ApiErro(dados.erro || `Erro ${resp.status}`, resp.status, dados);
  }
  return dados;
}

export const get = (caminho, params) => api(caminho + qs(params));
export const post = (caminho, corpo = {}) => api(caminho, { metodo: 'POST', corpo });
export const put = (caminho, corpo = {}) => api(caminho, { metodo: 'PUT', corpo });
export const del = (caminho) => api(caminho, { metodo: 'DELETE' });

export function definirOnline(v) {
  if (estado.online !== v) {
    estado.online = v;
    window.dispatchEvent(new CustomEvent('conexao', { detail: v }));
  }
}
window.addEventListener('online', () => definirOnline(true));
window.addEventListener('offline', () => definirOnline(false));

export async function carregarLookups(forcar = false) {
  if (estado.lookups && !forcar) return estado.lookups;
  try {
    estado.lookups = await get('lookups');
    localStorage.setItem('gv_lookups', JSON.stringify(estado.lookups));
  } catch (e) {
    const salvo = localStorage.getItem('gv_lookups');
    estado.lookups = salvo ? JSON.parse(salvo) : { unidades: [], especialidades: [], cidades: [], representantes: [] };
  }
  return estado.lookups;
}

export const ehGestao = () => ['admin', 'gestor'].includes(estado.usuario?.papel);
export const ehAdmin = () => estado.usuario?.papel === 'admin';
export const ehRep = () => estado.usuario?.papel === 'representante';
