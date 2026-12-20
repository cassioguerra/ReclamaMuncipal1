<?php

/** @var yii\web\View $this */
/** @var bool $enviado */
/** @var string|null $erro */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Recuperar senha';
$this->params['breadcrumbs'][] = ['label' => 'Entrar', 'url' => ['/site/login']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="pagina-auth">
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-icone"><i class="bi bi-key-fill"></i></div>
            <h1 class="auth-titulo">Recuperar senha</h1>
            <p class="auth-subtitulo">Informe o e-mail da sua conta e enviaremos um link para criar uma nova senha</p>
        </div>

        <div class="auth-body">
            <?php if ($enviado): ?>
                <div class="alert alert-success">
                    Se este e-mail estiver cadastrado, você receberá um link em alguns minutos.
                    Confira também a caixa de spam. O link vale por 1 hora.
                </div>
            <?php else: ?>
                <?php if ($erro): ?>
                    <div class="alert alert-danger"><?= Html::encode($erro) ?></div>
                <?php endif ?>
                <?= Html::beginForm(['/site/esqueci-senha'], 'post', ['class' => 'auth-form']) ?>
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="email">
                            <i class="bi bi-envelope me-1"></i>E-mail
                        </label>
                        <?= Html::input('email', 'email', '', [
                            'id' => 'email', 'class' => 'form-control form-control-lg',
                            'placeholder' => 'seu@email.com.br', 'required' => true, 'autofocus' => true,
                            'maxlength' => 150,
                        ]) ?>
                    </div>
                    <?= Html::submitButton('<i class="bi bi-send me-2"></i>Enviar link', ['class' => 'btn btn-auth-principal w-100']) ?>
                <?= Html::endForm() ?>
            <?php endif ?>
        </div>

        <div class="auth-footer">
            <a href="<?= Url::to(['/site/login']) ?>" class="auth-link-criar"><strong>Voltar ao login</strong></a>
        </div>
    </div>
</div>
