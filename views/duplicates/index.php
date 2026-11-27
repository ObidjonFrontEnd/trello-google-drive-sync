<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var array $groups */
/** @var bool $scanError */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Дубликаты';
$removableCount = 0;
foreach ($groups as $group) {
    foreach ($group['duplicates'] as $duplicate) {
        if ($duplicate['removable']) {
            $removableCount++;
        }
    }
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="ledger-heading mb-0"><?= Html::encode($this->title) ?></h1>
    <a class="btn btn-sm btn-outline-secondary" href="<?= Html::encode(Url::to(['/duplicates/index'])) ?>">
        Проверить снова
    </a>
</div>

<div class="ledger-panel mb-4">
    <p class="mb-1">
        Проверяются файлы в корне папок карточек. Одинаковое содержимое определяется по контрольной сумме.
        Папка <code>OLD/</code>, файлы <code>links.txt</code> и копии в других карточках не затрагиваются.
    </p>
    <p class="mb-0 text-body-secondary">
        Активные версии защищены. Если файл не связан с активной версией, останется самый ранний.
        Отмеченные копии будут перемещены в Корзину Google Drive, откуда их можно восстановить.
    </p>
</div>

<?php if ($scanError): ?>
    <div class="alert alert-danger">
        Не удалось проверить файлы. Убедись, что Google Drive подключён, затем попробуй ещё раз.
    </div>
<?php elseif ($groups === []): ?>
    <div class="ledger-panel text-body-secondary">Дубликаты не найдены.</div>
<?php else: ?>
    <?= Html::beginForm(['/duplicates/trash'], 'post') ?>
    <?php foreach ($groups as $group): ?>
        <section class="ledger-panel mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <div class="fw-medium">
                        <?= Html::encode($group['boardName']) ?> / <?= Html::encode($group['cardName']) ?>
                    </div>
                    <div class="small text-body-secondary">
                        Совпадают по содержимому: <?= count($group['duplicates']) + 1 ?> файла
                    </div>
                </div>
                <span class="pill pill-warn">дубликаты</span>
            </div>

            <div class="manifest">
                <div class="manifest-row">
                    <div class="manifest-rail is-ok"></div>
                    <div class="manifest-main">
                        <span class="manifest-name"><?= Html::encode($group['keep']['name']) ?></span>
                        <span class="pill pill-ok">оставить</span>
                    </div>
                </div>

                <?php foreach ($group['duplicates'] as $duplicate): ?>
                    <?php $file = $duplicate['file']; ?>
                    <div class="manifest-row">
                        <div class="manifest-rail <?= $duplicate['removable'] ? 'is-warn' : '' ?>"></div>
                        <div class="manifest-main">
                            <span class="manifest-name"><?= Html::encode($file['name']) ?></span>
                            <?php if ($duplicate['removable']): ?>
                                <label class="form-check d-inline-flex align-items-center gap-2 mb-0 ms-2">
                                    <?= Html::checkbox('fileIds[]', true, [
                                        'value' => $file['id'],
                                        'class' => 'form-check-input mt-0',
                                    ]) ?>
                                    <span class="pill pill-warn">в Корзину</span>
                                </label>
                            <?php else: ?>
                                <span class="pill pill-muted">защищён активной версией</span>
                            <?php endif; ?>
                        </div>
                        <div class="manifest-side text-body-secondary small">
                            <?= Html::encode($file['createdTime'] ?? '') ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>

    <?php if ($removableCount > 0): ?>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <?= Html::submitButton('Переместить отмеченные в Корзину (' . $removableCount . ')', [
                'class' => 'btn btn-danger',
                'data-confirm' => 'Переместить отмеченные файлы в Корзину Google Drive? Их можно будет восстановить.',
            ]) ?>
            <span class="small text-body-secondary">Список будет перепроверен перед перемещением.</span>
        </div>
    <?php else: ?>
        <div class="alert alert-info">Найденные копии связаны с активными версиями и автоматически не удаляются.</div>
    <?php endif; ?>
    <?= Html::endForm() ?>
<?php endif; ?>
