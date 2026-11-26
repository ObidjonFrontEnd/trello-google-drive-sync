<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var app\models\Board[] $boards */

use yii\helpers\Html;

$this->title = 'Диагностика';
?>
<h1 class="ledger-heading mb-2"><?= Html::encode($this->title) ?></h1>
<p class="ledger-lede mb-4">
    Сверяет вложения в карточках Trello с тем, что реально лежит в папках на Google Drive —
    проверка идёт по доске за раз, только когда ты её запускаешь.
</p>

<?php if ($boards === []): ?>
    <p class="text-body-secondary">Нет включённых досок для проверки.</p>
<?php else: ?>
    <div class="d-flex align-items-center gap-3 mb-2">
        <button type="button" id="diag-run" class="btn btn-sm btn-primary">Запустить проверку</button>
        <div class="ledger-progress flex-grow-1">
            <div class="ledger-progress-fill" id="diag-progress-fill" style="width: 0"></div>
        </div>
    </div>
    <p class="ledger-figure text-body-secondary small mb-3" id="diag-status">
        Нажми «Запустить проверку», чтобы сверить Trello и Google Drive.
    </p>

    <div class="manifest">
        <?php foreach ($boards as $board): ?>
            <div class="manifest-row" data-board-id="<?= $board->id ?>">
                <div class="manifest-rail"></div>
                <div class="manifest-main">
                    <span class="manifest-name"><?= Html::encode($board->name) ?></span>
                    <span class="manifest-meta">ожидает проверки</span>
                </div>
                <div class="manifest-side"></div>
                <div class="manifest-detail collapse" id="detail-<?= $board->id ?>"></div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php $this->registerJs(<<<'JS'
        (function () {
            var runBtn = document.getElementById('diag-run');
            var fill = document.getElementById('diag-progress-fill');
            var status = document.getElementById('diag-status');
            var rows = Array.prototype.slice.call(document.querySelectorAll('.manifest-row[data-board-id]'));
            var CONCURRENCY = 4;

            function escapeHtml(value) {
                var div = document.createElement('div');
                div.textContent = value;
                return div.innerHTML;
            }

            function railClassFor(percent) {
                if (percent === 100) return 'manifest-rail is-ok';
                if (percent >= 50) return 'manifest-rail is-warn';
                return 'manifest-rail is-bad';
            }

            function pillClassFor(percent) {
                if (percent === 100) return 'pill pill-ok';
                if (percent >= 50) return 'pill pill-warn';
                return 'pill pill-bad';
            }

            function renderResult(row, data) {
                var rail = row.querySelector('.manifest-rail');
                var meta = row.querySelector('.manifest-meta');
                var side = row.querySelector('.manifest-side');
                var detail = row.querySelector('.manifest-detail');
                var id = row.dataset.boardId;

                if (!data.ok) {
                    rail.className = 'manifest-rail is-bad';
                    meta.textContent = 'не удалось проверить: ' + data.error;
                    return;
                }

                rail.className = railClassFor(data.percent);
                meta.textContent = data.found + ' / ' + data.expected + ' файлов';
                meta.classList.add('stamp-in');

                var sideHtml = '<span class="' + pillClassFor(data.percent) + ' stamp-in">' + data.percent + '%</span>';

                if (data.missing.length > 0) {
                    sideHtml += '<button type="button" class="btn btn-sm btn-outline-secondary" ' +
                        'data-bs-toggle="collapse" data-bs-target="#detail-' + id + '">' +
                        'Показать пропуски (' + data.missing.length + ')</button>';

                    var bodyRows = data.missing.map(function (m) {
                        return '<tr><td>' + escapeHtml(m.card) + '</td><td>' + escapeHtml(m.file) + '</td>' +
                            '<td class="text-body-secondary">' + escapeHtml(m.reason) + '</td></tr>';
                    }).join('');

                    detail.innerHTML = '<table class="table table-sm mb-0"><thead><tr>' +
                        '<th>Карточка</th><th>Файл</th><th>Причина</th></tr></thead><tbody>' +
                        bodyRows + '</tbody></table>';
                } else {
                    detail.innerHTML = '';
                    detail.classList.remove('show');
                    sideHtml += '<span class="text-body-secondary small">всё совпадает</span>';
                }

                side.innerHTML = sideHtml;
            }

            function checkOne(row) {
                var rail = row.querySelector('.manifest-rail');
                var meta = row.querySelector('.manifest-meta');
                var side = row.querySelector('.manifest-side');

                rail.className = 'manifest-rail is-loading';
                meta.textContent = 'проверяется…';
                side.innerHTML = '';

                return fetch('/diagnostics/check-board?id=' + encodeURIComponent(row.dataset.boardId))
                    .then(function (response) { return response.json(); })
                    .then(function (data) { renderResult(row, data); })
                    .catch(function () { renderResult(row, {ok: false, error: 'сеть/сервер недоступны'}); });
            }

            function runAll() {
                runBtn.disabled = true;
                runBtn.textContent = 'Проверка идёт…';

                var queue = rows.slice();
                var total = rows.length;
                var done = 0;
                fill.style.width = '0%';
                status.textContent = 'Проверено 0 из ' + total;

                function worker() {
                    var row = queue.shift();
                    if (!row) return Promise.resolve();
                    return checkOne(row).then(function () {
                        done++;
                        fill.style.width = Math.round((done / total) * 100) + '%';
                        status.textContent = 'Проверено ' + done + ' из ' + total;
                        return worker();
                    });
                }

                var workers = [];
                for (var i = 0; i < Math.min(CONCURRENCY, total); i++) {
                    workers.push(worker());
                }

                return Promise.all(workers).then(function () {
                    runBtn.disabled = false;
                    runBtn.textContent = 'Проверить снова';
                    status.textContent = 'Готово — проверено ' + total + (total === 1 ? ' доска' : ' досок');
                });
            }

            runBtn.addEventListener('click', runAll);
        })();
JS
    ) ?>
<?php endif; ?>
