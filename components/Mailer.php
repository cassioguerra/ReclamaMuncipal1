<?php

declare(strict_types=1);

namespace app\components;

use Yii;

/**
 * Envio de e-mail transacional pela API HTTP da Brevo (plano grátis: 300/dia).
 * Usa HTTPS (porta 443) porque o Render grátis bloqueia SMTP.
 *
 * Variáveis de ambiente: BREVO_API_KEY (segredo), MAIL_FROM (remetente verificado na Brevo) e APP_URL (endereço público do site).
 * Sem elas, nada é enviado (retorna false) e o motivo vai para o log.
 */
class Mailer
{
    public static function configurado(): bool
    {
        return (string) getenv('BREVO_API_KEY') !== '' && (string) getenv('MAIL_FROM') !== ''
            && (string) (Yii::$app->params['baseUrl'] ?? '') !== '';
    }

    public static function enviar(string $para, string $assunto, string $html, ?string $responderPara = null): bool
    {
        if (!self::configurado()) {
            Yii::warning('E-mail não enviado: BREVO_API_KEY/MAIL_FROM/APP_URL não configurados.', 'mailer');
            return false;
        }
        if (!function_exists('curl_init')) {
            Yii::error('E-mail não enviado: extensão curl ausente.', 'mailer');
            return false;
        }

        $payload = json_encode([
            'sender'      => ['name' => (string) (Yii::$app->params['senderName'] ?? 'ReclamaMunicipal'),
                              'email' => (string) getenv('MAIL_FROM')],
            'to'          => [['email' => $para]],
            'subject'     => $assunto,
            'htmlContent' => $html,
        ] + ($responderPara ? ['replyTo' => ['email' => $responderPara]] : []), JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . getenv('BREVO_API_KEY'),
            ],
        ]);
        $resp = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);

        if ($http >= 200 && $http < 300) {
            return true;
        }
        // Nunca registrar a chave nem o corpo do e-mail; só o status e a resposta da API.
        Yii::error("Falha ao enviar e-mail (HTTP $http): " . ($erro ?: substr((string) $resp, 0, 300)), 'mailer');
        return false;
    }
}
