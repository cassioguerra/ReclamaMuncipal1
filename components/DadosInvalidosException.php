<?php

declare(strict_types=1);

namespace app\components;

use yii\web\HttpException;

/**
 * Erro nosso, mostrado ao usuário com mensagem clara (nunca vem do banco).
 * HttpException é um UserException: a mensagem sempre chega à tela.
 * 422 para dado inválido; 500 quando o problema é do servidor.
 */
class DadosInvalidosException extends HttpException
{
    private string $titulo;

    public function __construct(string $mensagem, string $titulo = 'Dados inválidos', ?\Throwable $anterior = null, int $status = 422)
    {
        parent::__construct($status, $mensagem, 0, $anterior);
        $this->titulo = $titulo;
    }

    public function getName(): string
    {
        return $this->titulo;
    }
}
