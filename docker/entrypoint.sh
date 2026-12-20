#!/bin/sh
set -e
# Apache escuta na porta definida pela plataforma (PORT)
sed -i "s/Listen 80/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
# Variáveis de ambiente precisam chegar ao PHP do Apache
printf 'PassEnv DB_HOST DB_PORT DB_NAME DB_USERNAME DB_PASSWORD DB_SSL COOKIE_VALIDATION_KEY YII_DEBUG YII_ENV BREVO_API_KEY MAIL_FROM APP_URL\n' > /etc/apache2/conf-available/envvars-app.conf
a2enconf envvars-app >/dev/null
# Cria as tabelas na primeira execução (e define a senha do admin)
php /var/www/html/scripts/init_db.php || echo "AVISO: init_db falhou (verifique as variáveis DB_*)"
exec apache2-foreground
