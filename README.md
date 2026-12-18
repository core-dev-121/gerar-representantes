# Gerar in Vitro · Gestão de Representantes

Aplicativo web progressivo (PWA) para a gestão dos representantes comerciais da Gerar in Vitro: visitas a médicos com check-in/check-out validados por GPS, quilometragem pela rota real, carteira de médicos com classificação, encaminhamentos de pacientes, painel de gestão, mapa, relatórios em PDF/Excel e painel administrativo.

- **Endereço de produção:** `https://app.gerarinvitro.com.br`
- **Versão:** 1.1.0
- **Propriedade:** o código-fonte, o banco de dados e a hospedagem pertencem à Gerar in Vitro.
- **Manual do usuário/administrador:** [`docs/Manual-de-Administracao.pdf`](docs/Manual-de-Administracao.pdf)

---

## Sumário

1. [Tecnologias](#1-tecnologias)
2. [Estrutura de pastas](#2-estrutura-de-pastas)
3. [Instalação na HostGator](#3-instalação-na-hostgator)
4. [Configuração](#4-configuração)
5. [Atualização de versão](#5-atualização-de-versão)
6. [Backup e restauração](#6-backup-e-restauração)
7. [Arquitetura](#7-arquitetura)
8. [Regras de negócio](#8-regras-de-negócio)
9. [API REST](#9-api-rest)
10. [Banco de dados](#10-banco-de-dados)
11. [Segurança e LGPD](#11-segurança-e-lgpd)
12. [Serviços externos e custos](#12-serviços-externos-e-custos)
13. [Desenvolvimento local](#13-desenvolvimento-local)
14. [Personalização](#14-personalização)
15. [Bibliotecas de terceiros](#15-bibliotecas-de-terceiros)

---

## 1. Tecnologias

| Camada | Tecnologia |
|---|---|
| Servidor | PHP 8.0+ sem framework (PDO), Apache com `mod_rewrite` |
| Banco | MySQL 5.7+ ou MariaDB 10.3+ (`utf8mb4`) |
| Front-end | JavaScript puro (módulos ES), sem etapa de build, CSS próprio |
| PWA | Service worker gerado pelo PHP, manifest, IndexedDB para uso offline |
| Mapas | Leaflet 1.9 + OpenStreetMap |
| Gráficos | Chart.js 4 |
| PDF | FPDF 1.9 |
| Excel | Gerador XLSX próprio (`ZipArchive`) |
| Rotas e km | OSRM (padrão), OpenRouteService ou linha reta |
| Geocodificação | Nominatim (OpenStreetMap) |

Não há dependências de Composer ou npm: todas as bibliotecas estão no repositório. Qualquer hospedagem PHP/MySQL compartilhada atende.

## 2. Estrutura de pastas

```
├── app/                    código do servidor (não acessível pela web)
│   ├── bootstrap.php       autoload, configuração, fuso, log de erros
│   ├── cron.php            rotina diária (opcional, via cron)
│   ├── controllers/        um controller por área da API
│   ├── src/                núcleo: Auth, Db, Router, Geo, Indicadores, Pdf, Xlsx…
│   ├── vendor/fpdf/        biblioteca FPDF
│   └── views/              modelo do service worker e logo dos relatórios em PDF
├── config/
│   ├── config.php          gerado pelo instalador (NÃO versionar / NÃO compartilhar)
│   └── config.exemplo.php  modelo para configuração manual
├── database/
│   ├── schema.sql          criação das tabelas (idempotente)
│   ├── unidades.php        unidades criadas pelo instalador
│   └── demo.php            dados de exemplo pela linha de comando (só desenvolvimento)
├── docs/                   manual em PDF e fonte HTML do manual
├── public/                 RAIZ DO SUBDOMÍNIO (única pasta exposta na web)
│   ├── index.php           front controller: API, sw.js e o app
│   ├── instalar.php        instalador web (bloqueia-se após a instalação)
│   ├── manifest.webmanifest
│   ├── .htaccess           HTTPS obrigatório, rewrite, cache
│   └── assets/
│       ├── css/app.css
│       ├── img/            logo e ícones do app
│       ├── js/app.js       inicialização, rotas e layout
│       ├── js/core/        api, ui, geo, offline, mapa, graficos
│       ├── js/views/       uma tela por arquivo
│       └── vendor/         leaflet, chartjs
├── storage/logs/           log de erros do PHP (php-AAAA-MM.log)
└── .htaccess               proteção extra: redireciona tudo para public/
```

As pastas `app/`, `config/`, `database/`, `docs/` e `storage/` têm um `.htaccess` com `Require all denied`.

## 3. Instalação na HostGator

Tempo estimado: 20 minutos. Tudo é feito no **cPanel** da conta da clínica.

### 3.1 Subdomínio

1. cPanel › **Domínios** (ou *Subdomínios*) › criar `app.gerarinvitro.com.br`.
2. Em **Raiz do documento**, informe a pasta `public` do projeto, por exemplo `app.gerarinvitro.com.br/public`.

   > O subdomínio precisa apontar para `public/`, e não para a pasta do projeto. Assim, o código, a configuração e os logs ficam fora do alcance da web.
3. **DNS na Cloudflare.** O domínio `gerarinvitro.com.br` usa os servidores DNS da Cloudflare, então criar o subdomínio no cPanel não basta. No painel da Cloudflare › **DNS › Registros**, adicione:

   | Tipo | Nome | Conteúdo | Proxy |
   |---|---|---|---|
   | A | `app` | IP do servidor, mostrado no cPanel em **Endereço IP compartilhado** | **Somente DNS** (nuvem cinza) |

   > Use **Somente DNS**: assim o AutoSSL da HostGator consegue emitir o certificado, e o sistema recebe o IP real de quem acessa. Não altere os outros registros do domínio, que atendem o site e o e-mail da clínica.

### 3.2 HTTPS

Espere o endereço `app.gerarinvitro.com.br` responder (passo 3.1) e então abra o cPanel › **SSL/TLS Status** › selecione o subdomínio › **Run AutoSSL**. O certificado é gratuito e renovado automaticamente. O GPS dos celulares só funciona em HTTPS, e o `.htaccess` redireciona HTTP para HTTPS.

### 3.3 Banco de dados

1. cPanel › **Bancos de dados MySQL** › criar um banco (ex.: `conta_reps`).
2. Criar um usuário com senha forte (ex.: `conta_reps`).
3. **Adicionar usuário ao banco** com **todos os privilégios**.

### 3.4 Arquivos

1. Envie o arquivo `.zip` do projeto pelo **Gerenciador de arquivos** para a pasta do subdomínio (ex.: `/home/CONTA/app.gerarinvitro.com.br/`) e use **Extrair**.
2. Confira que a pasta `config/` tem permissão de escrita (755 normalmente basta na HostGator).
3. Em **Selecionar versão do PHP** (MultiPHP Manager), escolha **PHP 8.1 ou superior** para o subdomínio, com as extensões `pdo_mysql`, `mbstring`, `curl`, `zip` e `json` (já vêm ativas por padrão).

### 3.5 Instalador

1. Abra `https://app.gerarinvitro.com.br`. Sem configuração, o sistema redireciona para `instalar.php`.
2. O instalador verifica os requisitos e pede:
   - dados do banco (host `localhost`, nome, usuário e senha criados no passo 3.3);
   - nome, e-mail e senha do primeiro administrador.
3. Ao concluir, ele cria as tabelas, as unidades listadas em `database/unidades.php`, o administrador e o arquivo `config/config.php`. Depois disso, `instalar.php` se recusa a rodar de novo e pode ser apagado do servidor.

### 3.6 Rotina diária (opcional)

A manutenção diária (retenção LGPD e limpeza) roda sozinha no primeiro acesso do dia ao painel. Se preferir agendar, crie em cPanel › **Cron Jobs**, uma vez por dia:

```
php /home/CONTA/app.gerarinvitro.com.br/app/cron.php
```

### 3.7 Depois de instalar

Siga o capítulo 2 do manual (*Primeiros passos*): unidades, configurações de LGPD, usuários, médicos e metas.

Para apresentar o sistema com nomes fictícios, use **Administração › Sistema › Carregar dados de exemplo**. Os usuários de exemplo recebem senha aleatória, então ninguém entra com eles. O botão **Apagar dados de exemplo** remove só o que é fictício (`App\Demo`).

## 4. Configuração

### 4.1 Arquivo `config/config.php`

Gerado pelo instalador. Modelo em `config/config.exemplo.php`:

```php
return [
    'db' => ['host' => 'localhost', 'port' => 3306, 'name' => 'conta_reps', 'user' => 'conta_reps', 'pass' => '...'],
    'timezone' => 'America/Sao_Paulo',
    'debug' => false,   // true mostra a mensagem de erro real na API. NUNCA em produção.
];
```

### 4.2 Configurações no painel

As demais configurações ficam na tabela `configuracoes` e são editadas em **Administração › Configurações** (raio de check-in, precisão de GPS, serviço de rotas, pesos do ranking, retenção LGPD, texto do aviso de privacidade etc.). Os valores padrão estão em `app/src/Settings.php` (`DEFAULTS`).

## 5. Atualização de versão

1. Faça **backup do banco** (seção 6).
2. Envie os arquivos novos **sem sobrescrever** `config/config.php`.
3. Se a versão trouxer mudanças de banco, rode os scripts indicados nas notas da versão (o `schema.sql` usa `CREATE TABLE IF NOT EXISTS` e pode ser reaplicado com segurança).
4. Pronto. O service worker é versionado automaticamente por um hash dos arquivos de `public/assets/`, então os celulares recebem a versão nova na próxima abertura do app, sem reinstalar.

Para mudar o número da versão exibido, altere `APP_VERSION` em `app/bootstrap.php`.

## 6. Backup e restauração

- **Backup:** cPanel › Backup › *Baixar um backup do banco de dados MySQL*. Recomendado semanalmente e antes de toda atualização. Os arquivos do sistema não mudam com o uso, exceto `config/config.php` (guarde uma cópia em local seguro).
- **Restauração:** cPanel › Backup › *Restaurar um backup do banco de dados MySQL*, ou importe o `.sql.gz` pelo phpMyAdmin.
- **Mudança de servidor:** copie os arquivos, restaure o banco e ajuste `config/config.php`.

## 7. Arquitetura

### 7.1 Servidor

- `public/index.php` é o único ponto de entrada. Ele:
  - redireciona para o instalador se não houver configuração;
  - envia os cabeçalhos de segurança (CSP, `X-Frame-Options` etc.);
  - registra as rotas da API (`/api/...`) no `App\Router`;
  - valida o token CSRF em todas as requisições que alteram dados, exceto o login;
  - gera o `sw.js` a partir de `app/views/sw.js`, com a lista de arquivos e a versão;
  - entrega o HTML do app (SPA) para as demais URLs.
- Controllers retornam arrays, que viram JSON. Erros de negócio usam `App\HttpError` (status + `codigo` + dados).
- `App\Db` é um wrapper fino sobre PDO, com prepared statements sempre e modo estrito.
- Todas as consultas são compatíveis com MySQL 5.7 (sem CTE ou funções de janela) e com `ONLY_FULL_GROUP_BY`.

### 7.2 Cliente

- SPA com roteamento por hash (`#/inicio`, `#/medicos/12`…) em `public/assets/js/app.js`. Cada tela é um módulo em `js/views/` carregado sob demanda e devolve uma função de limpeza, que para o GPS, remove mapas e cancela timers.
- `js/core/ui.js` tem o template `html` com escape automático (proteção contra XSS), formatadores pt-BR, modais e toasts.
- `js/core/offline.js` mantém, no IndexedDB:
  - a **fila** de check-in, check-out e cancelamento feitos sem internet;
  - o **cache da carteira de médicos**, para a busca na Nova Visita funcionar offline;
  - a **visita ativa**.

  A fila é enviada em ordem quando a conexão volta (evento `online`, ao reabrir o app e a cada 45 s). Cada visita tem um UUID gerado no celular, então reenviar é idempotente.
- O service worker usa estratégia *network-first* para o app e nunca guarda respostas da API em cache.

## 8. Regras de negócio

### 8.1 Check-in (`VisitasController::checkin`)

1. Precisão do GPS precisa ser ≤ `precisao_max_m` (100 m). Caso contrário: erro `gps_impreciso`.
2. Distância até o consultório:
   - posição do consultório confirmada (`geo_fonte` = `checkin` ou `manual`): raio `raio_checkin_m` (150 m);
   - posição só pelo endereço (`geo_fonte` = `endereco`): raio `raio_endereco_m` (1000 m). O check-in **corrige** a posição do consultório (alerta `coord_ajustada`);
   - consultório sem posição: o check-in define a posição (alerta `coord_definida_checkin`).
3. Fora do raio: recusado (`fora_raio`) se `politica_fora_raio` = `bloquear`, ou aceito com alerta se = `sinalizar`.
4. Uma visita aberta por representante (`visita_ativa`).
5. Deslocamento desde o check-in anterior do dia acima de `velocidade_max_kmh` (120 km/h): alerta `deslocamento_impossivel`.
6. Registros vindos da fila offline **nunca são recusados** pelas regras 1 e 3. Eles recebem alertas (`envio_tardio`, `gps_impreciso`, `fora_raio`), porque o representante já saiu do local.
7. Vale o horário do momento do registro no celular (importante para envios offline). Horário mais de 5 minutos no futuro é trocado pelo do servidor (alerta `horario_ajustado`). Registros com mais de 15 dias são recusados. Check-out anterior ao check-in é ajustado para o horário do check-in.

### 8.2 Check-out

- Mais de `raio_checkin_m` do consultório: erro `pode_forcar`. O app pede confirmação e reenvia com `forcar`, gerando o alerta `checkout_fora_raio`.
- Duração acima de 4 h: alerta `duracao_longa`. Sobreposição com outra visita: alerta `sobreposicao`.
- A classificação escolhida no check-out atualiza o médico e grava `medico_status_hist`.
- **Próxima visita** (`medicos.retorno_em`, `retorno_motivo`): o check-out dá baixa na que estava marcada até aquele dia e grava a nova, se o representante informar (`retorno`). Também pode ser marcada no cadastro e na ficha do médico.
- **Unidade da visita:** é a unidade do médico; sem ela, a do representante. Um representante pode atender médicos de várias unidades.

### 8.3 Quilometragem (`App\Trechos`, `App\Geo`)

- Para cada visita, o **trecho** vai do check-in anterior (mesmo representante, mesmo dia) até o check-in atual.
- Distância e tempo vêm do serviço de rotas (`roteamento`):
  - `osrm` (padrão);
  - `ors` (precisa de `ors_api_key`);
  - `linha`: linha reta × `fator_linha_reta`, usado também como reserva quando o serviço falha.
- Resultados ficam em cache em `geo_cache`. A geometria da rota é guardada em polyline para o mapa.
- Visitas enviadas fora de ordem (offline) disparam `Trechos::recalcularDia()`.

### 8.4 Indicadores (`App\Indicadores`)

- **Conversão** = parceiros ÷ médicos cadastrados até o fim do período, usando `medico_status_hist`, de modo que períodos passados refletem a classificação da época.
- **Ranking** = visitas × `pontos_visita` + novos médicos × `pontos_novo_medico` + novos parceiros × `pontos_parceiro` + encaminhamentos × `pontos_encaminhamento`.
- **Encaminhamentos** contam para o representante responsável pelo médico (`medicos.representante_id`).
- Todos os indicadores aceitam os filtros período, representante, cidade e unidade (`App\Filtro`). Um gestor vinculado a uma unidade é sempre restrito a ela no servidor.

## 9. API REST

Base: `/api`. Respostas em JSON. Autenticação por cookie de sessão `gv_sessao` (HttpOnly, Secure, SameSite=Lax). Requisições que alteram dados exigem o cabeçalho `X-CSRF-Token`, cujo valor vem de `GET /api/me`. Erros retornam `{ "erro": "mensagem" }`, às vezes com campos extras como `codigo` ou `campo`, e o status HTTP correspondente (401 sem login, 403 sem permissão, 409 conflito, 419 CSRF inválido, 422 validação, 429 excesso de tentativas).

Perfis: **A** admin · **G** gestor · **R** representante · **P** recepção.

| Método | Rota | Perfis | Descrição |
|---|---|---|---|
| POST | `/login` | todos | Login (e-mail, senha). Limite de tentativas por IP e por e-mail |
| POST | `/logout` | todos | Encerra a sessão |
| GET | `/me` | todos | Usuário atual, token CSRF e configurações públicas |
| POST | `/me/consentimento` | todos | Registra a ciência do aviso de privacidade |
| POST | `/me/senha` | todos | Troca de senha |
| GET | `/me/dados` | todos | Exporta os dados pessoais do usuário (LGPD) |
| GET | `/lookups` | todos | Listas auxiliares (especialidades, unidades, representantes, cidades) |
| GET | `/medicos` | A G R P | Lista com filtros, busca e contagens (`retorno=1`: precisam de nova visita) |
| GET | `/medicos/sync` | A G R | Carteira compacta para o cache offline |
| POST | `/medicos` | A G R | Cadastro (409 se houver duplicado, a menos que `ignorar_duplicado`) |
| POST | `/medicos/importar` | A G | Importação CSV |
| POST | `/medicos/geocodificar` | A G | Geocodifica médicos sem posição (em lotes, cursor `apos`) |
| GET | `/medicos/{id}` | A G R P | Ficha completa |
| PUT | `/medicos/{id}` | A G R | Edição (inclui posição manual e classificação) |
| DELETE | `/medicos/{id}` | A G | Exclui (ou desativa, se tiver visitas) |
| POST | `/visitas/checkin` | R | Check-in (`uuid`, `medico_id` ou `novo_medico`, `lat`, `lng`, `precisao`, `em`) |
| POST | `/visitas/{uuid}/checkout` | R | Check-out (`lat`, `lng`, `precisao`, `status_medico`, `observacoes`, `retorno`, `forcar`) |
| POST | `/visitas/{uuid}/cancelar` | R | Cancela a própria visita |
| GET | `/visitas` | A G R | Lista com filtros (`alertas=1` para pendentes) |
| GET | `/visitas/{id}` | A G R | Detalhe |
| POST | `/visitas/{id}/revisar` | A G | Marca alertas como revisados |
| POST | `/visitas/{id}/encerrar` | A G | Check-out lançado pelo gestor, ou cancelamento |
| GET | `/rep/inicio` | R | Dados da tela inicial |
| GET | `/rep/rota` | R | Visitas do dia com trechos e roteiro |
| GET | `/rep/resultados` | R | Resultados do mês |
| POST | `/roteiro` | R A G | Adiciona médico ao roteiro do dia |
| POST | `/roteiro/ordem` | R A G | Reordena o roteiro |
| DELETE | `/roteiro/{id}` | R A G | Remove do roteiro |
| GET | `/dashboard` | A G | Indicadores, séries, ranking, cidades, alertas |
| GET | `/mapa` | A G | Visitas, trajetos e médicos para o mapa |
| GET | `/relatorios/{tipo}` | A G | `tipo` = `visitas`, `medicos`, `desempenho`, `quilometragem`, `encaminhamentos`; `formato` = `pdf` ou `xlsx` |
| GET/POST | `/encaminhamentos` | A G P | Lista / registra |
| DELETE | `/encaminhamentos/{id}` | A G P | Exclui (recepção: só os próprios, em até 24 h) |
| GET/POST/PUT | `/admin/usuarios[/{id}]` | A G | Usuários (gestor: só representantes da sua unidade) |
| POST | `/admin/usuarios/{id}/anonimizar` | A | Exclusão de dados pessoais (LGPD) |
| GET/POST/PUT | `/admin/unidades[/{id}]` | A | Unidades |
| GET/POST/PUT | `/admin/especialidades[/{id}]` | A G | Especialidades |
| GET/POST | `/admin/metas` | A G | Metas do mês |
| GET/PUT | `/admin/config` | A | Configurações |
| GET | `/admin/auditoria` | A | Log de auditoria |
| POST | `/admin/manutencao` | A | Executa a rotina diária |
| GET | `/admin/sistema` | A | Situação do servidor e totais |
| POST/DELETE | `/admin/demo` | A | Carrega / apaga os dados de exemplo |

Os filtros comuns (painel, mapa, relatórios, listas) são `de`, `ate` (AAAA-MM-DD), `rep`, `cidade` e `unidade`.

## 10. Banco de dados

Definição completa em `database/schema.sql`.

| Tabela | Conteúdo |
|---|---|
| `unidades` | Unidades da clínica |
| `usuarios` | Usuários, perfil (`admin`, `gestor`, `representante`, `recepcao`), hash bcrypt, ciência LGPD |
| `sessoes` | Sessões ativas (hash do token, expiração deslizante) |
| `login_tentativas` | Controle de tentativas de login |
| `especialidades` | Especialidades médicas |
| `medicos` | Carteira: contatos, endereço, `lat`/`lng` + `geo_fonte`, `status`, responsável, unidade, próxima visita |
| `medico_status_hist` | Histórico de classificação (base da conversão histórica) |
| `visitas` | Check-in/out (posição, precisão, distância), duração, trecho (km, min, geometria, fonte), `alertas`, revisão |
| `encaminhamentos` | Data, médico, unidade, código interno opcional, quem registrou (sem dados do paciente) |
| `metas` | Metas mensais por representante |
| `roteiro` | Roteiro planejado por dia |
| `configuracoes` | Configurações editáveis (chave/valor) |
| `auditoria` | Quem fez o quê, quando e de qual IP |
| `geo_cache` | Cache de rotas e geocodificação |

## 11. Segurança e LGPD

- **Autenticação:**
  - senhas com `password_hash` (bcrypt), mínimo de 8 caracteres com letras e números;
  - sessões em tabela própria, com o token guardado como hash e expiração configurável;
  - troca de senha e desativação encerram as demais sessões;
  - limite de 8 tentativas por e-mail e 30 por IP a cada 15 minutos.
- **Autorização:** verificada no servidor em cada rota (`Auth::require`). A restrição por unidade dos gestores é aplicada nas consultas.
- **CSRF:** token por sessão no cabeçalho `X-CSRF-Token`.
- **XSS:** escape automático em todos os templates do front-end. CSP `script-src 'self'`, sem scripts inline.
- **SQL injection:** somente prepared statements.
- **Transporte:** HTTPS obrigatório (redirect + HSTS).
- **LGPD:**
  - GPS coletado apenas no check-in e no check-out, com o app em primeiro plano;
  - aviso de privacidade com ciência registrada;
  - exportação dos próprios dados (`/api/me/dados`);
  - anonimização de usuários;
  - retenção configurável das coordenadas detalhadas (`retencao_gps_meses`, rotina em `App\Manutencao`): após o prazo, as coordenadas viram a posição do consultório e as geometrias são apagadas;
  - nenhum dado de paciente além de um código interno opcional;
  - auditoria das ações administrativas e das exportações.
- **Logs:** erros do PHP em `storage/logs/php-AAAA-MM.log` (pasta bloqueada para a web). Com `debug` = `false`, a API não expõe detalhes de erros.

## 12. Serviços externos e custos

Todos os serviços usados são **gratuitos** e não exigem cadastro na configuração padrão. Não há mensalidade de licença.

| Serviço | Uso | Observação |
|---|---|---|
| HostGator (plano atual da clínica) | Hospedagem e banco | Sem custo adicional; SSL gratuito (AutoSSL) |
| OpenStreetMap (tiles) | Imagens do mapa | Gratuito, uso moderado conforme a política da OSMF; atribuição exibida no mapa |
| OSRM (`router.project-osrm.org`) | Rota e km entre visitas | Servidor público gratuito, sem garantia de disponibilidade. Se ficar instável, use o OpenRouteService (gratuito com cadastro, 2.000 rotas/dia) ou o modo linha reta. As rotas ficam em cache |
| Nominatim (OpenStreetMap) | Endereço → coordenadas | Gratuito, 1 requisição/s. Informe o e-mail de contato técnico nas Configurações |

Para o volume da equipe (dezenas de visitas por dia), os limites gratuitos sobram com folga.

## 13. Desenvolvimento local

Requisitos: PHP 8.0+ com `pdo_mysql`, `mbstring`, `curl` e `zip`, e um MySQL ou MariaDB.

```bash
# servidor embutido do PHP (index.php atua como roteador)
cd public
php -S 127.0.0.1:8080 index.php
# abra http://127.0.0.1:8080 → instalador
```

Fora de `localhost`, o GPS do navegador só funciona com HTTPS. Para testar no celular, use um túnel HTTPS ou publique em um subdomínio de homologação.

**Dados de exemplo com login** (só para desenvolvimento, **nunca em produção**, porque a senha é conhecida):

```bash
php database/demo.php            # recusa se já houver médicos ou visitas
php database/demo.php --forcar   # apaga TODOS os médicos/visitas/encaminhamentos/metas e gera de novo
```

O script cria os usuários `gestor@demo.local`, `recepcao@demo.local`, `ana@demo.local`, `ricardo@demo.local`, `marcos@demo.local` e `juliana@demo.local` (senha `Demo12345`), 120 médicos fictícios nas cidades das unidades e cerca de três meses de visitas.

Para regerar o PDF do manual a partir de `docs/manual/manual-administracao.html`, abra o arquivo no Chrome e use **Imprimir › Salvar como PDF** (A4, com gráficos de fundo).

## 14. Personalização

- **Logo:** `public/assets/img/logo.png` (cabeçalho, login e manual), `app/views/logo-relatorio.png` (relatórios em PDF, com fundo branco) e os ícones do app em `public/assets/img/` (`icone-192.png`, `icone-512.png`, `icone-maskable-512.png`, `apple-touch-icon.png`, `icone.svg`). Substitua mantendo os nomes e tamanhos. O cabeçalho dos relatórios é desenhado em `App\Pdf::Header()`, em `app/src/Pdf.php`.
- **Cores:** variáveis CSS no início de `public/assets/css/app.css` (`--roxo`, `--verde`…) e `theme_color` em `public/manifest.webmanifest`.
- **Textos do aviso de privacidade:** pelo painel (Configurações).
- **Nova tela:** crie `public/assets/js/views/nome.js` exportando `default async function ({ el, params, query, ir })`, registre a rota em `ROTAS` e o item de menu em `NAV`, ambos em `app.js`.
- **Nova rota da API:** crie o método no controller e registre-o em `public/index.php`.

## 15. Bibliotecas de terceiros

| Biblioteca | Licença | Local |
|---|---|---|
| Leaflet 1.9.4 | BSD-2-Clause | `public/assets/vendor/leaflet/` |
| Chart.js 4 | MIT | `public/assets/vendor/chartjs/` |
| FPDF 1.9 | Livre (permissiva) | `app/vendor/fpdf/` |
| Dados do OpenStreetMap | ODbL (atribuição exibida nos mapas) | serviço externo |
