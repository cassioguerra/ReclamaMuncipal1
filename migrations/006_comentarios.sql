-- Comentários nas reclamações (texto, "parece resolvido", moderação e denúncia).
-- O init_db.php cria estas tabelas sozinho se faltarem (CREATE TABLE IF NOT EXISTS). Este arquivo é só
-- documentação / uso manual; é seguro rodar mais de uma vez.
CREATE TABLE IF NOT EXISTS reclamacao_comentario (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    reclamacao_id    INT UNSIGNED  NOT NULL,
    cidadao_id       INT UNSIGNED  NOT NULL,
    texto            VARCHAR(500)  NOT NULL,
    parece_resolvido TINYINT(1)    NOT NULL DEFAULT 0,
    oculto           TINYINT(1)    NOT NULL DEFAULT 0,
    oculto_por       INT UNSIGNED  DEFAULT NULL,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_coment_rec     (reclamacao_id, oculto, id),
    KEY idx_coment_cidadao (cidadao_id),
    CONSTRAINT fk_coment_rec     FOREIGN KEY (reclamacao_id) REFERENCES reclamacao(id) ON DELETE CASCADE,
    CONSTRAINT fk_coment_cidadao FOREIGN KEY (cidadao_id)    REFERENCES cidadao(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comentario_denuncia (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    comentario_id INT UNSIGNED  NOT NULL,
    cidadao_id    INT UNSIGNED  NOT NULL,
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_denuncia_coment_cidadao (comentario_id, cidadao_id),
    KEY idx_denuncia_cidadao (cidadao_id),
    CONSTRAINT fk_denuncia_coment  FOREIGN KEY (comentario_id) REFERENCES reclamacao_comentario(id) ON DELETE CASCADE,
    CONSTRAINT fk_denuncia_cidadao FOREIGN KEY (cidadao_id)    REFERENCES cidadao(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
