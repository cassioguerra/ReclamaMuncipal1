<?php
/**
 * Inicializa o banco MySQL na primeira execução.
 * - Só roda se a tabela `cidadao` ainda não existir (nunca apaga dados existentes).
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

$existe = $pdo->query("SHOW TABLES LIKE 'cidadao'")->fetchColumn();
if ($existe) {
    echo "init_db: banco já inicializado, nada a fazer.\n";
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
