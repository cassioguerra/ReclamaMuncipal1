<?php

/** @var yii\web\View $this */
/** @var string $name */
/** @var string $message */
/** @var Exception $exception */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = $name;
?>
<div class="container py-5 text-center">
    <h1 class="display-5 mb-3"><?= Html::encode($this->title) ?></h1>
    <p class="lead"><?= nl2br(Html::encode($message)) ?></p>
    <p class="text-muted">Se você acredita que isso é um erro, entre em contato pelo Fale Conosco.</p>
    <a class="btn btn-primary" href="<?= Url::to(['/site/index']) ?>">Voltar ao início</a>
</div>
