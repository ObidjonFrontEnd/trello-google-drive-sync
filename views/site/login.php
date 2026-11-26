<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var yii\bootstrap5\ActiveForm $form */
/** @var app\models\LoginForm $model */

use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

$this->title = 'Вход';
?>
<div class="d-flex justify-content-center py-5">
    <div class="ledger-panel" style="width: 100%; max-width: 22rem;">
        <h1 class="h4 ledger-heading mb-1"><?= Html::encode(Yii::$app->name) ?></h1>
        <p class="text-body-secondary small mb-4">Войди, чтобы управлять синхронизацией.</p>

        <?php $form = ActiveForm::begin(['id' => 'login-form']); ?>

        <div class="mb-3">
            <?= $form->field($model, 'username', ['options' => ['class' => 'mb-0']])
                ->textInput(['autofocus' => true])
                ->label('Логин') ?>
        </div>

        <div class="mb-3">
            <?= $form->field($model, 'password', ['options' => ['class' => 'mb-0']])
                ->passwordInput()
                ->label('Пароль') ?>
        </div>

        <div class="mb-3">
            <?= $form->field($model, 'rememberMe')->checkbox(['label' => 'Запомнить меня']) ?>
        </div>

        <div class="d-grid">
            <?= Html::submitButton('Войти', ['class' => 'btn btn-primary']) ?>
        </div>

        <?php ActiveForm::end(); ?>
    </div>
</div>
