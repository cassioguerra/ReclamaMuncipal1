<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use yii\base\Model;
use app\components\Throttle;

/**
 * Troca de senha do usuário logado (exige a senha atual).
 */
class AlterarSenhaForm extends Model
{
    public $atual;
    public $nova;
    public $confirmar;

    private const MAX_FALHAS = 5;
    private const JANELA     = 900;

    public function rules(): array
    {
        return [
            [['atual', 'nova', 'confirmar'], 'filter', 'filter' => static fn($v) => is_scalar($v) ? (string) $v : '', 'skipOnEmpty' => false],
            [['atual', 'nova', 'confirmar'], 'required', 'message' => 'Este campo é obrigatório.'],
            ['nova', 'string', 'min' => 8, 'tooShort' => 'A nova senha deve ter ao menos 8 caracteres.'],
            ['nova', function ($attr) {
                if (strlen((string) $this->$attr) > 72) {
                    $this->addError($attr, 'A senha pode ter no máximo 72 bytes (evite muitos acentos).');
                }
            }],
            ['confirmar', 'compare', 'compareAttribute' => 'nova', 'message' => 'As senhas não coincidem.'],
            ['atual', 'validarAtual'],
            ['nova', 'compare', 'compareAttribute' => 'atual', 'operator' => '!=',
                'message' => 'A nova senha deve ser diferente da atual.'],
        ];
    }

    public function attributeLabels(): array
    {
        return ['atual' => 'Senha atual', 'nova' => 'Nova senha', 'confirmar' => 'Confirmar nova senha'];
    }

    private function chave(): string
    {
        return 'alterar_senha_' . (int) Yii::$app->user->id;
    }

    public function validarAtual($attribute): void
    {
        if ($this->hasErrors()) {
            return;
        }
        if (Throttle::bloqueado($this->chave(), self::MAX_FALHAS)) {
            $this->addError($attribute, 'Muitas tentativas. Aguarde 15 minutos e tente novamente.');
            return;
        }
        /** @var Cidadao $user */
        $user = Yii::$app->user->identity;
        if (!$user->validatePassword((string) $this->atual)) {
            Throttle::registrar($this->chave(), self::JANELA);
            $this->addError($attribute, 'Senha atual incorreta.');
        }
    }

    public function salvar(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        /** @var Cidadao $user */
        $user = Yii::$app->user->identity;
        $user->setPassword((string) $this->nova);
        $user->generateAuthKey(); // invalida "lembrar-me" de outros dispositivos
        if (!$user->save(false, ['senha_hash', 'auth_key', 'updated_at'])) {
            return false;
        }
        Throttle::limpar($this->chave());
        // Renova a sessão atual com a nova auth_key.
        Yii::$app->user->login($user, 0);
        return true;
    }
}
