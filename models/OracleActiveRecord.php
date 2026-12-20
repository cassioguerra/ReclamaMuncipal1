<?php

declare(strict_types=1);

namespace app\models;

use app\components\DadosInvalidosException;
use yii\db\ActiveRecord;

/**
 * Base dos models. Mantém o nome histórico.
 *
 * Rede de segurança: nenhum texto maior que a coluna chega ao banco.
 * - Na validação normal, vira erro de campo ("Título: máximo de 200 caracteres...").
 * - Em save(false) (sem validação), vira DadosInvalidosException, que o usuário
 *   vê com mensagem clara, em vez do erro cru do banco (SQLSTATE 22001).
 */
abstract class OracleActiveRecord extends ActiveRecord
{
    /**
     * Campos de texto acima do limite da coluna: [atributo => [limite, tamanho]].
     */
    public function camposAcimaDoLimite(): array
    {
        $excedidos = [];
        foreach (static::getTableSchema()->columns as $nome => $coluna) {
            // Só colunas de texto (DECIMAL também vem como string no Yii, mas o "size" dele é precisão).
            if (!in_array($coluna->type, ['string', 'char'], true) || !$coluna->size) {
                continue;
            }
            $valor = $this->$nome ?? null;
            if (!is_string($valor)) {
                continue;
            }
            $tamanho = mb_strlen($valor, 'UTF-8');
            if ($tamanho > (int) $coluna->size) {
                $excedidos[$nome] = [(int) $coluna->size, $tamanho];
            }
        }
        return $excedidos;
    }

    /**
     * Colunas inteiras com valor fora da faixa do tipo: [atributo => [min, max]].
     */
    public function camposForaDaFaixa(): array
    {
        $faixas = [
            'tinyint'  => [-128, 127, 0, 255],
            'smallint' => [-32768, 32767, 0, 65535],
            'integer'  => [-2147483648, 2147483647, 0, 4294967295],
        ];
        $fora = [];
        foreach (static::getTableSchema()->columns as $nome => $coluna) {
            if (!isset($faixas[$coluna->type])) {
                continue;
            }
            $valor = $this->$nome ?? null;
            if ($valor === null || $valor === '' || !is_numeric($valor)) {
                continue;
            }
            [$min, $max, $minU, $maxU] = $faixas[$coluna->type];
            if ($coluna->unsigned) {
                [$min, $max] = [$minU, $maxU];
            }
            if ($valor < $min || $valor > $max) {
                $fora[$nome] = [$min, $max];
            }
        }
        return $fora;
    }

    public function afterValidate(): void
    {
        parent::afterValidate();
        foreach ($this->camposAcimaDoLimite() as $nome => [$limite, $tamanho]) {
            if (!$this->hasErrors($nome)) {
                $this->addError($nome, $this->getAttributeLabel($nome) . " deve ter no máximo {$limite} caracteres (você digitou {$tamanho}).");
            }
        }
        foreach ($this->camposForaDaFaixa() as $nome => [$min, $max]) {
            if (!$this->hasErrors($nome)) {
                $this->addError($nome, $this->getAttributeLabel($nome) . " deve estar entre {$min} e {$max}.");
            }
        }
    }

    public function beforeSave($insert): bool
    {
        $fora = $this->camposForaDaFaixa();
        if ($fora) {
            $partes = [];
            foreach ($fora as $nome => [$min, $max]) {
                $partes[] = $this->getAttributeLabel($nome) . ': de ' . $min . ' a ' . $max;
            }
            throw new DadosInvalidosException(
                'Algum número está fora do permitido. ' . implode('; ', $partes) . '.',
                'Número fora do limite'
            );
        }
        $excedidos = $this->camposAcimaDoLimite();
        if ($excedidos) {
            $partes = [];
            foreach ($excedidos as $nome => [$limite, $tamanho]) {
                $partes[] = $this->getAttributeLabel($nome) . ': máximo de ' . $limite
                    . ' caracteres (você digitou ' . $tamanho . ')';
            }
            throw new DadosInvalidosException(
                'Algum texto está maior do que o permitido. ' . implode('; ', $partes) . '.',
                'Texto muito longo'
            );
        }
        return parent::beforeSave($insert);
    }
}
