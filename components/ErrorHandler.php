<?php

declare(strict_types=1);

namespace app\components;

use Yii;
use yii\db\Exception as DbException;

/**
 * Troca erros crus do banco por mensagens nossas, claras para o usuário.
 * O erro técnico original continua indo para o log, com um código de referência.
 */
class ErrorHandler extends \yii\web\ErrorHandler
{
    protected function renderException($exception)
    {
        if ($exception instanceof DbException) {
            $exception = $this->traduzir($exception);
            $this->exception = $exception; // a página de erro lê daqui
        }
        parent::renderException($exception);
    }

    private function traduzir(DbException $e): DadosInvalidosException
    {
        $ref    = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $sqlstate = (string) ($e->errorInfo[0] ?? '');
        $codigo   = (int) ($e->errorInfo[1] ?? 0);
        Yii::error("[ref $ref] SQLSTATE $sqlstate/$codigo: " . $e->getMessage(), 'banco');

        if ($sqlstate === '22001' || $codigo === 1406) {
            return new DadosInvalidosException(
                'Algum texto está maior do que o permitido. Revise os campos e tente novamente.',
                'Texto muito longo', $e
            );
        }
        if ($sqlstate === '22003' || $codigo === 1264) {
            return new DadosInvalidosException(
                'Algum número está fora do limite permitido. Revise os valores e tente novamente.',
                'Número fora do limite', $e
            );
        }
        if ($codigo === 1366) {
            return new DadosInvalidosException(
                'Algum texto tem caracteres que não puderam ser gravados. Remova símbolos incomuns e tente novamente.',
                'Caractere inválido', $e
            );
        }
        if ($codigo === 1048) {
            return new DadosInvalidosException(
                'Falta preencher um campo obrigatório. Revise o formulário e tente novamente.',
                'Campo obrigatório', $e
            );
        }
        if ($codigo === 1062) {
            return new DadosInvalidosException(
                'Já existe um registro com esses dados.', 'Registro duplicado', $e
            );
        }
        if (in_array($codigo, [1451, 1452], true)) {
            return new DadosInvalidosException(
                'Este registro depende de outro que não existe ou foi removido. Volte e tente novamente.',
                'Registro relacionado inválido', $e
            );
        }
        return new DadosInvalidosException(
            "Não foi possível concluir agora. Tente novamente em instantes. Se persistir, informe o código $ref.",
            'Não foi possível concluir', $e, 500
        );
    }
}
