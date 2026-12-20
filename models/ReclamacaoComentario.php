<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Comentário público em uma reclamação (só usuário logado comenta).
 *
 * @property int    $id
 * @property int    $reclamacao_id
 * @property int    $cidadao_id
 * @property string $texto
 * @property int    $parece_resolvido
 * @property int    $oculto
 * @property int|null $oculto_por
 * @property string $created_at
 *
 * @property Cidadao $cidadao
 */
class ReclamacaoComentario extends OracleActiveRecord
{
    public const MAX_TEXTO = 500;
    public const POR_PAGINA = 20;

    public static function tableName(): string
    {
        return 'reclamacao_comentario';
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

    public function getCidadao()
    {
        return $this->hasOne(Cidadao::class, ['id' => 'cidadao_id']);
    }

    public function getDenuncias()
    {
        return $this->hasMany(ComentarioDenuncia::class, ['comentario_id' => 'id']);
    }

    /**
     * Normaliza e valida o texto digitado. Devolve [texto, null] ou [null, mensagem de erro].
     * Só string; quebras de linha viram \n; sem caracteres de controle (exceto \n); 1 a 500 caracteres.
     */
    public static function normalizarTexto($bruto): array
    {
        if (!is_string($bruto)) {
            return [null, 'Escreva o seu comentário.'];
        }
        if (!mb_check_encoding($bruto, 'UTF-8')) {
            return [null, 'O comentário tem caracteres inválidos.'];
        }
        $t = str_replace(["\r\n", "\r"], "\n", $bruto);
        $t = str_replace("\t", ' ', $t);
        // Controle (exceto \n), separadores de linha unicode e marcadores de direção de texto.
        if (preg_match('/[\x00-\x09\x0B-\x1F\x7F]|[\x{0080}-\x{009F}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', $t) === 1) {
            return [null, 'O comentário tem caracteres não permitidos.'];
        }
        $t = preg_replace('/^[\s\x{00A0}\x{200B}]+|[\s\x{00A0}\x{200B}]+$/u', '', $t);
        $t = preg_replace('/\n{3,}/', "\n\n", (string) $t);
        if ($t === '' || $t === null) {
            return [null, 'Escreva o seu comentário.'];
        }
        $n = mb_strlen($t, 'UTF-8');
        if ($n > self::MAX_TEXTO) {
            return [null, 'O comentário pode ter no máximo ' . self::MAX_TEXTO . " caracteres (você digitou {$n})."];
        }
        return [$t, null];
    }

    /** Só o primeiro nome (nunca sobrenome, e-mail ou telefone). */
    public function nomePublico(): string
    {
        $c = $this->cidadao;
        $nome = $c ? trim((string) $c->nome_completo) : '';
        $primeiro = $nome === '' ? '' : (string) (preg_split('/\s+/u', $nome)[0] ?? '');
        if ($primeiro === '' || strpos($primeiro, '@') !== false || preg_match('/\d{3,}/', $primeiro)) {
            return 'Cidadão';
        }
        return mb_substr($primeiro, 0, 30, 'UTF-8');
    }

    /** Nome completo para a gestão (moderação). */
    public function nomeGestao(): string
    {
        $c = $this->cidadao;
        return $c ? (string) ($c->nome_completo ?: $c->username) : '—';
    }

    /**
     * Comentários de uma reclamação, mais recentes primeiro, paginados.
     * $modo 'gestao' traz tudo (inclusive ocultos); 'publico' esconde os ocultos, menos os do próprio usuário ($uid).
     * Devolve ['itens' => [...], 'total' => n, 'pagina' => p, 'paginas' => n].
     */
    public static function listar(int $reclamacaoId, string $modo, ?int $uid, int $pagina): array
    {
        $q = static::find()->with('cidadao')->where(['reclamacao_id' => $reclamacaoId]);
        if ($modo !== 'gestao') {
            $q->andWhere($uid !== null
                ? ['or', ['oculto' => 0], ['cidadao_id' => $uid]]
                : ['oculto' => 0]);
        }
        $total = (int) $q->count();
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = min(max(1, $pagina), $paginas);
        $itens = $q->orderBy(['id' => SORT_DESC])->offset(($pagina - 1) * self::POR_PAGINA)->limit(self::POR_PAGINA)->all();
        return ['itens' => $itens, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    /** Quantidade de comentários visíveis (não ocultos) por reclamação: [reclamacao_id => n]. */
    public static function contagemPublica(array $ids): array
    {
        return self::agrupar($ids, ['oculto' => 0]);
    }

    /** Quantidade de comentários visíveis que marcam "parece resolvido": [reclamacao_id => n]. */
    public static function contagemSugereResolvido(array $ids): array
    {
        return self::agrupar($ids, ['oculto' => 0, 'parece_resolvido' => 1]);
    }

    /** Quantidade de comentários visíveis com ao menos uma denúncia: [reclamacao_id => n]. */
    public static function contagemDenunciados(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $rows = (new \yii\db\Query())
            ->select(['c.reclamacao_id', 'n' => 'COUNT(DISTINCT c.id)'])
            ->from(['c' => static::tableName()])
            ->innerJoin(['d' => ComentarioDenuncia::tableName()], 'd.comentario_id = c.id')
            ->where(['c.reclamacao_id' => $ids, 'c.oculto' => 0])
            ->groupBy('c.reclamacao_id')->all();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['reclamacao_id']] = (int) $r['n'];
        }
        return $out;
    }

    private static function agrupar(array $ids, array $cond): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $rows = (new \yii\db\Query())
            ->select(['reclamacao_id', 'n' => 'COUNT(*)'])
            ->from(static::tableName())
            ->where(['and', ['reclamacao_id' => $ids], $cond])
            ->groupBy('reclamacao_id')->all();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['reclamacao_id']] = (int) $r['n'];
        }
        return $out;
    }
}
