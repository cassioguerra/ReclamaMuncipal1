-- Localização por CEP: cidade e UF na reclamação.
-- O init_db.php aplica estes passos sozinho (verificando antes se já existem). Este arquivo é só
-- documentação / uso manual: rodar duas vezes dá erro 1060 (coluna já existe). Reclamações antigas ficam com cep/cidade/uf nulos.
ALTER TABLE reclamacao ADD COLUMN cep    VARCHAR(8)   DEFAULT NULL AFTER descricao;
ALTER TABLE reclamacao ADD COLUMN cidade VARCHAR(100) DEFAULT NULL AFTER cep;
ALTER TABLE reclamacao ADD COLUMN uf     VARCHAR(2)   DEFAULT NULL AFTER cidade;
CREATE INDEX idx_reclamacao_cidade ON reclamacao (uf, cidade);
