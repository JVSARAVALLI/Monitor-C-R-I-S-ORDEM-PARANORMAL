CREATE DATABASE IF NOT EXISTS ordem_paranormal_horas
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ordem_paranormal_horas;

-- 1. Tabela de Temporadas (atualizada com dt_lancamento, tipo e max_episodios)
CREATE TABLE IF NOT EXISTS temporadas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    sigla VARCHAR(20) NOT NULL,
    dt_lancamento VARCHAR(4) NOT NULL,
    tipo ENUM('Principal', 'Spin-off') NOT NULL DEFAULT 'Principal',
    max_episodios INT NOT NULL DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabela de Episódios
CREATE TABLE IF NOT EXISTS episodios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    temporada_id INT NOT NULL,
    numero INT NOT NULL,
    titulo VARCHAR(180) NOT NULL,
    duracao_minutos INT NOT NULL,
    data_exibicao DATE NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ep_temporada
        FOREIGN KEY (temporada_id) REFERENCES temporadas(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Tabela de Personagens
CREATE TABLE IF NOT EXISTS personagens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    jogador VARCHAR(100) NULL,
    faccao ENUM('Ordo Realitas', 'Escriptas', 'Neutro / Outros') NOT NULL DEFAULT 'Ordo Realitas',
    status_vida ENUM('Vivo', 'Morto', 'Desaparecido', 'Desconhecido') NOT NULL DEFAULT 'Vivo',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 4. Tabela Associativa: Participações em Episódios
CREATE TABLE IF NOT EXISTS participacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    personagem_id INT NOT NULL,
    episodio_id INT NOT NULL,
    lado_na_sessao VARCHAR(80) NOT NULL DEFAULT 'Ordo Realitas',
    minutos_participados INT NOT NULL,
    observacao VARCHAR(255) NULL,
    CONSTRAINT fk_part_personagem
        FOREIGN KEY (personagem_id) REFERENCES personagens(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_part_episodio
        FOREIGN KEY (episodio_id) REFERENCES episodios(id)
        ON DELETE CASCADE,
    UNIQUE KEY uq_personagem_episodio (personagem_id, episodio_id)
) ENGINE=InnoDB;