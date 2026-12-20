<?php

/** @var yii\web\View $this */
/** @var app\models\Reclamacao $reclamacao */
/** @var array $comentarios itens,total,pagina,paginas,denunciados */

use app\models\ReclamacaoComentario;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$guest = Yii::$app->user->isGuest;
$uid = $guest ? null : (int) Yii::$app->user->id;
$gestor = !$guest && Yii::$app->user->identity->isGestor();
$flash = Yii::$app->session;
// Erro e texto digitado ficam na sessão (não em flash: o layout mostraria o texto como alerta).
$erro = $flash->get('comentarioErro');
$textoAnterior = (string) $flash->get('comentarioTexto', '');
$flash->remove('comentarioErro');
$flash->remove('comentarioTexto');
$csrf = Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken);
$denunciados = $comentarios['denunciados'] ?? [];
$base = ['/site/detalhe', 'id' => $reclamacao->id];
?>
<div class="card border-0 shadow-sm mt-4" id="comentarios">
    <div class="card-header bg-white border-bottom py-3">
        <h5 class="mb-0 fw-bold" style="color:#1a5c2a;">
            <i class="bi bi-chat-dots-fill me-2" style="color:#237a38;"></i>Comentários
            <span class="badge bg-verde-suave text-verde ms-1" style="font-size:.75rem"><?= (int) $comentarios['total'] ?></span>
        </h5>
        <p class="text-muted small mb-0">Passou pelo mesmo problema ou ele já foi consertado? Conte aqui.</p>
    </div>
    <div class="card-body">
        <?php if ($erro): ?>
        <div class="alert alert-danger py-2 small"><?= Html::encode((string) $erro) ?></div>
        <?php endif ?>

        <?php if ($guest): ?>
        <p class="text-muted small mb-3">
            <?= Html::a('Entre na sua conta', ['/site/login']) ?> para comentar.
        </p>
        <?php else: ?>
        <form method="post" action="<?= Html::encode(Url::to(['/site/comentar', 'id' => $reclamacao->id])) ?>" class="mb-4">
            <?= $csrf ?>
            <label for="comentario-texto" class="form-label small fw-semibold mb-1">Seu comentário</label>
            <textarea id="comentario-texto" name="texto" class="form-control" rows="3"
                      maxlength="<?= ReclamacaoComentario::MAX_TEXTO ?>" required
                      placeholder="Escreva aqui (até <?= ReclamacaoComentario::MAX_TEXTO ?> caracteres)"><?= Html::encode($textoAnterior) ?></textarea>
            <div class="form-text"><i class="bi bi-shield-exclamation me-1"></i>Não coloque dados pessoais (telefone, endereço, documentos).</div>
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="parece_resolvido" value="1" id="parece-resolvido">
                <label class="form-check-label small" for="parece-resolvido">Parece resolvido</label>
            </div>
            <button type="submit" class="btn btn-verde-principal btn-sm mt-2">
                <i class="bi bi-send-fill me-1"></i>Comentar
            </button>
        </form>
        <?php endif ?>

        <?php if (empty($comentarios['itens'])): ?>
        <p class="text-muted small mb-0">Ainda não há comentários.</p>
        <?php endif ?>

        <?php foreach ($comentarios['itens'] as $c): ?>
        <?php
            $souAutorComent = $uid !== null && (int) $c->cidadao_id === $uid;
            $ehAutorRec = (int) $c->cidadao_id === (int) $reclamacao->cidadao_id;
            $oculto = (int) $c->oculto === 1;
        ?>
        <div class="d-flex gap-3 mb-3 pb-3 border-bottom" id="comentario-<?= (int) $c->id ?>"<?= $oculto ? ' style="opacity:.65"' : '' ?>>
            <div style="width:36px;height:36px;border-radius:50%;background:#e8f5ec;flex-shrink:0;display:flex;align-items:center;justify-content:center;">
                <i class="bi bi-person-fill" style="color:#237a38;"></i>
            </div>
            <div style="flex:1;min-width:0;">
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <strong class="small"><?= Html::encode($c->nomePublico()) ?></strong>
                    <?php if ($ehAutorRec): ?><span class="badge bg-success" style="font-size:.65rem">Autor da reclamação</span><?php endif ?>
                    <?php if ((int) $c->parece_resolvido === 1): ?><span class="badge" style="font-size:.65rem;background:#e8f5e9;color:#2e7d32;"><i class="bi bi-check-circle me-1"></i>Sugere resolvido</span><?php endif ?>
                    <?php if ($oculto): ?><span class="badge bg-secondary" style="font-size:.65rem">Oculto pela gestão</span><?php endif ?>
                    <span class="text-muted" style="font-size:.72rem;"><?= $c->created_at ? Html::encode(date('d/m/Y \à\s H:i', strtotime((string) $c->created_at))) : '' ?></span>
                </div>
                <p class="mb-1" style="font-size:.9rem;overflow-wrap:anywhere;"><?= nl2br(Html::encode((string) $c->texto)) ?></p>
                <?php if ($oculto): ?><p class="text-muted small mb-1">Só você e a gestão veem este comentário.</p><?php endif ?>
                <?php if (!$guest): ?>
                <div class="d-flex gap-2">
                    <?php if ($souAutorComent): ?>
                    <form method="post" action="<?= Html::encode(Url::to(['/site/comentario-apagar', 'id' => $c->id])) ?>"
                          onsubmit="return confirm('Apagar este comentário?');">
                        <?= $csrf ?>
                        <button class="btn btn-link btn-sm p-0 text-danger text-decoration-none" type="submit"><i class="bi bi-trash me-1"></i>Apagar</button>
                    </form>
                    <?php elseif (!$oculto): ?>
                        <?php if (in_array((int) $c->id, array_map('intval', $denunciados), true)): ?>
                        <span class="text-muted small"><i class="bi bi-flag-fill me-1"></i>Denunciado</span>
                        <?php else: ?>
                        <form method="post" action="<?= Html::encode(Url::to(['/site/comentario-denunciar', 'id' => $c->id])) ?>"
                              onsubmit="return confirm('Denunciar este comentário à gestão?');">
                            <?= $csrf ?>
                            <button class="btn btn-link btn-sm p-0 text-muted text-decoration-none" type="submit"><i class="bi bi-flag me-1"></i>Denunciar</button>
                        </form>
                        <?php endif ?>
                    <?php endif ?>
                </div>
                <?php endif ?>
            </div>
        </div>
        <?php endforeach ?>

        <?php if ($comentarios['paginas'] > 1): ?>
        <div class="d-flex justify-content-between small">
            <span>
                <?php if ($comentarios['pagina'] > 1): ?>
                <?= Html::a('&larr; Mais recentes', $base + ['cpag' => $comentarios['pagina'] - 1, '#' => 'comentarios'], ['encode' => false]) ?>
                <?php endif ?>
            </span>
            <span class="text-muted">Página <?= (int) $comentarios['pagina'] ?> de <?= (int) $comentarios['paginas'] ?></span>
            <span>
                <?php if ($comentarios['pagina'] < $comentarios['paginas']): ?>
                <?= Html::a('Mais antigos &rarr;', $base + ['cpag' => $comentarios['pagina'] + 1, '#' => 'comentarios'], ['encode' => false]) ?>
                <?php endif ?>
            </span>
        </div>
        <?php endif ?>
    </div>
</div>
