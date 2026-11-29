INSERT INTO temporadas (nome, sigla, dt_lancamento, tipo, ordem_cronologica) VALUES
('Iniciação', 'AOP', '2020', 'Principal', 3),
('Segredo na Floresta', 'OSNF', '2020', 'Principal', 16),
('Desconjuração', 'OPD', '2020', 'Principal', 20),
('Calamidade', 'OPC', '2021', 'Principal', 13),
('Segredo na Ilha', 'OSNI', '2022', 'Spin-off', 8),
('Sinais do Outro Lado', 'SDOL', '2022', 'Spin-off', 7),
('Quarentena', 'QRT', '2023', 'Spin-off', 2),
('Natal Macabro', 'NM', '2024', 'Spin-off', 3),
('Hexatombe', 'HEX', '2025', 'Spin-off', 10),
('A Vigília', 'AV', '2026', 'Spin-off', 3);


select * from temporadas;
desc temporadas;
USE ordem_paranormal_horas;

ALTER TABLE temporadas
ADD COLUMN tipo ENUM('Principal', 'Spin-off') NOT NULL DEFAULT 'Principal' AFTER sigla;

alter table temporadas
add column dt_lancamento varchar(4) not null after sigla;

SET FOREIGN_KEY_CHECKS = 1;

TRUNCATE TABLE participacoes;


USE ordem_paranormal_horas;

ALTER TABLE temporadas
CHANGE COLUMN ordem_cronologica max_episodios INT NOT NULL DEFAULT 1;

USE ordem_paranormal_horas;

ALTER TABLE participacoes
ADD COLUMN observacao VARCHAR(255) NULL AFTER minutos_participados;

USE ordem_paranormal_horas;

-- 1. Ajusta os personagens já cadastrados (1ª Temporada) para começarem como 'Vivo'
-- (O óbito passará a ser registrado no episódio/temporada exata em que ocorrer)
UPDATE personagens
SET status_vida = 'Vivo'
WHERE id > 0;

-- 2. Padroniza a facção por sessão e adiciona a condição de vida por sessão em 'participacoes'
ALTER TABLE participacoes
MODIFY COLUMN lado_na_sessao ENUM('Ordo Realitas', 'Escriptas', 'Neutro / Outros') NOT NULL DEFAULT 'Ordo Realitas',
ADD COLUMN status_na_sessao ENUM('Vivo', 'Morto', 'Desaparecido', 'Desconhecido') NOT NULL DEFAULT 'Vivo' AFTER lado_na_sessao;

USE ordem_paranormal_horas;

-- 1. Remove a coluna status_na_sessao da tabela participacoes (caso tenha sido criada no passo anterior)
ALTER TABLE participacoes
DROP COLUMN status_na_sessao;

-- 2. Cria a tabela de vínculo direto entre Personagem e Temporada (Facção + Condição na Temporada)
CREATE TABLE IF NOT EXISTS personagem_temporada (
    id INT AUTO_INCREMENT PRIMARY KEY,
    personagem_id INT NOT NULL,
    temporada_id INT NOT NULL,
    faccao_na_temporada ENUM('Ordo Realitas', 'Escriptas', 'Neutro / Outros') NOT NULL DEFAULT 'Ordo Realitas',
    status_na_temporada ENUM('Vivo', 'Morto', 'Desaparecido', 'Desconhecido') NOT NULL DEFAULT 'Vivo',
    CONSTRAINT fk_pt_personagem
        FOREIGN KEY (personagem_id) REFERENCES personagens(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_pt_temporada
        FOREIGN KEY (temporada_id) REFERENCES temporadas(id)
        ON DELETE CASCADE,
    UNIQUE KEY uq_personagem_temporada (personagem_id, temporada_id)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 0;

-- Mapeamento baseado na sua tabela atual:
-- #7 ELIZABETH WEBBER -> #1
-- #8 THIAGO FRITZ     -> #2
-- #6 DANIEL HARTMAN   -> #3
-- #5 ALEXSANDER KOTHE -> #4

UPDATE participacoes SET personagem_id = 1 WHERE personagem_id = 7;
UPDATE participacoes SET personagem_id = 2 WHERE personagem_id = 8;
UPDATE participacoes SET personagem_id = 3 WHERE personagem_id = 6;
UPDATE participacoes SET personagem_id = 4 WHERE personagem_id = 5;

UPDATE personagens SET id = 1 WHERE id = 7;
UPDATE personagens SET id = 2 WHERE id = 8;
UPDATE personagens SET id = 3 WHERE id = 6;
UPDATE personagens SET id = 4 WHERE id = 5;

-- Reativa a checagem de chaves estrangeiras
SET FOREIGN_KEY_CHECKS = 1;

-- 3. Ajusta o AUTO_INCREMENT para continuar corretamente a partir do 5
ALTER TABLE personagens AUTO_INCREMENT = 5;

-- 4. Atualiza o status de todos para 'Vivo' na tabela principal
UPDATE personagens
SET status_vida = 'Vivo'
WHERE id IN (1, 2, 3, 4);

-- 5. Popula automaticamente a tabela personagem_temporada para todas as temporadas
-- em que esses personagens já têm episódios registrados, todos como 'Vivo'
INSERT INTO personagem_temporada (personagem_id, temporada_id, faccao_na_temporada, status_na_temporada)
SELECT DISTINCT
    pa.personagem_id,
    e.temporada_id,
    p.faccao,
    'Vivo'
FROM participacoes pa
INNER JOIN episodios e ON e.id = pa.episodio_id
INNER JOIN personagens p ON p.id = pa.personagem_id
ON DUPLICATE KEY UPDATE
    faccao_na_temporada = VALUES(faccao_na_temporada),
    status_na_temporada = 'Vivo';
    
    
USE ordem_paranormal_horas;

-- 1. Adiciona o status individual por episódio na tabela participacoes
ALTER TABLE participacoes
ADD COLUMN status_na_sessao ENUM('Vivo', 'Morto', 'Desaparecido', 'Desconhecido') NOT NULL DEFAULT 'Vivo'
AFTER lado_na_sessao;

-- 2. Garante que todos comecem como 'Vivo' nos episódios anteriores
UPDATE participacoes SET status_na_sessao = 'Vivo';

-- 3. Para quem morreu na temporada, aplica 'Morto' APENAS no último episódio em que participou naquela temporada
UPDATE participacoes pa
INNER JOIN episodios e ON e.id = pa.episodio_id
INNER JOIN personagem_temporada pt
    ON pt.personagem_id = pa.personagem_id AND pt.temporada_id = e.temporada_id
INNER JOIN (
    SELECT pa2.personagem_id, e2.temporada_id, MAX(e2.numero) AS ultimo_ep
    FROM participacoes pa2
    INNER JOIN episodios e2 ON e2.id = pa2.episodio_id
    GROUP BY pa2.personagem_id, e2.temporada_id
) ult ON ult.personagem_id = pa.personagem_id
    AND ult.temporada_id = e.temporada_id
    AND ult.ultimo_ep = e.numero
SET pa.status_na_sessao = pt.status_na_temporada
WHERE pt.status_na_temporada <> 'Vivo';

USE ordem_paranormal_horas;

UPDATE participacoes SET status_na_sessao = 'Vivo';

UPDATE participacoes pa
INNER JOIN episodios e ON e.id = pa.episodio_id
INNER JOIN personagem_temporada pt
    ON pt.personagem_id = pa.personagem_id AND pt.temporada_id = e.temporada_id
INNER JOIN (
    SELECT pa2.personagem_id, e2.temporada_id, MAX(e2.numero) AS ultimo_ep
    FROM participacoes pa2
    INNER JOIN episodios e2 ON e2.id = pa2.episodio_id
    GROUP BY pa2.personagem_id, e2.temporada_id
) ult ON ult.personagem_id = pa.personagem_id
    AND ult.temporada_id = e.temporada_id
    AND ult.ultimo_ep = e.numero
SET pa.status_na_sessao = pt.status_na_temporada
WHERE pt.status_na_temporada <> 'Vivo';

USE ordem_paranormal_horas;

-- 1. Adiciona status_na_sessao caso ainda não exista
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'ordem_paranormal_horas'
      AND TABLE_NAME = 'participacoes'
      AND COLUMN_NAME = 'status_na_sessao'
);

SET @sql_add_col := IF(
    @col_exists = 0,
    "ALTER TABLE participacoes ADD COLUMN status_na_sessao ENUM('Vivo', 'Morto', 'Desaparecido', 'Desconhecido') NOT NULL DEFAULT 'Vivo' AFTER lado_na_sessao",
    "SELECT 'Coluna status_na_sessao já existe' AS info"
);
PREPARE stmt FROM @sql_add_col;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Restaura todos os episódios anteriores como 'Vivo'
UPDATE participacoes SET status_na_sessao = 'Vivo';

-- 3. Aplica o status final (ex: 'Morto') APENAS no último episódio em que o personagem participou naquela temporada
UPDATE participacoes pa
INNER JOIN episodios e ON e.id = pa.episodio_id
INNER JOIN personagem_temporada pt
    ON pt.personagem_id = pa.personagem_id AND pt.temporada_id = e.temporada_id
INNER JOIN (
    SELECT pa2.personagem_id, e2.temporada_id, MAX(e2.numero) AS ultimo_ep
    FROM participacoes pa2
    INNER JOIN episodios e2 ON e2.id = pa2.episodio_id
    GROUP BY pa2.personagem_id, e2.temporada_id
) ult ON ult.personagem_id = pa.personagem_id
    AND ult.temporada_id = e.temporada_id
    AND ult.ultimo_ep = e.numero
SET pa.status_na_sessao = pt.status_na_temporada
WHERE pt.status_na_temporada <> 'Vivo';

INSERT INTO personagens (nome, jogador, faccao, status_vida) VALUES
('Arthur Cervero', 'Guaxinim', 'Neutro / Outros', 'Vivo'),
('Cesar Oliveira Cohen', 'Calango', 'Ordo Realitas', 'Vivo'),
('Joui Jouki', 'Luba', 'Ordo Realitas', 'Vivo'),
('Cristopher Cohen', 'LJoga', 'Ordo Realitas', 'Vivo');

select * from episodios;

USE ordem_paranormal_horas;

SET @col_nome_temp := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'ordem_paranormal_horas'
      AND TABLE_NAME = 'personagem_temporada'
      AND COLUMN_NAME = 'nome_na_temporada'
);

SET @sql_add_nome_temp := IF(
    @col_nome_temp = 0,
    "ALTER TABLE personagem_temporada ADD COLUMN nome_na_temporada VARCHAR(120) NULL DEFAULT NULL AFTER temporada_id",
    "SELECT 'Coluna nome_na_temporada já existe' AS info"
);
PREPARE stmt FROM @sql_add_nome_temp;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;