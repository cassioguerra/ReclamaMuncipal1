<?php

/** @var yii\web\View $this */
/** @var app\models\Cidadao[] $usuarios */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Usuários e Permissões';
$meuId = (int) Yii::$app->user->id;
?>

<div class="mb-4">
    <h2 class="fw-bold mb-1" style="color:#1a5c2a;">
        <i class="bi bi-shield-lock-fill me-2" style="color:#237a38;"></i>Usuários e Permissões
    </h2>
    <p class="text-muted small mb-0">
        Gestores têm acesso à gestão de reclamações, contatos e blog. Promova ou rebaixe usuários aqui.
    </p>
</div>

<?php foreach (['success' => 'success', 'error' => 'danger'] as $chave => $classe): ?>
    <?php if (Yii::$app->session->hasFlash($chave)): ?>
        <div class="alert alert-<?= $classe ?>"><?= Html::encode(Yii::$app->session->getFlash($chave)) ?></div>
    <?php endif ?>
<?php endforeach ?>

<div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead>
            <tr>
                <th>Nome</th>
                <th>Usuário</th>
                <th>E-mail</th>
                <th>Permissão</th>
                <th class="text-end">Ação</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
            <?php $ehGestor = $u->isGestor(); ?>
            <tr>
                <td><?= Html::encode($u->nome_completo) ?></td>
                <td><?= Html::encode($u->username) ?></td>
                <td><?= Html::encode($u->email) ?></td>
                <td>
                    <span class="badge <?= $ehGestor ? 'bg-success' : 'bg-secondary' ?>">
                        <?= $ehGestor ? 'Gestor' : 'Cidadão' ?>
                    </span>
                </td>
                <td class="text-end">
                    <?php if ((int) $u->id === $meuId): ?>
                        <span class="text-muted small">Você</span>
                    <?php else: ?>
                        <?= Html::beginForm(['/usuarios/alterar-permissao'], 'post', ['class' => 'd-inline']) ?>
                            <?= Html::hiddenInput('id', (string) $u->id) ?>
                            <?= Html::hiddenInput('permissao', $ehGestor ? '1' : '2') ?>
                            <button type="submit"
                                    class="btn btn-sm <?= $ehGestor ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                <?= $ehGestor ? 'Tornar cidadão' : 'Tornar gestor' ?>
                            </button>
                        <?= Html::endForm() ?>
                    <?php endif ?>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
