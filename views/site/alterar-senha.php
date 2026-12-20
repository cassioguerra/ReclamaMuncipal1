<?php

/** @var yii\web\View $this */
/** @var app\models\AlterarSenhaForm $model */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Alterar Senha';
$this->params['breadcrumbs'][] = ['label' => 'Meu Perfil', 'url' => ['/site/perfil']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="form-card">
            <h3 class="form-card-titulo"><i class="bi bi-key me-2 text-verde"></i>Alterar Senha</h3>
            <p class="text-muted small">Use ao menos 8 caracteres. Ao trocar, os outros aparelhos conectados com "Lembrar-me" saem da conta.</p>

            <?php $form = ActiveForm::begin([
                'id'          => 'alterar-senha-form',
                'fieldConfig' => [
                    'options'      => ['class' => 'mb-3'],
                    'labelOptions' => ['class' => 'form-label fw-semibold'],
                    'inputOptions' => ['class' => 'form-control form-control-lg', 'autocomplete' => 'off'],
                    'errorOptions' => ['class' => 'invalid-feedback d-block'],
                ],
            ]); ?>

            <?= $form->field($model, 'atual')->passwordInput(['autocomplete' => 'current-password']) ?>
            <?= $form->field($model, 'nova')->passwordInput(['autocomplete' => 'new-password', 'placeholder' => 'Mínimo 8 caracteres']) ?>
            <?= $form->field($model, 'confirmar')->passwordInput(['autocomplete' => 'new-password']) ?>

            <div class="d-flex gap-2 mt-4">
                <?= Html::submitButton('<i class="bi bi-check-lg me-1"></i>Salvar nova senha', ['class' => 'btn btn-verde-principal']) ?>
                <?= Html::a('Cancelar', Url::to(['/site/perfil']), ['class' => 'btn btn-verde-outline']) ?>
            </div>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
