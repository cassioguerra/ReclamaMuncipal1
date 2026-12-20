<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use app\models\OracleActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Model para a tabela RECLAMACAO.
 *
 * @property int    $id
 * @property string $protocolo
 * @property int    $cidadao_id
 * @property int    $categoria_id
 * @property string $titulo
 * @property string $descricao
 * @property string $cep
 * @property string $cidade
 * @property string $uf
 * @property string $endereco
 * @property string $bairro
 * @property string $urgencia
 * @property string $status_rec
 * @property string $created_at
 * @property string $updated_at
 * @property float|null $valor_gasto
 *
 * @property Cidadao              $cidadao
 * @property Categoria            $categoria
 * @property ReclamacaoFoto[]     $fotos
 * @property ReclamacaoHistorico[] $historico
 */
class Reclamacao extends OracleActiveRecord
{
    public const URGENCIA_BAIXA  = 'baixa';
    public const URGENCIA_MEDIA  = 'media';
    public const URGENCIA_ALTA   = 'alta';

    public const STATUS_PENDENTE  = 'pendente';
    public const STATUS_ANDAMENTO = 'andamento';
    public const STATUS_RESOLVIDA = 'resolvida';
    public const STATUS_ARQUIVADA = 'arquivada';

    /** Siglas das 27 unidades da federação. */
    public const UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];

    public static function tableName(): string
    {
        return 'reclamacao';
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

    public function rules(): array
    {
        return [
            [['cidadao_id', 'categoria_id', 'titulo', 'descricao'], 'required'],
            // Localização: CEP (só dígitos, 8), cidade e UF obrigatórios em reclamações novas.
            [['cep', 'cidade', 'uf'], 'filter', 'filter' => static fn($v) => is_scalar($v) ? trim((string) $v) : '', 'skipOnEmpty' => false],
            ['cep', 'filter', 'filter' => static fn($v) => preg_replace('/[\s.\-]/', '', (string) $v), 'skipOnEmpty' => false],
            ['uf',  'filter', 'filter' => static fn($v) => strtoupper((string) $v), 'skipOnEmpty' => false],
            [['cep', 'cidade', 'uf'], 'required', 'message' => 'Informe {attribute}.'],
            ['cep',    'match', 'pattern' => '/^\d{8}$/', 'message' => 'CEP deve ter 8 números.'],
            ['uf',     'in', 'range' => self::UFS, 'message' => 'UF inválida.'],
            ['cidade', 'string', 'min' => 2, 'max' => 100],
            ['cidade', 'match', 'pattern' => '/^[^\x00-\x1F<>]+$/u', 'message' => 'Cidade contém caracteres inválidos.'],
            ['titulo',    'string', 'max' => 200],
            ['descricao', 'string', 'max' => 2000],
            ['endereco',  'string', 'max' => 300],
            ['bairro',    'string', 'max' => 100],
            [['cidadao_id', 'categoria_id'], 'integer'],
            ['urgencia',  'in', 'range' => [self::URGENCIA_BAIXA, self::URGENCIA_MEDIA, self::URGENCIA_ALTA]],
            ['urgencia',  'default', 'value' => self::URGENCIA_BAIXA],
            ['status_rec','in', 'range' => [self::STATUS_PENDENTE, self::STATUS_ANDAMENTO, self::STATUS_RESOLVIDA, self::STATUS_ARQUIVADA]],
            ['status_rec','default', 'value' => self::STATUS_PENDENTE],
            ['valor_gasto', 'number', 'min' => 0, 'max' => 99999999.99],
            ['valor_gasto', 'default', 'value' => null],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id'           => 'ID',
            'protocolo'    => 'Protocolo',
            'cidadao_id'   => 'Cidadão',
            'categoria_id' => 'Categoria',
            'titulo'       => 'Título',
            'descricao'    => 'Descrição',
            'endereco'     => 'Endereço',
            'bairro'       => 'Bairro',
            'cep'          => 'CEP',
            'cidade'       => 'Cidade',
            'uf'           => 'UF',
            'urgencia'     => 'Urgência',
            'status_rec'   => 'Status',
            'created_at'   => 'Registrado em',
            'updated_at'   => 'Atualizado em',
            'valor_gasto'  => 'Valor Gasto (R$)',
        ];
    }

    // -- Auxiliares de label ----------------------------------------

    public static function urgenciaLabels(): array
    {
        return [
            self::URGENCIA_BAIXA => 'Baixa',
            self::URGENCIA_MEDIA => 'Média',
            self::URGENCIA_ALTA  => 'Alta',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDENTE  => 'Pendente',
            self::STATUS_ANDAMENTO => 'Em Andamento',
            self::STATUS_RESOLVIDA => 'Resolvida',
            self::STATUS_ARQUIVADA => 'Arquivada',
        ];
    }

    public function getUrgenciaLabel(): string
    {
        return self::urgenciaLabels()[$this->urgencia] ?? $this->urgencia;
    }

    public function getStatusLabel(): string
    {
        return self::statusLabels()[$this->status_rec] ?? $this->status_rec;
    }

    /** "Cidade/UF" para listagens (vazio em reclamações antigas, sem localização). */
    public function getCidadeUf(): string
    {
        if (!$this->hasAttribute('cidade')) {
            return '';
        }
        return $this->cidade ? ($this->cidade . ($this->uf ? '/' . $this->uf : '')) : '';
    }

    /** CEP formatado 00000-000. */
    public function getCepFormatado(): string
    {
        $c = $this->hasAttribute('cep') ? (string) $this->cep : '';
        return strlen($c) === 8 ? substr($c, 0, 5) . '-' . substr($c, 5) : $c;
    }

    // -- Relações ---------------------------------------------------

    public function getCidadao()
    {
        return $this->hasOne(Cidadao::class, ['id' => 'cidadao_id']);
    }

    public function getCategoria()
    {
        return $this->hasOne(Categoria::class, ['id' => 'categoria_id']);
    }

    public function getFotos()
    {
        return $this->hasMany(ReclamacaoFoto::class, ['reclamacao_id' => 'id']);
    }

    public function getHistorico()
    {
        return $this->hasMany(ReclamacaoHistorico::class, ['reclamacao_id' => 'id'])
                    ->orderBy(['created_at' => SORT_DESC]);
    }

    public function getEvidencias()
    {
        return $this->hasMany(ReclamacaoEvidencia::class, ['reclamacao_id' => 'id'])
                    ->orderBy(['created_at' => SORT_ASC]);
    }

    /** Data/hora da última edição pelo autor (do histórico), ou null se nunca foi editada. */
    public function getEditadaEm(): ?string
    {
        foreach ($this->historico as $h) { // já vem do mais recente para o mais antigo
            if ($h->isEdicaoAutor()) {
                return (string) $h->created_at;
            }
        }
        return null;
    }

    // -- Geração de protocolo (substituiu trigger Oracle) -----------

    public function beforeSave($insert): bool
    {
        if ($insert && empty($this->protocolo)) {
            // Valor temporário único (máx. 20 caracteres, tamanho da coluna) — será
            // substituído em afterSave com o ID real. 'T' + 18 hex = 19 caracteres.
            $this->protocolo = 'T' . bin2hex(random_bytes(9));
        }
        return parent::beforeSave($insert);
    }

    public function afterSave($insert, $changedAttributes): void
    {
        parent::afterSave($insert, $changedAttributes);
        if ($insert && preg_match('/^T[0-9a-f]{18}$/', (string) $this->protocolo) === 1) {
            $protocolo = date('Y') . str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
            static::updateAll(['protocolo' => $protocolo], ['id' => $this->id]);
            $this->protocolo = $protocolo;
        }
    }
}
