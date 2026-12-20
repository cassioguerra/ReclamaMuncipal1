<?php

declare(strict_types=1);

namespace app\models;

use yii\base\Model;

/**
 * Nova senha definida a partir do link de recuperação enviado por e-mail.
 */
class RedefinirSenhaForm extends Model
{
    public $nova;
    public $confirmar;

    public function rules(): array
    {
        return [
            [['nova', 'confirmar'], 'filter', 'filter' => static fn($v) => is_scalar($v) ? (string) $v : '', 'skipOnEmpty' => false],
            [['nova', 'confirmar'], 'required', 'message' => 'Este campo é obrigatório.'],
            ['nova', 'string', 'min' => 8, 'tooShort' => 'A nova senha deve ter ao menos 8 caracteres.'],
            ['nova', function ($attr) {
                if (strlen((string) $this->$attr) > 72) {
                    $this->addError($attr, 'A senha pode ter no máximo 72 bytes (evite muitos acentos).');
                }
            }],
            ['confirmar', 'compare', 'compareAttribute' => 'nova', 'message' => 'As senhas não coincidem.'],
        ];
    }

    public function attributeLabels(): array
    {
        return ['nova' => 'Nova senha', 'confirmar' => 'Confirmar nova senha'];
    }
}
