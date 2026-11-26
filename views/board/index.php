<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var app\models\Board[] $trackedBoards */
/** @var array $availableBoards */
/** @var string|null $trelloError */
/** @var app\models\GoogleToken $googleToken */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

$this->title = 'Доски';
?>
<h1 class="ledger-heading mb-3"><?= Html::encode($this->title) ?></h1>

<div class="ledger-panel mb-4 d-flex flex-wrap align-items-center gap-3">
    <div class="flex-grow-1">
        <div class="fw-medium mb-1">Google Drive</div>
        <?php if ($googleToken->refresh_token !== null): ?>
            <span class="pill pill-ok">подключено</span>
            <span class="ms-2 ledger-figure text-body-secondary"><?= Html::encode($googleToken->account_email ?? '—') ?></span>
        <?php else: ?>
            <span class="pill pill-bad">не подключено</span>
            <span class="ms-2 text-body-secondary">синхронизация файлов работать не будет</span>
        <?php endif; ?>
    </div>
    <a class="btn btn-sm btn-primary" href="<?= Html::encode(Url::to(['/oauth/google/connect'])) ?>">
        <?= $googleToken->refresh_token !== null ? 'Переподключить' : 'Подключить' ?>
    </a>
</div>

<h2 class="h5 ledger-heading mb-2">Отслеживаемые доски</h2>
<?php if ($trackedBoards === []): ?>
    <p class="text-body-secondary">Пока ни одна доска не добавлена.</p>
<?php else: ?>
    <div class="manifest mb-4">
        <?php foreach ($trackedBoards as $board): ?>
            <?php
            $railClass = $board->sync_running
                ? 'is-loading'
                : (!$board->enabled ? '' : ($board->trello_webhook_id !== null ? 'is-ok' : 'is-warn'));
            ?>
            <div class="manifest-row" data-board-id="<?= $board->id ?>" data-sync-running="<?= $board->sync_running ? '1' : '0' ?>">
                <div class="manifest-rail <?= $railClass ?>"></div>
                <div class="manifest-main">
                    <span class="manifest-name"><?= Html::encode($board->name) ?></span>
                    <?= $board->enabled
                        ? '<span class="pill pill-ok">включена</span>'
                        : '<span class="pill pill-muted">отключена</span>' ?>
                    <?= $board->trello_webhook_id !== null
                        ? '<span class="pill pill-ok">вебхук установлен</span>'
                        : '<span class="pill pill-warn">вебхук не установлен</span>' ?>
                    <span class="manifest-meta">
                        <?php if ($board->sync_running): ?>
                            синхронизировано <?= $board->sync_done ?> из <?= $board->sync_total ?>
                        <?php else: ?>
                            <?= $board->last_synced_at !== null
                                ? 'синхронизирована ' . Html::encode($board->last_synced_at)
                                : 'ещё не синхронизирована' ?>
                        <?php endif; ?>
                    </span>
                    <div class="ledger-progress <?= $board->sync_running ? '' : 'd-none' ?>" style="width: 10rem;">
                        <?php $pct = $board->sync_total > 0 ? (int) round($board->sync_done / $board->sync_total * 100) : 0; ?>
                        <div class="ledger-progress-fill" style="width: <?= $pct ?>%"></div>
                    </div>
                </div>
                <div class="manifest-side">
                    <button type="button" class="btn btn-sm btn-outline-success js-sync-btn"
                            data-board-id="<?= $board->id ?>" <?= $board->sync_running ? 'disabled' : '' ?>>
                        <?= $board->sync_running ? 'Синхронизация…' : 'Синхронизировать' ?>
                    </button>
                    <?php ActiveForm::begin(['action' => ['toggle', 'id' => $board->id], 'options' => ['class' => 'd-inline']]); ?>
                    <?= Html::submitButton($board->enabled ? 'Отключить' : 'Включить', ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                    <?php ActiveForm::end(); ?>
                    <?php if ($board->trello_webhook_id !== null): ?>
                        <?php ActiveForm::begin(['action' => ['webhook-remove', 'id' => $board->id], 'options' => ['class' => 'd-inline']]); ?>
                        <?= Html::submitButton('Убрать вебхук', ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        <?php ActiveForm::end(); ?>
                    <?php else: ?>
                        <?php ActiveForm::begin(['action' => ['webhook-install', 'id' => $board->id], 'options' => ['class' => 'd-inline']]); ?>
                        <?= Html::submitButton('Установить вебхук', ['class' => 'btn btn-sm btn-outline-primary']) ?>
                        <?php ActiveForm::end(); ?>
                    <?php endif; ?>
                    <?php ActiveForm::begin([
                        'action' => ['delete', 'id' => $board->id],
                        'options' => ['class' => 'd-inline'],
                    ]); ?>
                    <?= Html::submitButton('Убрать', [
                        'class' => 'btn btn-sm btn-outline-danger',
                        'data-confirm' => 'Убрать эту доску из отслеживания? Файлы на Google Drive не удаляются.',
                    ]) ?>
                    <?php ActiveForm::end(); ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php $this->registerJs(<<<'JS'
        function csrfToken() {
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.getAttribute('content') : '';
        }

        function postJson(url) {
            return fetch(url, {
                method: 'POST',
                headers: {'X-CSRF-Token': csrfToken(), 'X-Requested-With': 'XMLHttpRequest'},
            }).then(function (r) { return r.json(); });
        }

        function setRunningUi(row, done, total) {
            row.querySelector('.manifest-rail').className = 'manifest-rail is-loading';
            row.querySelectorAll('.manifest-side button').forEach(function (b) { b.disabled = true; });
            row.querySelector('.js-sync-btn').textContent = 'Синхронизация…';

            var bar = row.querySelector('.ledger-progress');
            bar.classList.remove('d-none');
            bar.querySelector('.ledger-progress-fill').style.width =
                (total > 0 ? Math.round((done / total) * 100) : 0) + '%';

            row.querySelector('.manifest-meta').textContent = total > 0
                ? 'синхронизировано ' + done + ' из ' + total
                : 'запрашивается список карточек…';
        }

        function setFinishedUi(row, data, failed) {
            row.querySelectorAll('.manifest-side button').forEach(function (b) { b.disabled = false; });
            row.querySelector('.js-sync-btn').textContent = 'Синхронизировать';
            row.querySelector('.ledger-progress').classList.add('d-none');
            row.querySelector('.manifest-rail').className = 'manifest-rail ' + (failed > 0 ? 'is-warn' : 'is-ok');
            row.querySelector('.manifest-meta').textContent = failed > 0
                ? 'готово, ' + failed + ' с ошибкой из ' + data.total
                : 'синхронизирована ' + (data.lastSyncedAt || '');
        }

        // Each tick atomically claims and processes exactly one pending card for this board, so
        // calling it several times concurrently (here, or from another board's own loop running
        // at the same time) never steps on another call's toes - no client-side queue, no lock.
        function runTicks(row, boardId) {
            var failed = 0;

            function tick() {
                return postJson('/boards/sync-tick?id=' + boardId).then(function (data) {
                    if (!data.ok) {
                        failed++;
                        return;
                    }

                    if (data.cardError) failed++;

                    if (!data.running) {
                        return setFinishedUi(row, data, failed);
                    }

                    setRunningUi(row, data.done, data.total);

                    return tick();
                });
            }

            var workers = [];
            for (var i = 0; i < 4; i++) workers.push(tick());

            return Promise.all(workers);
        }

        function startSync(btn) {
            var boardId = btn.dataset.boardId;
            var row = btn.closest('.manifest-row');

            setRunningUi(row, 0, 0);

            postJson('/boards/sync-start?id=' + boardId).then(function (data) {
                if (!data.ok) {
                    row.querySelector('.manifest-rail').className = 'manifest-rail is-bad';
                    row.querySelector('.manifest-meta').textContent = 'ошибка: ' + data.error;
                    row.querySelectorAll('.manifest-side button').forEach(function (b) { b.disabled = false; });
                    row.querySelector('.js-sync-btn').textContent = 'Синхронизировать';
                    return;
                }

                runTicks(row, boardId);
            });
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.js-sync-btn');
            if (btn && !btn.disabled) startSync(btn);
        });

        // A reload mid-sync doesn't stop anything server-side - the pending queue lives in the
        // board row, not in this page's memory. Just resume polling for whatever is still running.
        document.querySelectorAll('.manifest-row[data-sync-running="1"]').forEach(function (row) {
            runTicks(row, row.dataset.boardId);
        });
    JS
    ) ?>
<?php endif; ?>

<h2 class="h5 ledger-heading mb-2">Доступные доски Trello</h2>
<?php if ($trelloError !== null): ?>
    <div class="alert alert-danger">
        Не удалось получить список досок из Trello: <?= Html::encode($trelloError) ?>.
        Проверь TRELLO_KEY / TRELLO_TOKEN в .env.
    </div>
<?php elseif ($availableBoards === []): ?>
    <p class="text-body-secondary">Все доски аккаунта уже добавлены.</p>
<?php else: ?>
    <div class="manifest">
        <?php foreach ($availableBoards as $trelloBoard): ?>
            <div class="manifest-row">
                <div class="manifest-rail"></div>
                <div class="manifest-main">
                    <span class="manifest-name"><?= Html::encode($trelloBoard['name']) ?></span>
                </div>
                <div class="manifest-side">
                    <?php ActiveForm::begin(['action' => ['add']]); ?>
                    <?= Html::hiddenInput('trelloBoardId', $trelloBoard['id']) ?>
                    <?= Html::hiddenInput('name', $trelloBoard['name']) ?>
                    <?= Html::submitButton('Добавить', ['class' => 'btn btn-sm btn-primary']) ?>
                    <?php ActiveForm::end(); ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
