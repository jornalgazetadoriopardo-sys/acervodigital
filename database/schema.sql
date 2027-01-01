-- Acervo Digital — estrutura do banco (MySQL 5.7+ / MariaDB 10.3+)
-- Aplicada automaticamente pelo instalador; pode ser rodada de novo sem risco.

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  nome VARCHAR(120) NULL,
  papel VARCHAR(20) NOT NULL DEFAULT 'administrador',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  senha_hash VARCHAR(255) NOT NULL,
  ultimo_acesso_em DATETIME NULL,
  criado_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tentativas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_ip (ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS edicoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  data_publicacao DATE NOT NULL,
  numero INT UNSIGNED NULL,
  titulo VARCHAR(200) NULL,
  descricao VARCHAR(300) NULL,
  pagina_manchete SMALLINT UNSIGNED NULL,
  chamadas TEXT NULL,
  arquivo VARCHAR(120) NOT NULL,
  capa VARCHAR(120) NULL,
  paginas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  tamanho_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  tem_texto TINYINT(1) NOT NULL DEFAULT 0,
  publicada TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL,
  KEY idx_data (data_publicacao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Texto de cada página, usado pela busca.
CREATE TABLE IF NOT EXISTS edicao_paginas (
  edicao_id INT UNSIGNED NOT NULL,
  pagina SMALLINT UNSIGNED NOT NULL,
  texto MEDIUMTEXT NOT NULL,
  PRIMARY KEY (edicao_id, pagina),
  FULLTEXT KEY ft_texto (texto),
  CONSTRAINT fk_pag_edicao FOREIGN KEY (edicao_id) REFERENCES edicoes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leitores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  whatsapp VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(160) NULL,
  origem VARCHAR(40) NULL,
  bloqueado TINYINT(1) NOT NULL DEFAULT 0,
  consentiu_em DATETIME NOT NULL,
  criado_em DATETIME NOT NULL,
  ultimo_acesso_em DATETIME NULL,
  KEY idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um leitor pode entrar por mais de um aparelho; cada aparelho guarda um código.
CREATE TABLE IF NOT EXISTS leitor_dispositivos (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  leitor_id INT UNSIGNED NOT NULL,
  criado_em DATETIME NOT NULL,
  CONSTRAINT fk_disp_leitor FOREIGN KEY (leitor_id) REFERENCES leitores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada abertura de uma edição por um leitor.
CREATE TABLE IF NOT EXISTS sessoes_leitura (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  leitor_id INT UNSIGNED NULL,
  edicao_id INT UNSIGNED NOT NULL,
  origem VARCHAR(40) NULL,
  celular TINYINT(1) NOT NULL DEFAULT 0,
  dispositivo VARCHAR(20) NULL,
  sistema VARCHAR(20) NULL,
  navegador VARCHAR(30) NULL,
  iniciada_em DATETIME NOT NULL,
  ultima_atividade_em DATETIME NOT NULL,
  KEY idx_edicao (edicao_id, iniciada_em),
  KEY idx_leitor (leitor_id),
  CONSTRAINT fk_sess_edicao FOREIGN KEY (edicao_id) REFERENCES edicoes (id) ON DELETE CASCADE,
  CONSTRAINT fk_sess_leitor FOREIGN KEY (leitor_id) REFERENCES leitores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Segundos de leitura acumulados por página dentro de cada abertura.
CREATE TABLE IF NOT EXISTS leituras_pagina (
  sessao_id BIGINT UNSIGNED NOT NULL,
  pagina SMALLINT UNSIGNED NOT NULL,
  segundos INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (sessao_id, pagina),
  CONSTRAINT fk_leit_sessao FOREIGN KEY (sessao_id) REFERENCES sessoes_leitura (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS buscas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  termo VARCHAR(200) NOT NULL,
  leitor_id INT UNSIGNED NULL,
  resultados INT UNSIGNED NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL,
  KEY idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ajustes internos guardados no banco (por exemplo, as chaves dos avisos).
CREATE TABLE IF NOT EXISTS ajustes (
  chave VARCHAR(60) NOT NULL PRIMARY KEY,
  valor TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aparelhos que aceitaram receber avisos (notificações push).
CREATE TABLE IF NOT EXISTS push_inscricoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  leitor_id INT UNSIGNED NULL,
  endpoint TEXT NOT NULL,
  endpoint_hash CHAR(64) NOT NULL UNIQUE,
  p256dh VARCHAR(120) NOT NULL,
  auth VARCHAR(60) NOT NULL,
  dispositivo VARCHAR(20) NULL,
  sistema VARCHAR(20) NULL,
  navegador VARCHAR(30) NULL,
  instalado TINYINT(1) NOT NULL DEFAULT 0,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL,
  visto_em DATETIME NOT NULL,
  KEY idx_ativa (ativa),
  KEY idx_leitor (leitor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos enviados pelo painel.
CREATE TABLE IF NOT EXISTS notificacoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(80) NOT NULL,
  texto VARCHAR(240) NOT NULL,
  link VARCHAR(500) NOT NULL,
  edicao_id INT UNSIGNED NULL,
  autor VARCHAR(60) NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_edicao (edicao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um registro por aparelho em cada aviso: enviado, entregue (o aparelho mostrou) e aberto (o leitor tocou).
CREATE TABLE IF NOT EXISTS notificacao_envios (
  notificacao_id INT UNSIGNED NOT NULL,
  inscricao_id INT UNSIGNED NOT NULL,
  situacao VARCHAR(12) NOT NULL DEFAULT 'pendente',
  codigo SMALLINT UNSIGNED NULL,
  enviada_em DATETIME NULL,
  entregue_em DATETIME NULL,
  aberta_em DATETIME NULL,
  PRIMARY KEY (notificacao_id, inscricao_id),
  KEY idx_situacao (notificacao_id, situacao),
  CONSTRAINT fk_envio_notificacao FOREIGN KEY (notificacao_id) REFERENCES notificacoes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
