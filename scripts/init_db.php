<?php
/**
 * Inicializa o banco MySQL e aplica migrações aditivas a cada start.
 * - Cria as tabelas só se `cidadao` ainda não existir; depois só roda migrações que ACRESCENTAM (nunca apaga dados).
 * - Se ADMIN_PASSWORD estiver definida, troca a senha do admin padrão por ela.
 */
$host = getenv('DB_HOST') ?: 'localhost';
$port = getenv('DB_PORT') ?: '3306';
$name = getenv('DB_NAME') ?: 'reclamamunicipal';
$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
if (getenv('DB_SSL')) {
    $opts[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
    $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
}
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
    getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', $opts);

/**
 * Migrações idempotentes para bancos já existentes (só acrescentam; nunca apagam dados).
 * Cada passo só roda se ainda não foi aplicado.
 */
function migrar(PDO $pdo, string $banco): void
{
    $temColuna = function (string $tabela, string $coluna) use ($pdo, $banco): bool {
        $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?');
        $q->execute([$banco, $tabela, $coluna]);
        return (int) $q->fetchColumn() > 0;
    };
    $temIndice = function (string $tabela, string $indice) use ($pdo, $banco): bool {
        $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?');
        $q->execute([$banco, $tabela, $indice]);
        return (int) $q->fetchColumn() > 0;
    };

    // 005: localização por CEP (um ALTER por coluna: compatível com TiDB)
    // Erros 1060/1061 (já existe) = outra instância aplicou ao mesmo tempo: segue sem falhar.
    $executa = function (string $sql, string $descricao) use ($pdo): void {
        try {
            $pdo->exec($sql);
            echo "init_db: $descricao.\n";
        } catch (PDOException $e) {
            $codigo = (int) ($e->errorInfo[1] ?? 0);
            if ($codigo === 1060 || $codigo === 1061) {
                echo "init_db: $descricao (já existia).\n";
                return;
            }
            fwrite(STDERR, "init_db: FALHA em '$descricao': " . $e->getMessage() . "\n");
        }
    };
    foreach (['cep' => 'VARCHAR(8)', 'cidade' => 'VARCHAR(100)', 'uf' => 'VARCHAR(2)'] as $col => $tipo) {
        if (!$temColuna('reclamacao', $col)) {
            $executa("ALTER TABLE reclamacao ADD COLUMN $col $tipo DEFAULT NULL", "coluna reclamacao.$col criada");
        }
    }
    if (!$temIndice('reclamacao', 'idx_reclamacao_cidade')) {
        $executa('CREATE INDEX idx_reclamacao_cidade ON reclamacao (uf, cidade)', 'índice idx_reclamacao_cidade criado');
    }

    // 006: comentários (cada tabela em um passo próprio; falha em uma não derruba o start nem a outra)
    $ddl = [
        'reclamacao_comentario' => 'CREATE TABLE IF NOT EXISTS reclamacao_comentario (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            reclamacao_id INT UNSIGNED NOT NULL,
            cidadao_id INT UNSIGNED NOT NULL,
            texto VARCHAR(500) NOT NULL,
            parece_resolvido TINYINT(1) NOT NULL DEFAULT 0,
            oculto TINYINT(1) NOT NULL DEFAULT 0,
            oculto_por INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_coment_rec (reclamacao_id, oculto, id),
            KEY idx_coment_cidadao (cidadao_id),
            CONSTRAINT fk_coment_rec FOREIGN KEY (reclamacao_id) REFERENCES reclamacao(id) ON DELETE CASCADE,
            CONSTRAINT fk_coment_cidadao FOREIGN KEY (cidadao_id) REFERENCES cidadao(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'comentario_denuncia' => 'CREATE TABLE IF NOT EXISTS comentario_denuncia (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            comentario_id INT UNSIGNED NOT NULL,
            cidadao_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_denuncia_coment_cidadao (comentario_id, cidadao_id),
            KEY idx_denuncia_cidadao (cidadao_id),
            CONSTRAINT fk_denuncia_coment FOREIGN KEY (comentario_id) REFERENCES reclamacao_comentario(id) ON DELETE CASCADE,
            CONSTRAINT fk_denuncia_cidadao FOREIGN KEY (cidadao_id) REFERENCES cidadao(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];
    foreach ($ddl as $tabela => $sql) {
        try {
            $existe = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '$tabela'")->fetchColumn();
            if (!$existe) {
                $pdo->exec($sql);
                echo "init_db: tabela $tabela criada.\n";
            }
        } catch (Throwable $e) {
            fwrite(STDERR, "init_db: FALHA em '$tabela': " . $e->getMessage() . "\n");
        }
    }
}

$existe = $pdo->query("SHOW TABLES LIKE 'cidadao'")->fetchColumn();
if ($existe) {
    try {
        migrar($pdo, $name);
    } catch (Throwable $e) {
        fwrite(STDERR, 'init_db: migração falhou: ' . $e->getMessage() . "\n");
    }
    echo "init_db: banco já inicializado; migrações em dia.\n";
    exit(0);
}

echo "init_db: criando tabelas...\n";
$stmt = $pdo->query(file_get_contents(__DIR__ . '/../sql/setup_mysql.sql'));
do { } while ($stmt->nextRowset()); // propaga erros de cada comando
echo "init_db: tabelas criadas.\n";

$senha = getenv('ADMIN_PASSWORD');
if ($senha) {
    $up = $pdo->prepare("UPDATE cidadao SET senha_hash = ? WHERE username = 'admin'");
    $up->execute([password_hash($senha, PASSWORD_BCRYPT)]);
    echo "init_db: senha do admin definida via ADMIN_PASSWORD.\n";
} else {
    echo "AVISO: ADMIN_PASSWORD não definida; admin usa a senha padrão do seed. Troque já!\n";
}
