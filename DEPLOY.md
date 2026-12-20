# Deploy beta — ReclamaMunicipal

## Requisitos
PHP 8.0+ (`pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `intl`), MySQL 5.7+/8, Composer 2, HTTPS.

## Variáveis de ambiente (obrigatórias em produção)
| Variável | Para quê |
|---|---|
| `COOKIE_VALIDATION_KEY` | String aleatória longa. Sem ela o site NÃO sobe em produção. Gere com `php -r "echo bin2hex(random_bytes(32));"` |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD` | Conexão MySQL |
| `YII_DEBUG` / `YII_ENV` | NÃO defina em produção (padrão: debug desligado, ambiente `prod`) |

Em hospedagem compartilhada sem variáveis de ambiente, use `SetEnv` no `.htaccess` do `web/` (ou o painel da hospedagem).

## Passo a passo
1. Enviar o código (git pull ou upload). Rodar `composer install --no-dev --optimize-autoloader`.
2. Criar o banco `reclamamunicipal` (utf8mb4) e rodar `sql/setup_mysql.sql`; depois as migrations `001` a `004` em ordem.
3. **Trocar a senha do admin imediatamente.** O seed cria `admin@reclamamunicipal.gov.br` com senha conhecida (está no repositório público).
   Gere um hash novo: `php -r "require 'vendor/autoload.php'; echo password_hash('NOVA_SENHA_FORTE', PASSWORD_BCRYPT);"`
   e atualize: `UPDATE cidadao SET senha_hash='<hash>' WHERE username='admin';`
4. Document Root apontando para `web/`. Permissão de escrita em `runtime/`, `web/assets/` e `web/uploads/`.
5. Ativar HTTPS.

## Checklist de teste beta
- [ ] Home abre com as estatísticas
- [ ] Cadastro de cidadão -> login -> cai no dashboard
- [ ] Acessar `/site/reclamar` deslogado -> pede login -> volta para `/site/reclamar`
- [ ] Registrar reclamação com foto; consultar pelo protocolo
- [ ] Login como admin (gestor) cai no painel de gestão; alterar status e ver histórico
- [ ] Cidadão comum recebe 403 em `/gestao/index`
- [ ] Blog: gestor cria post; visitante apenas lê
- [ ] Página de erro (URL inexistente) mostra a tela amigável

## Limitações conhecidas (avisar os testadores beta)
- "Esqueci minha senha" só funciona com e-mail configurado (veja "E-mail de recuperação de senha" abaixo).
- "Fale Conosco" mostra sucesso mas não grava nem envia a mensagem.
- Não há testes automatizados.

## E-mail de recuperação de senha (opcional, grátis)
O Render grátis bloqueia SMTP, então o envio usa a API HTTP da Brevo (plano grátis: 300 e-mails/dia).
1. Crie conta na Brevo, verifique um remetente (Senders) e gere uma chave de API (SMTP & API > API Keys).
2. No Render > Environment, defina:
   - `BREVO_API_KEY` = a chave de API (segredo)
   - `MAIL_FROM` = o e-mail remetente verificado na Brevo
   - `APP_URL` = endereço público do site, ex.: `https://reclamamunicipal.onrender.com` (sem barra no final)
3. Salve (o Render faz novo deploy). Sem as três variáveis, a tela "Esqueci minha senha" avisa que o recurso não está ativado.

## Limites de tentativas
Login: 5 falhas por IP+conta e 60 por IP a cada 15 min; cadastro: 30 envios/hora por IP; recuperação de senha: 15/hora por IP e 5/hora por e-mail. Os tetos por IP são folgados de propósito, porque o IP real depende do cabeçalho X-Forwarded-For do Render. Os contadores ficam em arquivo e zeram quando o serviço reinicia.
