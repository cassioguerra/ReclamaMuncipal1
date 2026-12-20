<?php

/** @var yii\web\View $this */
/** @var app\models\Reclamacao $reclamacao */
/** @var array $comentarios itens,total,pagina,paginas,denuncias,sugere */

use app\models\ReclamacaoComentario;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$csrf = Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken);
$base = ['/gestao/visualizar', 'id' => $reclamacao->id];
?>
<div class="card border-0 shadow-sm mb-4" id="comentarios">
    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-bold" style="color:#1a5c2a;">
            <i class="bi bi-chat-dots-fill me-2" style="color:#237a38;"></i>Comentários
            <span class="badge ms-1" style="background:#237a38;font-size:.7rem;"><?= (int) $comentarios['total'] ?></span>
        </h5>
        <?php if ((int) $comentarios['sugere'] > 0): ?>
        <span class="badge" style="background:#e8f5e9;color:#2e7d32;font-size:.75rem;">
            <i class="bi bi-check-circle me-1"></i><?= (int) $comentarios['sugere'] ?> sugerem resolvido
        </span>
        <?php endif ?>
    </div>
    <div class="card-body">
        <?php if (empty($comentarios['itens'])): ?>
        <p class="text-muted small mb-0">Nenhum comentário.</p>
        <?php endif ?>
        <?php foreach ($comentarios['itens'] as $c): ?>
        <?php $oculto = (int) $c->oculto === 1; $den = (int) ($comentarios['denuncias'][(int) $c->id] ?? 0); ?>
        <div class="mb-3 pb-3 border-bottom" id="comentario-<?= (int) $c->id ?>"<?= $oculto ? ' style="opacity:.7"' : '' ?>>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <strong class="small"><?= Html::encode($c->nomeGestao()) ?></strong>
                <?php if ((int) $c->cidadao_id === (int) $reclamacao->cidadao_id): ?><span class="badge bg-success" style="font-size:.65rem">Autor da reclamação</span><?php endif ?>
                <?php if ((int) $c->parece_resolvido === 1): ?><span class="badge" style="font-size:.65rem;background:#e8f5e9;color:#2e7d32;">Sugere resolvido</span><?php endif ?>
                <?php if ($oculto): ?><span class="badge bg-secondary" style="font-size:.65rem">Oculto</span><?php endif ?>
                <?php if ($den > 0): ?><span class="badge bg-danger" style="font-size:.65rem"><i class="bi bi-flag-fill me-1"></i><?= $den ?> denúncia<?= $den > 1 ? 's' : '' ?></span><?php endif ?>
                <span class="text-muted" style="font-size:.72rem;"><?= $c->created_at ? Html::encode(date('d/m/Y \à\s H:i', strtotime((string) $c->created_at))) : '' ?></span>
            </div>
            <p class="mb-2" style="font-size:.9rem;overflow-wrap:anywhere;"><?= nl2br(Html::encode((string) $c->texto)) ?></p>
            <form method="post" class="d-inline me-1" action="<?= Html::encode(Url::to(['/gestao/comentario-ocultar', 'id' => $c->id])) ?>">
                <?= $csrf ?>
                <input type="hidden" name="ocultar" value="<?= $oculto ? '0' : '1' ?>">
                <button class="btn btn-sm <?= $oculto ? 'btn-outline-success' : 'btn-outline-secondary' ?>" type="submit">
                    <i class="bi <?= $oculto ? 'bi-eye' : 'bi-eye-slash' ?> me-1"></i><?= $oculto ? 'Reexibir' : 'Ocultar do público' ?>
                </button>
            </form>
            <form method="post" class="d-inline" action="<?= Html::encode(Url::to(['/gestao/comentario-excluir', 'id' => $c->id])) ?>"
                  onsubmit="return confirm('Excluir este comentário definitivamente? Isso apaga também as denúncias e não pode ser desfeito.');">
                <?= $csrf ?>
                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash me-1"></i>Excluir</button>
            </form>
        </div>
        <?php endforeach ?>

        <?php if ($comentarios['paginas'] > 1): ?>
        <div class="d-flex justify-content-between small">
            <span><?php if ($comentarios['pagina'] > 1): ?><?= Html::a('&larr; Mais recentes', $base + ['cpag' => $comentarios['pagina'] - 1, '#' => 'comentarios'], ['encode' => false]) ?><?php endif ?></span>
            <span class="text-muted">Página <?= (int) $comentarios['pagina'] ?> de <?= (int) $comentarios['paginas'] ?></span>
            <span><?php if ($comentarios['pagina'] < $comentarios['paginas']): ?><?= Html::a('Mais antigos &rarr;', $base + ['cpag' => $comentarios['pagina'] + 1, '#' => 'comentarios'], ['encode' => false]) ?><?php endif ?></span>
        </div>
        <?php endif ?>
    </div>
</div>
