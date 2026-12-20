<?php

/** @var yii\web\View $this */
/** @var app\models\RedefinirSenhaForm $model */
/** @var string $token */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

$this->title = 'Nova senha';
?>

<div class="pagina-auth">
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-icone"><i class="bi bi-shield-lock-fill"></i></div>
            <h1 class="auth-titulo">Criar nova senha</h1>
            <p class="auth-subtitulo">Escolha uma senha com ao menos 8 caracteres</p>
        </div>

        <div class="auth-body">
            <?php $form = ActiveForm::begin([
                'id'          => 'redefinir-senha-form',
                'options'     => ['class' => 'auth-form'],
                'fieldConfig' => [
                    'options'      => ['class' => 'mb-3'],
                    'labelOptions' => ['class' => 'form-label fw-semibold'],
                    'inputOptions' => ['class' => 'form-control form-control-lg'],
                    'errorOptions' => ['class' => 'invalid-feedback d-block'],
                ],
            ]); ?>

            <?= Html::hiddenInput('t', $token) ?>
            <?= $form->field($model, 'nova')->passwordInput(['autocomplete' => 'new-password', 'autofocus' => true]) ?>
            <?= $form->field($model, 'confirmar')->passwordInput(['autocomplete' => 'new-password']) ?>

            <?= Html::submitButton('<i class="bi bi-check-lg me-2"></i>Salvar senha', ['class' => 'btn btn-auth-principal w-100 mt-2']) ?>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
