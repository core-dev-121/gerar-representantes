// Gerar in Vitro · Representantes — inicialização, rotas e estrutura da tela.
import { estado, get, post, ApiErro, carregarLookups } from './core/api.js';
import { html, icone, render, $, toast, erro, modal, fmt, dadosForm, confirmar, hojeISO, somarDias } from './core/ui.js';
import { iniciarSincronizacao, sincronizar, filaListar, filaRemover, tentarDeNovo } from './core/offline.js';

const app = document.getElementById('app');

// ---------------------------------------------------------------------------------------------
// Rotas (#/caminho). Cada tela é um módulo carregado sob demanda.
// ---------------------------------------------------------------------------------------------
const ROTAS = [
  ['inicio', () => import('./views/rep-inicio.js'), ['representante']],
  ['visita/nova', () => import('./views/rep-visita.js'), ['representante', 'admin', 'gestor']],
  ['visita/atual', () => import('./views/rep-visita.js'), ['representante', 'admin', 'gestor']],
  ['rota', () => import('./views/rep-rota.js'), ['representante']],
  ['resultados', () => import('./views/rep-resultados.js'), ['representante']],
  ['medicos', () => import('./views/medicos.js')],
  ['medicos/novo', () => import('./views/medicos.js'), ['representante', 'admin', 'gestor']],
  ['medicos/:id', () => import('./views/medicos.js')],
  ['medicos/:id/editar', () => import('./views/medicos.js'), ['representante', 'admin', 'gestor']],
  ['perfil', () => import('./views/perfil.js')],
  ['privacidade', () => import('./views/perfil.js')],
  ['dashboard', () => import('./views/gestor-dashboard.js'), ['admin', 'gestor']],
  ['mapa', () => import('./views/gestor-mapa.js'), ['admin', 'gestor']],
  ['equipe', () => import('./views/gestor-equipe.js'), ['admin', 'gestor']],
  ['equipe/:id', () => import('./views/gestor-equipe.js'), ['admin', 'gestor']],
  ['visitas', () => import('./views/gestor-visitas.js'), ['admin', 'gestor']],
  ['relatorios', () => import('./views/relatorios.js'), ['admin', 'gestor']],
  ['encaminhamentos', () => import('./views/encaminhamentos.js'), ['admin', 'gestor', 'recepcao']],
  ['admin', () => import('./views/admin.js'), ['admin', 'gestor']],
  ['admin/:aba', () => import('./views/admin.js'), ['admin', 'gestor']],
];

const NAV = {
  representante: {
    baixo: [['inicio', 'Início', 'casa'], ['rota', 'Rota', 'rota'], ['medicos', 'Médicos', 'estetoscopio'], ['resultados', 'Resultados', 'grafico']],
    menu: [['visita/nova', 'Nova visita', 'pinMais'], ['perfil', 'Meu perfil', 'usuario'], ['privacidade', 'Privacidade (LGPD)', 'escudo']],
  },
  gestor: {
    baixo: [['dashboard', 'Dashboard', 'casa'], ['medicos', 'Médicos', 'estetoscopio'], ['equipe', 'Equipe', 'equipe'], ['relatorios', 'Relatórios', 'grafico']],
    menu: [['mapa', 'Mapa de visitas', 'mapa'], ['visitas', 'Visitas e alertas', 'calendario'], ['encaminhamentos', 'Encaminhamentos', 'aperto'],
      ['admin', 'Administração', 'engrenagem'], ['perfil', 'Meu perfil', 'usuario'], ['privacidade', 'Privacidade (LGPD)', 'escudo']],
  },
  recepcao: {
    baixo: [['encaminhamentos', 'Encaminhar', 'aperto'], ['medicos', 'Médicos', 'estetoscopio'], ['perfil', 'Perfil', 'usuario']],
    menu: [['privacidade', 'Privacidade (LGPD)', 'escudo']],
  },
};
NAV.admin = NAV.gestor;

const inicial = () => ({ representante: 'inicio', recepcao: 'encaminhamentos' }[estado.usuario?.papel] || 'dashboard');

export function ir(caminho) {
  const alvo = `#/${caminho.replace(/^#?\/?/, '')}`;
  if (location.hash === alvo) rotear();
  else location.hash = alvo;
}

function casar(caminho) {
  const partes = caminho.split('/').filter(Boolean);
  for (const [padrao, carregar, papeis] of ROTAS) {
    const pp = padrao.split('/');
    if (pp.length !== partes.length) continue;
    const params = {};
    let ok = true;
    pp.forEach((p, i) => {
      if (p.startsWith(':')) {
        if (p === ':id' && !/^\d+$/.test(partes[i])) ok = false;
        params[p.slice(1)] = decodeURIComponent(partes[i]);
      } else if (p !== partes[i]) ok = false;
    });
    if (ok) return { padrao, carregar, papeis, params };
  }
  return null;
}

let limpar = null;
let atualizacaoPendente = false;
let geracao = 0;

async function rotear() {
  if (!estado.usuario) return;
  if (atualizacaoPendente && !location.hash.includes('visita/')) { location.reload(); return; }
  const [caminho, busca = ''] = location.hash.replace(/^#\/?/, '').split('?');
  const rota = casar(caminho || inicial());
  if (!rota || (rota.papeis && !rota.papeis.includes(estado.usuario.papel))) { ir(inicial()); return; }
  const minha = ++geracao;
  if (typeof limpar === 'function') { try { limpar(); } catch (e) { console.error(e); } }
  limpar = null;
  document.body.classList.remove('gaveta-aberta');
  marcarNav(caminho || inicial());
  // Contêiner novo a cada tela: evita acumular eventos de telas anteriores.
  const anterior = $('#main');
  const main = document.createElement('main');
  main.id = 'main';
  main.className = 'conteudo';
  anterior.replaceWith(main);
  main.innerHTML = '<div class="esqueleto"></div><div class="esqueleto"></div>';
  window.scrollTo(0, 0);
  try {
    const mod = await rota.carregar();
    if (minha !== geracao) return;
    main.innerHTML = '';
    limpar = await mod.default({
      el: main, params: rota.params, query: Object.fromEntries(new URLSearchParams(busca)), rota: rota.padrao, ir,
    });
  } catch (e) {
    if (minha !== geracao) return;
    console.error(e);
    render(main, html`<div class="cartao vazio">${icone('nuvemOff')}
      ${e instanceof ApiErro && e.offline ? 'Sem conexão. Esta tela precisa de internet.' : (e.message || 'Não foi possível abrir esta tela.')}
      <br><br><button class="btn sec" data-recarregar>Tentar de novo</button></div>`);
  }
}

function marcarNav(caminho) {
  const raiz = caminho.split('/')[0];
  document.querySelectorAll('[data-nav]').forEach((a) => {
    const n = a.dataset.nav;
    a.classList.toggle('ativo', n === caminho || n === raiz);
  });
}

// ---------------------------------------------------------------------------------------------
// Estrutura (topo, menu lateral, barra inferior)
// ---------------------------------------------------------------------------------------------
function montarEstrutura() {
  const u = estado.usuario;
  const nav = NAV[u.papel];
  const menuItens = nav.menu.filter(([r]) => r !== 'admin' || ['admin', 'gestor'].includes(u.papel));
  const ehGestao = ['admin', 'gestor'].includes(u.papel);
  document.body.classList.toggle('com-lateral', ehGestao);
  render(app, html`
    <header class="topo">
      <button class="btn-icone menu" id="btn-menu" aria-label="Menu">${icone('menu')}</button>
      <a class="logo" href="#/"><img src="assets/img/logo.png" alt="Gerar in Vitro"></a>
      <button class="btn-icone" id="btn-sino" aria-label="${ehGestao ? 'Alertas' : 'Envios pendentes'}">${icone(ehGestao ? 'sino' : 'sync')}<span class="badge oculto" id="badge"></span></button>
    </header>
    <div class="offline-faixa oculto" id="faixa-offline">Sem internet — as visitas ficam salvas no celular e serão enviadas depois.</div>
    <div class="gaveta-fundo" id="gaveta-fundo"></div>
    <aside class="gaveta" aria-label="Menu principal">
      <div class="perfil linha">
        <div class="avatar peq">${fmt.iniciais(u.nome)}</div>
        <div class="flex1"><b>${u.nome}</b><small>${{ admin: 'Administrador', gestor: 'Gestor', representante: 'Representante comercial', recepcao: 'Recepção' }[u.papel]}${u.unidade_nome ? ` · ${u.unidade_nome}` : ''}</small></div>
      </div>
      <nav>
        ${nav.baixo.map(([r, t, i]) => html`<a href="#/${r}" data-nav="${r}">${icone(i)}${t}</a>`)}
        <hr>
        ${menuItens.map(([r, t, i]) => html`<a href="#/${r}" data-nav="${r}">${icone(i)}${t}</a>`)}
        <hr>
        <button id="btn-sair">${icone('sair')}Sair</button>
      </nav>
      <div class="versao">Gerar in Vitro · Representantes v${estado.versao}</div>
    </aside>
    <main class="conteudo" id="main"></main>
    <nav class="rodape">${nav.baixo.map(([r, t, i]) => html`<a href="#/${r}" data-nav="${r}">${icone(i)}<span>${t}</span></a>`)}</nav>
  `);
  $('#btn-menu').onclick = () => document.body.classList.toggle('gaveta-aberta');
  $('#gaveta-fundo').onclick = () => document.body.classList.remove('gaveta-aberta');
  $('#btn-sair').onclick = sair;
  $('#btn-sino').onclick = () => (ehGestao ? ir('visitas?alertas=1') : abrirFila());
  atualizarFaixa();
  if (!ehGestao) filaListar().then(atualizarBadgeFila);
  else atualizarAlertas();
}

function atualizarFaixa() {
  $('#faixa-offline')?.classList.toggle('oculto', estado.online);
  document.body.classList.toggle('sem-rede', !estado.online && !!$('#faixa-offline'));
}

function atualizarBadgeFila(fila) {
  const b = $('#badge');
  if (!b || ['admin', 'gestor'].includes(estado.usuario?.papel)) return;
  const n = fila.length;
  b.textContent = n;
  b.classList.toggle('oculto', n === 0);
  b.classList.toggle('ok', false);
}

async function atualizarAlertas() {
  try {
    const r = await get('visitas', { alertas: 1, limite: 1, de: somarDias(hojeISO(), -30) });
    const b = $('#badge');
    if (b) { b.textContent = r.total > 99 ? '99+' : r.total; b.classList.toggle('oculto', !r.total); }
  } catch { /* sem conexão */ }
}

async function abrirFila() {
  const desenhar = async () => {
    const fila = await filaListar();
    if (!fila.length) return html`<div class="vazio">${icone('checkCirculo')}Tudo enviado. Nenhum registro pendente.</div>`;
    const nomes = { checkin: 'Check-in', checkout: 'Check-out', cancelar: 'Cancelamento' };
    return html`<p class="muted pequeno">Estes registros foram salvos no celular e serão enviados automaticamente quando houver internet.</p>
      <ul class="lista">${fila.map((i) => html`<li>
        <div class="ic">${icone(i.erro ? 'alerta' : 'sync')}</div>
        <div class="flex1"><div class="t">${nomes[i.tipo]} · ${i.payload.medico_nome || i.payload.novo_medico?.nome || ''}</div>
          <div class="s">${fmt.dataHora(i.payload.em?.replace('T', ' '))} ${i.erro ? html`<br><span class="chip erro">${i.erro}</span>` : ''}</div></div>
        ${i.erro ? html`<button class="btn peq sec" data-retentar="${i.id}">Tentar</button><button class="btn peq perigo" data-descartar="${i.id}">Descartar</button>` : ''}
      </li>`)}</ul>`;
  };
  await modal({
    titulo: 'Envios pendentes',
    corpo: await desenhar(),
    acoes: [{ texto: 'Fechar', valor: null, classe: 'sec' }, { texto: 'Enviar agora', valor: 'enviar' }],
    aoAbrir: (el) => {
      el.addEventListener('click', async (e) => {
        const r = e.target.closest('[data-retentar]');
        const d = e.target.closest('[data-descartar]');
        if (r) { await tentarDeNovo(+r.dataset.retentar); }
        if (d && await confirmar('Descartar este registro? Ele não será enviado.', { perigo: true, texto: 'Descartar' })) await filaRemover(+d.dataset.descartar);
        if (r || d) render(el.querySelector('.corpo'), await desenhar());
      });
    },
    antesDeFechar: async (v, el) => {
      if (v !== 'enviar') return true;
      if (!navigator.onLine) { toast('Ainda sem internet.', 'erro'); return false; }
      const n = await sincronizar();
      toast(n ? `${n} registro(s) enviado(s).` : 'Nada novo para enviar.', n ? 'ok' : '');
      render(el.querySelector('.corpo'), await desenhar());
      return false;
    },
  });
}

async function sair() {
  const fila = await filaListar().catch(() => []);
  if (fila.length && !(await confirmar(`Há ${fila.length} registro(s) ainda não enviado(s). Se sair agora, eles serão enviados no próximo login neste aparelho. Sair mesmo assim?`, { texto: 'Sair' }))) return;
  try { await post('logout'); } catch { /* ignora */ }
  estado.usuario = null;
  location.hash = '';
  location.reload();
}

// ---------------------------------------------------------------------------------------------
// Login, aviso de privacidade e troca de senha obrigatória
// ---------------------------------------------------------------------------------------------
function telaLogin(msg = '') {
  document.body.classList.remove('com-lateral');
  render(app, html`
    <div class="tela-login">
      <div class="cartao">
        <img class="logo" src="assets/img/logo.png" alt="Gerar in Vitro – Reprodução Assistida">
        <h2 style="text-align:center;margin-bottom:4px">Gestão de Representantes</h2>
        <p class="muted pequeno" style="text-align:center;margin-top:0">Entre com seu e-mail e senha</p>
        ${msg ? html`<div class="aviso ambar">${msg}</div>` : ''}
        <form id="f-login" novalidate>
          <div class="campo"><label for="email">E-mail</label><input type="email" id="email" name="email" autocomplete="username" inputmode="email" required></div>
          <div class="campo"><label for="senha">Senha</label><input type="password" id="senha" name="senha" autocomplete="current-password" required></div>
          <div class="aviso vermelho oculto" id="erro-login"></div>
          <button class="btn bloco grande" type="submit">Entrar</button>
        </form>
        <p class="pequeno muted" style="text-align:center;margin-bottom:0">Esqueceu a senha? Fale com o administrador do sistema.</p>
      </div>
      <div class="rodape-login">Seus dados são tratados conforme a LGPD.<br>A localização é usada somente no check-in e check-out das visitas.</div>
    </div>`);
  const f = $('#f-login');
  f.onsubmit = async (e) => {
    e.preventDefault();
    const b = f.querySelector('button');
    const err = $('#erro-login');
    b.disabled = true; b.textContent = 'Entrando…'; err.classList.add('oculto');
    try {
      const r = await post('login', dadosForm(f));
      aplicarSessao(r);
      await iniciarApp();
    } catch (ex) {
      err.textContent = ex.message; err.classList.remove('oculto');
      b.disabled = false; b.textContent = 'Entrar';
    }
  };
}

function aplicarSessao(r) {
  estado.usuario = r.usuario;
  estado.csrf = r.csrf;
  estado.config = r.config || {};
  estado.avisoPrivacidade = r.aviso_privacidade || '';
  estado.versao = r.versao || '';
  localStorage.setItem('gv_sessao', JSON.stringify(r));
}

function telaConsentimento() {
  return new Promise((resolve) => {
    render(app, html`
      <div class="tela-login"><div class="cartao" style="width:min(620px,100%)">
        <h2 class="linha">${icone('escudo')} Aviso de privacidade</h2>
        <p class="muted pequeno">Antes de começar, leia como seus dados são usados (Lei Geral de Proteção de Dados).</p>
        <div class="privacidade cartao" style="max-height:50vh;overflow:auto;box-shadow:none">${estado.avisoPrivacidade}</div>
        ${estado.config.encarregado_lgpd ? html`<p class="pequeno muted">Encarregado de dados: ${estado.config.encarregado_lgpd}</p>` : ''}
        <button class="btn bloco grande" id="btn-ciente">Li e estou ciente</button>
        <button class="btn-link bloco" id="btn-sair2" style="width:100%;margin-top:8px">Sair</button>
      </div></div>`);
    $('#btn-ciente').onclick = async () => {
      try {
        await post('me/consentimento');
        estado.usuario.consentimento_em = new Date().toISOString();
        resolve();
      } catch (e) { erro(e); }
    };
    $('#btn-sair2').onclick = sair;
  });
}

function telaTrocarSenha() {
  return new Promise((resolve) => {
    render(app, html`
      <div class="tela-login"><div class="cartao">
        <h2>Crie sua senha</h2>
        <p class="muted pequeno">Por segurança, troque a senha inicial antes de continuar. Use 8 ou mais caracteres, com letras e números.</p>
        <form id="f-senha">
          <div class="campo"><label>Senha atual (a que você recebeu)</label><input type="password" name="atual" autocomplete="current-password" required></div>
          <div class="campo"><label>Nova senha</label><input type="password" name="nova" autocomplete="new-password" minlength="8" required></div>
          <div class="campo"><label>Repita a nova senha</label><input type="password" name="nova2" autocomplete="new-password" required></div>
          <button class="btn bloco grande">Salvar e continuar</button>
        </form>
      </div></div>`);
    $('#f-senha').onsubmit = async (e) => {
      e.preventDefault();
      const d = dadosForm(e.target);
      if (d.nova !== d.nova2) { toast('As senhas não conferem.', 'erro'); return; }
      try {
        await post('me/senha', { atual: d.atual, nova: d.nova });
        estado.usuario.trocar_senha = false;
        toast('Senha alterada.', 'ok');
        resolve();
      } catch (ex) { erro(ex); }
    };
  });
}

async function iniciarApp() {
  if (!estado.usuario.consentimento_em) await telaConsentimento();
  if (estado.usuario.trocar_senha) await telaTrocarSenha();
  montarEstrutura();
  carregarLookups(true);
  if (estado.usuario.papel !== 'admin' && estado.usuario.papel !== 'gestor') iniciarSincronizacao();
  await rotear();
}

// ---------------------------------------------------------------------------------------------
// Inicialização
// ---------------------------------------------------------------------------------------------
window.addEventListener('hashchange', rotear);
document.addEventListener('click', (e) => { if (e.target.closest('[data-recarregar]')) location.reload(); });
window.addEventListener('fila', (e) => atualizarBadgeFila(e.detail));
window.addEventListener('sincronizado', (e) => toast(`${e.detail} registro(s) enviado(s) ao servidor.`, 'ok'));
window.addEventListener('conexao', atualizarFaixa);
window.addEventListener('sessao-expirada', () => {
  estado.usuario = null;
  localStorage.removeItem('gv_sessao');
  telaLogin('Sua sessão expirou. Entre novamente.');
});
window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); window.__instalar = e; });

if ('serviceWorker' in navigator && window.isSecureContext) {
  navigator.serviceWorker.register('sw.js').then((reg) => {
    reg.addEventListener('updatefound', () => {
      const novo = reg.installing;
      novo?.addEventListener('statechange', () => {
        if (novo.state === 'installed' && navigator.serviceWorker.controller) atualizacaoPendente = true;
      });
    });
  }).catch((e) => console.warn('Service worker não registrado', e));
}

(async function boot() {
  try {
    const r = await get('me');
    aplicarSessao(r);
    await iniciarApp();
  } catch (e) {
    if (e instanceof ApiErro && e.offline) {
      // Sem internet: usa a última sessão salva para o representante continuar trabalhando.
      const salvo = localStorage.getItem('gv_sessao');
      if (salvo) {
        aplicarSessao(JSON.parse(salvo));
        await iniciarApp();
        return;
      }
      render(app, html`<div class="tela-login"><div class="cartao vazio">${icone('nuvemOff')}Sem conexão. Conecte-se à internet para o primeiro acesso.<br><br><button class="btn" data-recarregar>Tentar de novo</button></div></div>`);
      return;
    }
    localStorage.removeItem('gv_sessao');
    telaLogin();
  }
})();

