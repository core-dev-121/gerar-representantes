-- =============================================================================
-- Gerar in Vitro — Gestão de Representantes
-- Esquema do banco de dados (MySQL 5.7+ / MariaDB 10.3+), charset utf8mb4.
-- Executado automaticamente pelo instalador (public/instalar.php).
-- =============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS unidades (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome          VARCHAR(120) NOT NULL,
  cidade        VARCHAR(120) NULL,
  uf            CHAR(2) NULL,
  endereco      VARCHAR(255) NULL,
  ativo         TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Papéis: admin (tudo), gestor (dashboard/relatórios, opcionalmente limitado à
-- sua unidade), representante (app de campo), recepcao (só encaminhamentos).
CREATE TABLE IF NOT EXISTS usuarios (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome             VARCHAR(120) NOT NULL,
  email            VARCHAR(191) NOT NULL,
  senha_hash       VARCHAR(255) NOT NULL,
  papel            ENUM('admin','gestor','representante','recepcao') NOT NULL DEFAULT 'representante',
  unidade_id       INT UNSIGNED NULL,
  telefone         VARCHAR(30) NULL,
  ativo            TINYINT(1) NOT NULL DEFAULT 1,
  trocar_senha     TINYINT(1) NOT NULL DEFAULT 0,
  consentimento_em DATETIME NULL,          -- ciência do aviso de privacidade (LGPD)
  ultimo_login     DATETIME NULL,
  anonimizado_em   DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_papel (papel, ativo),
  CONSTRAINT fk_usuarios_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessoes (
  id            CHAR(64) NOT NULL,          -- sha256 do token do cookie
  usuario_id    INT UNSIGNED NOT NULL,
  csrf          CHAR(64) NOT NULL,
  ip            VARCHAR(45) NULL,
  user_agent    VARCHAR(255) NULL,
  expira_em     DATETIME NOT NULL,
  ultimo_uso    DATETIME NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sessoes_usuario (usuario_id),
  CONSTRAINT fk_sessoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tentativas (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip            VARCHAR(45) NOT NULL,
  email         VARCHAR(191) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tentativas_ip (ip, created_at),
  KEY idx_tentativas_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS especialidades (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome          VARCHAR(120) NOT NULL,
  ativo         TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_especialidades_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicos (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome             VARCHAR(150) NOT NULL,
  crm              VARCHAR(30) NULL,
  especialidade_id INT UNSIGNED NULL,
  clinica          VARCHAR(150) NULL,        -- consultório / clínica
  telefone         VARCHAR(30) NULL,
  whatsapp         TINYINT(1) NOT NULL DEFAULT 0,
  email            VARCHAR(191) NULL,
  endereco         VARCHAR(255) NULL,        -- logradouro e número
  bairro           VARCHAR(120) NULL,
  cidade           VARCHAR(120) NULL,
  uf               CHAR(2) NULL,
  cep              VARCHAR(10) NULL,
  lat              DECIMAL(10,7) NULL,       -- localização do consultório
  lng              DECIMAL(10,7) NULL,
  geo_fonte        ENUM('endereco','checkin','manual') NULL,
  status           ENUM('prospectado','negociacao','parceiro') NOT NULL DEFAULT 'prospectado',
  unidade_id       INT UNSIGNED NULL,
  representante_id INT UNSIGNED NULL,        -- representante responsável
  observacoes      TEXT NULL,
  retorno_em       DATE NULL,                -- precisa receber nova visita nesta data
  retorno_motivo   VARCHAR(160) NULL,
  criado_por       INT UNSIGNED NULL,
  ativo            TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_medicos_status (status, ativo),
  KEY idx_medicos_cidade (cidade),
  KEY idx_medicos_rep (representante_id),
  KEY idx_medicos_nome (nome),
  KEY idx_medicos_retorno (retorno_em),
  CONSTRAINT fk_medicos_esp FOREIGN KEY (especialidade_id) REFERENCES especialidades (id) ON DELETE SET NULL,
  CONSTRAINT fk_medicos_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id) ON DELETE SET NULL,
  CONSTRAINT fk_medicos_rep FOREIGN KEY (representante_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Histórico de classificação: permite calcular a taxa de conversão em qualquer data.
CREATE TABLE IF NOT EXISTS medico_status_hist (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  medico_id       INT UNSIGNED NOT NULL,
  status_anterior ENUM('prospectado','negociacao','parceiro') NULL,
  status_novo     ENUM('prospectado','negociacao','parceiro') NOT NULL,
  usuario_id      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_hist_medico (medico_id, created_at),
  KEY idx_hist_novo (status_novo, created_at),
  CONSTRAINT fk_hist_medico FOREIGN KEY (medico_id) REFERENCES medicos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Visitas com check-in/check-out por GPS.
-- alertas: lista separada por vírgula (gps_impreciso, fora_raio, deslocamento_impossivel,
-- coord_definida_checkin, coord_ajustada, horario_ajustado, envio_tardio, sobreposicao, checkout_fora_raio)
CREATE TABLE IF NOT EXISTS visitas (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid                 CHAR(36) NOT NULL,     -- gerado no celular (permite envio offline sem duplicar)
  representante_id     INT UNSIGNED NOT NULL,
  medico_id            INT UNSIGNED NOT NULL,
  unidade_id           INT UNSIGNED NULL,
  status               ENUM('em_andamento','concluida','cancelada') NOT NULL DEFAULT 'em_andamento',
  checkin_em           DATETIME NOT NULL,
  checkin_lat          DECIMAL(10,7) NOT NULL,
  checkin_lng          DECIMAL(10,7) NOT NULL,
  checkin_precisao     SMALLINT UNSIGNED NULL,   -- metros
  checkin_distancia    INT UNSIGNED NULL,        -- metros até o consultório
  checkout_em          DATETIME NULL,
  checkout_lat         DECIMAL(10,7) NULL,
  checkout_lng         DECIMAL(10,7) NULL,
  checkout_precisao    SMALLINT UNSIGNED NULL,
  checkout_distancia   INT UNSIGNED NULL,
  duracao_min          SMALLINT UNSIGNED NULL,
  observacoes          TEXT NULL,
  -- trecho percorrido desde a visita anterior do mesmo dia
  trecho_km            DECIMAL(8,2) NULL,
  trecho_min           SMALLINT UNSIGNED NULL,   -- tempo real entre o check-out anterior e este check-in
  trecho_origem_lat    DECIMAL(10,7) NULL,
  trecho_origem_lng    DECIMAL(10,7) NULL,
  trecho_geometria     TEXT NULL,                -- polyline codificada (precisão 5)
  trecho_fonte         VARCHAR(10) NULL,         -- osrm | ors | linha
  alertas              VARCHAR(255) NULL,
  alerta_revisado_por  INT UNSIGNED NULL,
  alerta_revisado_em   DATETIME NULL,
  recebido_em          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_visitas_uuid (uuid),
  KEY idx_visitas_rep_data (representante_id, checkin_em),
  KEY idx_visitas_data (checkin_em),
  KEY idx_visitas_medico (medico_id, checkin_em),
  CONSTRAINT fk_visitas_rep FOREIGN KEY (representante_id) REFERENCES usuarios (id),
  CONSTRAINT fk_visitas_medico FOREIGN KEY (medico_id) REFERENCES medicos (id),
  CONSTRAINT fk_visitas_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Encaminhamentos de pacientes registrados pela recepção.
-- LGPD: não armazenar nome nem dados de saúde do paciente; apenas um código interno opcional.
CREATE TABLE IF NOT EXISTS encaminhamentos (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  medico_id        INT UNSIGNED NOT NULL,
  unidade_id       INT UNSIGNED NULL,
  data             DATE NOT NULL,
  paciente_ref     VARCHAR(40) NULL,
  observacao       VARCHAR(255) NULL,
  registrado_por   INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_enc_medico (medico_id, data),
  KEY idx_enc_data (data),
  CONSTRAINT fk_enc_medico FOREIGN KEY (medico_id) REFERENCES medicos (id),
  CONSTRAINT fk_enc_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Metas mensais por representante.
CREATE TABLE IF NOT EXISTS metas (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  representante_id     INT UNSIGNED NOT NULL,
  ano_mes              CHAR(7) NOT NULL,          -- AAAA-MM
  visitas              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  novos_medicos        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  novos_parceiros      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  encaminhamentos      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_metas (representante_id, ano_mes),
  CONSTRAINT fk_metas_rep FOREIGN KEY (representante_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Roteiro planejado (Próximas visitas da rota).
CREATE TABLE IF NOT EXISTS roteiro (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  representante_id INT UNSIGNED NOT NULL,
  medico_id        INT UNSIGNED NOT NULL,
  data             DATE NOT NULL,
  ordem            SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roteiro (representante_id, data, medico_id),
  CONSTRAINT fk_roteiro_rep FOREIGN KEY (representante_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_roteiro_medico FOREIGN KEY (medico_id) REFERENCES medicos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS configuracoes (
  chave         VARCHAR(60) NOT NULL,
  valor         TEXT NULL,
  updated_at    DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trilha de auditoria (LGPD: quem acessou/alterou o quê).
CREATE TABLE IF NOT EXISTS auditoria (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id    INT UNSIGNED NULL,
  acao          VARCHAR(60) NOT NULL,
  entidade      VARCHAR(40) NULL,
  entidade_id   INT UNSIGNED NULL,
  detalhes      TEXT NULL,
  ip            VARCHAR(45) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_auditoria_data (created_at),
  KEY idx_auditoria_usuario (usuario_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache de rotas/geocodificação (evita consultas repetidas aos serviços gratuitos de mapas).
CREATE TABLE IF NOT EXISTS geo_cache (
  chave         CHAR(40) NOT NULL,
  valor         TEXT NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO especialidades (nome) VALUES
 ('Ginecologia'),('Obstetrícia'),('Ginecologia e Obstetrícia'),('Urologia'),('Andrologia'),
 ('Endocrinologia'),('Reprodução Humana'),('Mastologia'),('Clínica Médica'),('Genética Médica'),
 ('Oncologia'),('Psicologia'),('Nutrição'),('Outra');
