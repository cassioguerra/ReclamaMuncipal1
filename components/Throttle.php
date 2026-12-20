<?php

declare(strict_types=1);

namespace app\components;

use Yii;

/**
 * Limitador simples de tentativas (janela fixa) usando o cache da aplicação.
 * Usado no login, cadastro, troca e recuperação de senha.
 */
class Throttle
{
    private static function chave(string $nome): string
    {
        return 'throttle_' . sha1($nome);
    }

    /** Quantidade de tentativas registradas na janela atual. */
    public static function contar(string $nome): int
    {
        $dados = Yii::$app->cache->get(self::chave($nome));
        return is_array($dados) ? (int) ($dados['n'] ?? 0) : 0;
    }

    /** True se já atingiu o limite de tentativas na janela. */
    public static function bloqueado(string $nome, int $max): bool
    {
        return self::contar($nome) >= $max;
    }

    /** Registra uma tentativa. A janela começa na primeira tentativa. */
    public static function registrar(string $nome, int $janelaSegundos): void
    {
        $k = self::chave($nome);
        $dados = Yii::$app->cache->get($k);
        if (!is_array($dados) || ($dados['fim'] ?? 0) <= time()) {
            $dados = ['n' => 0, 'fim' => time() + $janelaSegundos];
        }
        $dados['n']++;
        Yii::$app->cache->set($k, $dados, max(1, $dados['fim'] - time()));
    }

    public static function limpar(string $nome): void
    {
        Yii::$app->cache->delete(self::chave($nome));
    }

    /** IP do cliente (ver trustedHosts/ipHeaders em config/web.php). */
    public static function ip(): string
    {
        return (string) (Yii::$app->request->getUserIP() ?: 'desconhecido');
    }
}
