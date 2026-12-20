<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Denúncia de um comentário por um usuário logado (uma por usuário e comentário).
 *
 * @property int    $id
 * @property int    $comentario_id
 * @property int    $cidadao_id
 * @property string $created_at
 */
class ComentarioDenuncia extends OracleActiveRecord
{
    public static function tableName(): string
    {
        return 'comentario_denuncia';
    }

    public function behaviors(): array
    {
        return [[
            'class'              => TimestampBehavior::class,
            'createdAtAttribute' => 'created_at',
            'updatedAtAttribute' => false,
            'value'              => new Expression('NOW()'),
        ]];
    }
}
