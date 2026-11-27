<?php

declare(strict_types=1);

/** @var yii\web\View $this */

use yii\helpers\Html;
use yii\helpers\Url;

$route = Yii::$app->controller->id . '/' . Yii::$app->controller->action->id;

$items = [
    [
        'label' => 'Доски',
        'route' => 'board/index',
        'url' => ['/board/index'],
        'visible' => !Yii::$app->user->isGuest,
    ],
    [
        'label' => 'Диагностика',
        'route' => 'diagnostics/index',
        'url' => ['/diagnostics/index'],
        'visible' => !Yii::$app->user->isGuest,
    ],
    [
        'label' => 'Дубликаты',
        'route' => 'duplicates/index',
        'url' => ['/duplicates/index'],
        'visible' => !Yii::$app->user->isGuest,
    ],
];
?>
<header class="ledger-masthead">
    <div class="container d-flex align-items-center">
        <a class="ledger-brand" href="<?= Html::encode(Url::to(['/site/index'])) ?>">
            <?= Html::encode(Yii::$app->name) ?>
        </a>

        <nav class="ledger-nav">
            <?php foreach ($items as $item): ?>
                <?php if (!$item['visible']) continue; ?>
                <a class="ledger-nav-link<?= $route === $item['route'] ? ' is-active' : '' ?>"
                   href="<?= Html::encode(Url::to($item['url'])) ?>">
                    <?= Html::encode($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="ledger-masthead-end">
            <?php if (Yii::$app->user->isGuest): ?>
                <a class="ledger-nav-link" href="<?= Html::encode(Url::to(['/site/login'])) ?>">Войти</a>
            <?php else: ?>
                <span class="ledger-masthead-user"><?= Html::encode(Yii::$app->user->identity?->username ?? '') ?></span>
                <?= Html::beginForm(['/site/logout'], 'post', ['class' => 'd-inline']) ?>
                <?= Html::submitButton('Выйти', ['class' => 'ledger-nav-link ledger-nav-link-button']) ?>
                <?= Html::endForm() ?>
            <?php endif; ?>
            <button type="button" id="theme-toggle" class="ledger-theme-toggle" aria-label="Switch to dark mode">&#127769;</button>
        </div>
    </div>
</header>
