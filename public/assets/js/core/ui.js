// Utilitários de interface: templates seguros (escape automático), ícones, formatação, avisos e modais.

class Raw { constructor(s) { this.s = s; } toString() { return this.s; } }
export const raw = (s) => new Raw(String(s ?? ''));

export function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function val(v) {
  if (v instanceof Raw) return v.s;
  if (Array.isArray(v)) return v.map(val).join('');
  if (v === null || v === undefined || v === false) return '';
  return esc(v);
}

/** Template HTML com escape automático de todos os valores interpolados. */
export function html(strings, ...vals) {
  let out = strings[0];
  vals.forEach((v, i) => { out += val(v) + strings[i + 1]; });
  return new Raw(out);
}

export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
export function render(el, conteudo) { el.innerHTML = String(conteudo); return el; }

// ---------- Ícones (traço, 24×24) ----------
const P = {
  casa: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h5v-6h4v6h5V9.5"/>',
  rota: '<circle cx="6" cy="19" r="2.5"/><circle cx="18" cy="5" r="2.5"/><path d="M8.5 19H16a3.5 3.5 0 0 0 0-7H8a3.5 3.5 0 0 1 0-7h7.5"/>',
  estetoscopio: '<path d="M6 3H5v6a5 5 0 0 0 10 0V3h-1"/><path d="M10 14v1.5a5.5 5.5 0 0 0 11 0V13"/><circle cx="21" cy="11" r="2"/>',
  grafico: '<path d="M4 20V11"/><path d="M10 20V5"/><path d="M16 20v-8"/><path d="M22 20H2"/>',
  pinMais: '<path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><path d="M12 7v6M9 10h6"/>',
  pin: '<path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
  pinCheck: '<path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><path d="m9 10 2 2 4-4"/>',
  calendario: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  usuario: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
  usuarioMais: '<circle cx="10" cy="8" r="4"/><path d="M3 21a7 7 0 0 1 14 0"/><path d="M19 8v6M16 11h6"/>',
  equipe: '<circle cx="9" cy="8" r="3.5"/><path d="M2 20a7 7 0 0 1 14 0"/><circle cx="17.5" cy="9" r="2.5"/><path d="M16.5 14.2A5.5 5.5 0 0 1 22 20"/>',
  aperto: '<path d="m11 17 2 2a1 1 0 0 0 1.4 0l4.6-4.6a1 1 0 0 0 0-1.4L15 9"/><path d="m2 11 4-4 3 1 3-2 4 1 6 6"/><path d="M6 7v6l4 4"/><path d="m9 14 2.5-2.5"/>',
  alvo: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>',
  relogio: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  carro: '<path d="M5 17h14M5 17v2M19 17v2"/><path d="M3 17v-4l2.5-6h13L21 13v4z"/><circle cx="7.5" cy="13.5" r="1"/><circle cx="16.5" cy="13.5" r="1"/>',
  sino: '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  busca: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
  check: '<path d="m5 12 5 5L20 7"/>',
  checkCirculo: '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
  seta: '<path d="m9 6 6 6-6 6"/>',
  voltar: '<path d="m15 6-6 6 6 6"/>',
  sair: '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
  engrenagem: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
  escudo: '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
  mapa: '<path d="m9 4-6 2v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>',
  arquivo: '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
  planilha: '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M4 9h16M4 15h16M10 3v18"/>',
  baixar: '<path d="M12 4v12m-5-5 5 5 5-5"/><path d="M4 20h16"/>',
  subir: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 20h16"/>',
  mais: '<path d="M12 5v14M5 12h14"/>',
  lapis: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
  lixo: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
  telefone: '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>',
  whatsapp: '<path d="M3.5 20.5 5 16a8.5 8.5 0 1 1 3 3z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 1a4 4 0 0 1-2-2l1-1-1-2z"/>',
  navegar: '<path d="m3 11 18-8-8 18-2-8z"/>',
  alerta: '<path d="M12 3 2 21h20z"/><path d="M12 10v5M12 18h.01"/>',
  sync: '<path d="M20 12a8 8 0 0 1-14 5.3M4 12a8 8 0 0 1 14-5.3"/><path d="M18 3v4h-4M6 21v-4h4"/>',
  nuvemOff: '<path d="M3 3l18 18"/><path d="M8 8a5 5 0 0 0-1 9.9h9.5M14 6.3A6 6 0 0 1 19.6 12 3.5 3.5 0 0 1 21 17"/>',
  fechar: '<path d="M6 6l12 12M18 6 6 18"/>',
  predio: '<rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2"/>',
  celular: '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M12 8v6m-3-3 3 3 3-3"/>',
  lista: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
  olho: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  chave: '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>',
  historico: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
  sinal: '<path d="M2 20h.01M7 20v-4M12 20v-8M17 20V8M22 4v16"/>',
};
export function icone(nome, cls = '') {
  return raw(`<svg class="${cls}" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${P[nome] || ''}</svg>`);
}

// ---------- Formatação ----------
const nf = (d) => new Intl.NumberFormat('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });
export const fmt = {
  num: (v, d = 0) => (v === null || v === undefined || v === '' || Number.isNaN(Number(v))) ? '—' : nf(d).format(Number(v)),
  km: (v) => `${fmt.num(v, Number(v) >= 100 ? 0 : 1)} km`,
  pct: (v) => `${fmt.num(v, 1)}%`,
  min: (m) => {
    if (m === null || m === undefined) return '—';
    m = Math.round(Number(m));
    if (m < 60) return `${m} min`;
    return `${Math.floor(m / 60)}h${String(m % 60).padStart(2, '0')}`;
  },
  dist: (m) => (m === null || m === undefined) ? '—' : (m >= 1000 ? `${fmt.num(m / 1000, 1)} km` : `${Math.round(m)} m`),
  data: (s) => { if (!s) return '—'; const [y, m, d] = String(s).slice(0, 10).split('-'); return `${d}/${m}/${y}`; },
  hora: (s) => s ? String(s).slice(11, 16) : '—',
  dataHora: (s) => s ? `${fmt.data(s)} ${fmt.hora(s)}` : '—',
  diaSemana: (s) => new Date(`${String(s).slice(0, 10)}T12:00:00`).toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit' }),
  mes: (am) => { const [y, m] = am.split('-'); const n = new Date(+y, +m - 1, 1).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' }); return n.charAt(0).toUpperCase() + n.slice(1); },
  relativo: (s) => {
    if (!s) return 'nunca';
    const dias = Math.floor((Date.now() - new Date(String(s).replace(' ', 'T')).getTime()) / 86400000);
    if (dias <= 0) return 'hoje';
    if (dias === 1) return 'ontem';
    if (dias < 30) return `há ${dias} dias`;
    if (dias < 365) return `há ${Math.floor(dias / 30)} ${Math.floor(dias / 30) === 1 ? 'mês' : 'meses'}`;
    return `há ${Math.floor(dias / 365)} ano(s)`;
  },
  iniciais: (nome) => String(nome || '?').replace(/^(dra?\.?\s+)/i, '').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase(),
  primeiroNome: (nome) => String(nome || '').split(' ')[0],
};

export function hojeISO(d = new Date()) {
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}
/** Data e hora locais no formato do servidor (AAAA-MM-DD HH:MM:SS). */
export function agoraLocal(d = new Date()) {
  const p = (n) => String(n).padStart(2, '0');
  return `${hojeISO(d)} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`;
}
export function mesISO(d = new Date()) { return hojeISO(d).slice(0, 7); }
export function somarDias(iso, n) { const d = new Date(`${iso}T12:00:00`); d.setDate(d.getDate() + n); return hojeISO(d); }

export const STATUS = {
  prospectado: 'Prospectado',
  negociacao: 'Em negociação',
  parceiro: 'Parceiro',
};
export const chipStatus = (s) => html`<span class="chip ${s}">${STATUS[s] || s}</span>`;

export const UFS = 'AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO'.split(' ');

/** Próxima visita marcada para o médico: atrasada, hoje ou data futura. */
export function chipRetorno(data) {
  if (!data) return '';
  const hoje = hojeISO();
  const [cls, txt] = data < hoje ? ['erro', `${fmt.data(data)} (atrasada)`] : data === hoje ? ['alerta', 'hoje'] : ['prospectado', fmt.data(data)];
  return html`<span class="chip ${cls}">Nova visita: ${txt}</span>`;
}

/** Cidades para sugerir no cadastro: as das unidades e as dos médicos já cadastrados. */
export const cidadesSugeridas = (lk) => [...new Set([...lk.unidades.map((u) => u.cidade).filter(Boolean), ...lk.cidades])].sort((a, b) => a.localeCompare(b, 'pt-BR'));

/** Ao informar uma cidade que tem unidade da clínica, preenche a UF e a unidade do formulário. */
export function ligarCidade(form, unidades) {
  const norm = (s) => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();
  form.cidade.addEventListener('change', () => {
    const u = unidades.find((x) => x.cidade && norm(x.cidade) === norm(form.cidade.value));
    if (!u) return;
    form.cidade.value = u.cidade;
    if (u.uf) form.uf.value = u.uf;
    if (form.unidade_id) form.unidade_id.value = u.id;
  });
}

export const ALERTAS = {
  gps_impreciso: ['GPS impreciso', 'A precisão do GPS estava pior que o limite configurado.'],
  fora_raio: ['Fora do raio', 'O check-in foi feito longe do endereço do consultório.'],
  checkout_fora_raio: ['Check-out fora do raio', 'O check-out foi feito longe do consultório.'],
  deslocamento_impossivel: ['Deslocamento impossível', 'A distância desde a visita anterior não é compatível com o tempo decorrido.'],
  coord_definida_checkin: ['Local definido no check-in', 'O consultório não tinha localização; foi usada a posição deste check-in.'],
  coord_ajustada: ['Local ajustado', 'A posição do consultório (aproximada pelo endereço) foi corrigida por este check-in.'],
  longe_do_endereco: ['Longe do endereço', 'Médico novo cadastrado longe do endereço informado.'],
  horario_ajustado: ['Horário ajustado', 'O horário do celular estava diferente do servidor.'],
  envio_tardio: ['Enviado offline', 'O registro foi feito sem internet e enviado depois.'],
  sobreposicao: ['Sobreposição', 'Esta visita começou antes de a anterior terminar.'],
  duracao_longa: ['Duração longa', 'Visita com mais de 4 horas (possível esquecimento do check-out).'],
  encerrada_pelo_gestor: ['Encerrada pelo gestor', 'O check-out foi lançado pelo gestor.'],
};
export function chipsAlertas(s) {
  if (!s) return '';
  return html`<span class="alertas-lista">${String(s).split(',').filter(Boolean).map((a) => html`<span class="chip alerta" title="${(ALERTAS[a] || [])[1] || ''}">${(ALERTAS[a] || [a])[0]}</span>`)}</span>`;
}

// ---------- Avisos ----------
let toastsEl = null;
export function toast(msg, tipo = '', ms = 3500) {
  if (!toastsEl) { toastsEl = document.createElement('div'); toastsEl.className = 'toasts'; document.body.appendChild(toastsEl); }
  const t = document.createElement('div');
  t.className = `toast ${tipo}`;
  t.textContent = msg;
  toastsEl.appendChild(t);
  setTimeout(() => t.remove(), ms);
}
export function erro(e) {
  console.error(e);
  toast(e?.message || 'Algo deu errado.', 'erro', 5000);
}

/**
 * Modal genérico. acoes: [{texto, valor, classe}]. Retorna uma Promise com o valor da ação (ou null).
 * aoAbrir(el, fechar) permite ligar eventos; antesDeFechar(valor, el) pode retornar false para manter aberto.
 */
export function modal({ titulo, corpo = '', acoes = [{ texto: 'Fechar', valor: null, classe: 'sec' }], largo = false, aoAbrir, antesDeFechar }) {
  return new Promise((resolve) => {
    const fundo = document.createElement('div');
    fundo.className = 'modal-fundo';
    fundo.innerHTML = String(html`
      <div class="modal ${largo ? 'largo' : ''}" role="dialog" aria-modal="true">
        <header><h2>${titulo}</h2><button class="btn-icone" data-fechar aria-label="Fechar">${icone('fechar')}</button></header>
        <div class="corpo">${corpo}</div>
        ${acoes.length ? html`<footer>${acoes.map((a, i) => html`<button class="btn ${a.classe || ''}" data-acao="${i}" type="button">${a.texto}</button>`)}</footer>` : ''}
      </div>`);
    document.body.appendChild(fundo);
    const el = fundo.querySelector('.modal');
    let fechado = false;
    const fechar = async (valor) => {
      if (fechado) return;
      if (antesDeFechar && valor !== null) {
        const ok = await antesDeFechar(valor, el);
        if (ok === false) return;
      }
      fechado = true;
      fundo.remove();
      document.removeEventListener('keydown', tecla);
      resolve(valor);
    };
    const tecla = (e) => { if (e.key === 'Escape') fechar(null); };
    document.addEventListener('keydown', tecla);
    fundo.addEventListener('click', (e) => {
      if (e.target === fundo || e.target.closest('[data-fechar]')) fechar(null);
      const b = e.target.closest('[data-acao]');
      if (b) fechar(acoes[+b.dataset.acao].valor);
    });
    if (aoAbrir) aoAbrir(el, fechar);
    const primeiro = el.querySelector('input, select, textarea');
    if (primeiro && window.innerWidth > 700) setTimeout(() => primeiro.focus(), 50);
  });
}

export function confirmar(mensagem, { titulo = 'Confirmar', texto = 'Confirmar', perigo = false } = {}) {
  return modal({
    titulo,
    corpo: html`<p>${mensagem}</p>`,
    acoes: [{ texto: 'Voltar', valor: false, classe: 'sec' }, { texto, valor: true, classe: perigo ? 'perigo' : '' }],
  }).then((v) => v === true);
}

export function dadosForm(form) {
  const out = {};
  for (const el of form.elements) {
    if (!el.name || el.disabled) continue;
    if (el.type === 'checkbox') out[el.name] = el.checked;
    else if (el.type === 'radio') { if (el.checked) out[el.name] = el.value; }
    else out[el.name] = el.value;
  }
  return out;
}

export function marcarErroCampo(form, campo) {
  form.querySelectorAll('.campo.erro').forEach((c) => c.classList.remove('erro'));
  if (!campo) return;
  const el = form.querySelector(`[name="${campo}"]`);
  if (el) { el.closest('.campo')?.classList.add('erro'); el.focus(); }
}

export function debounce(fn, ms = 300) {
  let t;
  return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
}

export function opcoes(lista, selecionado, { vazio = null, valor = 'id', texto = 'nome' } = {}) {
  return html`${vazio !== null ? html`<option value="">${vazio}</option>` : ''}${lista.map((o) => {
    const v = typeof o === 'object' ? o[valor] : o;
    const t = typeof o === 'object' ? o[texto] : o;
    return html`<option value="${v}" ${String(v) === String(selecionado ?? '') ? raw('selected') : ''}>${t}</option>`;
  })}`;
}

export const vazio = (texto, ic = 'lista') => html`<div class="vazio">${icone(ic)}${texto}</div>`;
export const esqueleto = (n = 3) => raw('<div class="esqueleto"></div>'.repeat(n));

export function uuid() {
  if (crypto.randomUUID) return crypto.randomUUID();
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

export function linkMapa(m) {
  if (m.lat && m.lng) return `https://www.google.com/maps/dir/?api=1&destination=${m.lat},${m.lng}`;
  const end = [m.endereco, m.bairro, m.cidade, m.uf].filter(Boolean).join(', ');
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(end)}`;
}
export function linkWhats(tel) {
  let d = String(tel || '').replace(/\D/g, '');
  if (d.length <= 11) d = `55${d}`;
  return `https://wa.me/${d}`;
}
