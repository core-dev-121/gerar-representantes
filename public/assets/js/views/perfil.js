// Perfil do usuário, troca de senha, instalação do app e privacidade (LGPD).
import { estado, post } from '../core/api.js';
import { html, icone, render, $, toast, erro, dadosForm } from '../core/ui.js';

const ehIOS = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const instalado = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

export default async function ({ el, rota }) {
  if (rota === 'privacidade') {
    render(el, html`
      <div class="titulo-pagina"><h1>${icone('escudo')}Privacidade (LGPD)</h1></div>
      <div class="cartao privacidade">${estado.avisoPrivacidade}</div>
      ${estado.config.encarregado_lgpd ? html`<div class="cartao"><b>Encarregado de dados (DPO):</b> ${estado.config.encarregado_lgpd}</div>` : ''}
      <div class="cartao">
        <h3 class="cartao-titulo">Seus dados</h3>
        <p class="pequeno">Você pode baixar uma cópia de todos os seus dados pessoais registrados no sistema (cadastro, visitas com localização, acessos).</p>
        <a class="btn sec" href="api/me/dados" download>${icone('baixar')} Baixar meus dados</a>
      </div>`);
    return;
  }
  const u = estado.usuario;
  render(el, html`
    <div class="titulo-pagina"><h1>${icone('usuario')}Meu perfil</h1></div>
    <div class="cartao">
      <dl class="kv"><dt>Nome</dt><dd>${u.nome}</dd><dt>E-mail</dt><dd>${u.email}</dd>
        <dt>Perfil</dt><dd>${{ admin: 'Administrador', gestor: 'Gestor', representante: 'Representante', recepcao: 'Recepção' }[u.papel]}</dd>
        ${u.unidade_nome ? html`<dt>Unidade</dt><dd>${u.unidade_nome}</dd>` : ''}</dl>
    </div>
    ${!instalado() ? html`<div class="cartao">
      <h3 class="cartao-titulo">Instalar o aplicativo ${icone('celular')}</h3>
      ${ehIOS() ? html`<p class="pequeno">No iPhone, abra no <b>Safari</b>, toque em <b>Compartilhar</b> (quadrado com seta) e depois em <b>“Adicionar à Tela de Início”</b>.</p>`
        : html`<p class="pequeno">Instale o app na tela inicial para abrir com um toque, como um aplicativo.</p>
          <button class="btn" id="btn-instalar">${icone('baixar')} Instalar agora</button>
          <p class="pequeno muted" id="dica-instalar" style="display:none">Se o botão não funcionar, abra o menu do Chrome (⋮) e toque em <b>“Instalar app”</b> ou <b>“Adicionar à tela inicial”</b>.</p>`}
    </div>` : ''}
    <form class="cartao" id="f-senha">
      <h3 class="cartao-titulo">Trocar senha ${icone('chave')}</h3>
      <div class="campo"><label>Senha atual</label><input type="password" name="atual" autocomplete="current-password" required></div>
      <div class="campo"><label>Nova senha</label><input type="password" name="nova" autocomplete="new-password" minlength="8" required></div>
      <div class="campo"><label>Repita a nova senha</label><input type="password" name="nova2" autocomplete="new-password" required></div>
      <p class="pequeno muted">Mínimo de 8 caracteres, com letras e números. Os outros aparelhos conectados serão desconectados.</p>
      <button class="btn">Salvar nova senha</button>
    </form>
    <div class="cartao"><a href="#/privacidade" class="linha">${icone('escudo')} Aviso de privacidade e meus dados ${icone('seta', 'seta')}</a></div>`);

  $('#btn-instalar', el)?.addEventListener('click', async () => {
    if (window.__instalar) {
      window.__instalar.prompt();
      await window.__instalar.userChoice;
      window.__instalar = null;
    } else {
      $('#dica-instalar', el).style.display = 'block';
    }
  });
  $('#f-senha', el).addEventListener('submit', async (e) => {
    e.preventDefault();
    const d = dadosForm(e.target);
    if (d.nova !== d.nova2) { toast('As senhas não conferem.', 'erro'); return; }
    try {
      await post('me/senha', { atual: d.atual, nova: d.nova });
      e.target.reset();
      toast('Senha alterada.', 'ok');
    } catch (ex) { erro(ex); }
  });
}
