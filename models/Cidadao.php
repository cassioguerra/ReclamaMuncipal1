<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use app\models\OracleActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;
use yii\web\IdentityInterface;

/**
 * Model ActiveRecord para a tabela CIDADAO.
 *
 * @property int    $id
 * @property string $username
 * @property string $email
 * @property string $nome_completo
 * @property string $telefone
 * @property string $senha_hash
 * @property string $auth_key
 * @property string $access_token
 * @property int    $ativo
 * @property string $created_at
 * @property string $updated_at
 */
class Cidadao extends OracleActiveRecord implements IdentityInterface
{
    /** Senha em texto plano — apenas durante cadastro/alteração (não persistida) */
    // Sem tipo declarado de propósito: um array vindo do POST não pode causar TypeError (500);
    // a regra 'filter' converte para string antes da validação.
    public $senha = null;
    public $senha_confirmar = null;

    public static function tableName(): string
    {
        return 'cidadao';
    }

    public function behaviors(): array
    {
        return [
            [
                'class'             => TimestampBehavior::class,
                'createdAtAttribute' => 'created_at',
                'updatedAtAttribute' => 'updated_at',
                'value'             => new Expression('NOW()'),
            ],
        ];
    }

    /**
     * Valores não-texto vindos do POST (ex.: username[]=x) viram vazio já no carregamento,
     * para o formulário poder ser reexibido sem erro.
     */
    public function load($data, $formName = null): bool
    {
        $ok = parent::load($data, $formName);
        foreach (['username', 'email', 'nome_completo', 'telefone', 'senha', 'senha_confirmar'] as $campo) {
            if (!is_scalar($this->$campo) && $this->$campo !== null) {
                $this->$campo = '';
            }
        }
        return $ok;
    }

    public function rules(): array
    {
        return [
            // Entradas devem ser texto: arrays vindos do POST viram string vazia (e falham na validação).
            [['username', 'email', 'nome_completo', 'telefone', 'senha', 'senha_confirmar'], 'filter',
                'filter' => static fn($v) => is_scalar($v) ? (string) $v : '', 'skipOnEmpty' => false],
            [['username', 'email', 'nome_completo'], 'required'],
            ['email',        'email'],
            ['email',        'string', 'max' => 150],
            ['username',     'string', 'min' => 3, 'max' => 50],
            ['username',     'match', 'pattern' => '/^[a-zA-Z0-9._-]+$/'],
            ['nome_completo','string', 'max' => 200],
            ['telefone',     'filter', 'filter' => 'trim'],
            ['telefone',     'validarTelefone'],
            ['permissao',    'integer'],
            ['permissao',    'default', 'value' => 1],
            ['permissao',    'in', 'range' => [1, 2]],
            ['ativo',        'integer'],
            ['ativo',        'default', 'value' => 1],
            ['email',        'unique', 'message' => 'Este e-mail já está em uso.'],
            ['username',     'unique', 'message' => 'Este nome de usuário já está em uso.'],
            // Cenário de cadastro — senha obrigatória
            ['senha',          'required', 'on' => 'cadastro'],
            ['senha',          'string',   'min' => 8, 'on' => 'cadastro'],
            ['senha',          function ($attr) {
                if (strlen((string) $this->$attr) > 72) {
                    $this->addError($attr, 'A senha pode ter no máximo 72 bytes (evite muitos acentos).');
                }
            }, 'on' => 'cadastro'],
            ['senha_confirmar','required', 'on' => 'cadastro'],
            ['senha_confirmar','compare',  'compareAttribute' => 'senha',
                               'message' => 'As senhas não coincidem.', 'on' => 'cadastro'],        ];
    }

    /**
     * Telefone brasileiro: 10 ou 11 dígitos (DDD + número), com +55 opcional.
     * Rejeita o excesso de dígitos e grava no formato (81) 91234-5678.
     */
    public function validarTelefone($attribute, $params = null): void
    {
        $valor = (string) $this->$attribute;
        if ($valor === '') {
            return;
        }
        if (!preg_match('/^[\d\s().+-]+$/', $valor)) {
            $this->addError($attribute, 'Telefone inválido: use só números, com DDD.');
            return;
        }
        $d = preg_replace('/\D/', '', $valor);
        if (in_array(strlen($d), [12, 13], true) && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }
        $ok = in_array(strlen($d), [10, 11], true)
            && $d[0] !== '0'
            && (strlen($d) === 10 || $d[2] === '9');
        if (!$ok) {
            $this->addError($attribute, 'Telefone inválido: informe DDD + número (10 ou 11 dígitos).');
            return;
        }
        $this->$attribute = strlen($d) === 11
            ? sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7))
            : sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $scenarios['cadastro'] = ['username', 'email', 'nome_completo', 'telefone',
                                  'senha', 'senha_confirmar'];
        return $scenarios;
    }

    public function attributeLabels(): array
    {
        return [
            'id'            => 'ID',
            'username'      => 'Usuário',
            'email'         => 'E-mail',
            'nome_completo' => 'Nome Completo',
            'telefone'      => 'Telefone',
            'permissao'     => 'Permissão',
            'ativo'         => 'Ativo',
            'created_at'    => 'Cadastrado em',
            'updated_at'    => 'Atualizado em',
        ];
    }

    /** Verifica se o cidadão tem permissão de gestor (defensivo: retorna false se a coluna não existir no banco) */
    public function isGestor(): bool
    {
        if (!in_array('permissao', $this->attributes(), true)) {
            return false;
        }
        return (int) $this->getAttribute('permissao') === 2;
    }

    // -- IdentityInterface ------------------------------------------

    public static function findIdentity($id): ?self
    {
        return static::findOne(['id' => $id, 'ativo' => 1]);
    }

    public static function findIdentityByAccessToken($token, $type = null): ?self
    {
        return static::findOne(['access_token' => $token, 'ativo' => 1]);
    }

    /**
     * Localiza cidadão por username ou e-mail (case-insensitive).
     */
    public static function findByUsername(string $username): ?self
    {
        return static::find()
            ->where(['ativo' => 1])
            ->andWhere(['or',
                ['username' => $username],
                ['email'    => $username],
            ])
            ->one();
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getAuthKey(): string
    {
        return (string) $this->auth_key;
    }

    public function validateAuthKey($authKey): bool
    {
        return $this->auth_key === $authKey;
    }

    // -- Senha ------------------------------------------------------

    public function validatePassword(string $password): bool
    {
        return Yii::$app->security->validatePassword($password, $this->senha_hash);
    }

    public function setPassword(string $password): void
    {
        $this->senha_hash = Yii::$app->security->generatePasswordHash($password);
    }

    public function generateAuthKey(): void
    {
        $this->auth_key = Yii::$app->security->generateRandomString();
    }

    // -- Recuperação de senha (token sem estado) ----------------------
    // Token = id.expiração.assinatura. A assinatura (HMAC) inclui o hash da senha atual,
    // então o link vale uma única vez: ao trocar a senha, o token antigo deixa de valer.

    private static function assinarToken(int $id, int $exp, string $senhaHash, string $email): string
    {
        $chave = (string) Yii::$app->request->cookieValidationKey;
        return hash_hmac('sha256', 'reset|' . $id . '.' . $exp . '|' . $senhaHash . '|' . $email, $chave);
    }

    public function gerarTokenReset(): string
    {
        $exp = time() + (int) (Yii::$app->params['resetTokenTtl'] ?? 3600);
        return $this->id . '.' . $exp . '.' . self::assinarToken((int) $this->id, $exp, (string) $this->senha_hash, (string) $this->email);
    }

    public static function findByTokenReset(string $token): ?self
    {
        $partes = explode('.', $token);
        if (count($partes) !== 3 || !ctype_digit($partes[0]) || !ctype_digit($partes[1])) {
            return null;
        }
        [$id, $exp, $sig] = $partes;
        if ((int) $exp < time()) {
            return null;
        }
        $user = static::findIdentity((int) $id);
        if ($user === null) {
            return null;
        }
        $esperado = self::assinarToken((int) $user->id, (int) $exp, (string) $user->senha_hash, (string) $user->email);
        return hash_equals($esperado, $sig) ? $user : null;
    }

    // -- Relações ---------------------------------------------------

    public function getReclamacoes()
    {
        return $this->hasMany(Reclamacao::class, ['cidadao_id' => 'id'])
                    ->orderBy(['created_at' => SORT_DESC]);
    }
}
