<?php

namespace app\models;

use Yii;
use yii\base\Model;
use app\components\Throttle;

/**
 * LoginForm — formulário de autenticação do cidadão.
 *
 * @property-read Cidadao|null $user
 */
class LoginForm extends Model
{
    public $username;
    public $password;
    public $rememberMe = true;

    private $_user = false;

    public function rules()
    {
        return [
            [['username', 'password'], 'filter',
                'filter' => static fn($v) => is_scalar($v) ? (string) $v : '', 'skipOnEmpty' => false],
            [['username', 'password'], 'required',
                'message' => 'Este campo é obrigatório.'],
            ['rememberMe', 'filter', 'filter' => static fn($v) => is_scalar($v) ? $v : 0, 'skipOnEmpty' => false],
            ['rememberMe', 'boolean'],
            ['password',   'validatePassword'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'username'   => 'Usuário ou E-mail',
            'password'   => 'Senha',
            'rememberMe' => 'Lembrar-me',
        ];
    }

    /** Máximo de falhas por IP+usuário e por IP, dentro da janela. */
    private const MAX_POR_USUARIO = 5;
    private const MAX_POR_IP      = 60; // folgado: o IP pode ser compartilhado (proxy/CGNAT)
    private const JANELA          = 900; // 15 minutos

    private function chaveUsuario(): string
    {
        // Usuário e e-mail da mesma conta compartilham o contador (usa o id quando a conta existe).
        $user = $this->getUser();
        $quem = $user !== null ? 'id' . $user->id : mb_strtolower(trim((string) $this->username));
        return 'login_u_' . Throttle::ip() . '|' . $quem;
    }

    private function chaveIp(): string
    {
        return 'login_ip_' . Throttle::ip();
    }

    public function validatePassword($attribute, $params): void
    {
        if ($this->hasErrors()) {
            return;
        }
        if (Throttle::bloqueado($this->chaveUsuario(), self::MAX_POR_USUARIO)
            || Throttle::bloqueado($this->chaveIp(), self::MAX_POR_IP)) {
            $this->addError($attribute, 'Muitas tentativas. Aguarde 15 minutos e tente novamente.');
            return;
        }
        $user = $this->getUser();
        if (!$user || !$user->validatePassword((string) $this->password)) {
            Throttle::registrar($this->chaveUsuario(), self::JANELA);
            Throttle::registrar($this->chaveIp(), self::JANELA);
            $this->addError($attribute, 'Usuário ou senha incorretos.');
        }
    }

    public function login(): bool
    {
        if ($this->validate()) {
            Throttle::limpar($this->chaveUsuario());
            return Yii::$app->user->login(
                $this->getUser(),
                $this->rememberMe ? 3600 * 24 * 30 : 0
            );
        }
        return false;
    }

    public function getUser(): ?Cidadao
    {
        if ($this->_user === false) {
            $this->_user = Cidadao::findByUsername((string) $this->username);
        }
        return $this->_user;
    }
}
