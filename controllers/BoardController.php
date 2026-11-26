<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Board;
use app\services\SyncService;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Admin panel: which Trello boards the sync service tracks.
 */
class BoardController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['@']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'add' => ['post'],
                    'toggle' => ['post'],
                    'delete' => ['post'],
                    'webhook-install' => ['post'],
                    'webhook-remove' => ['post'],
                    'sync-start' => ['post'],
                    'sync-tick' => ['post'],
                ],
            ],
        ];
    }

    /** Lists tracked boards (from our DB) and boards on the Trello account not yet tracked. */
    public function actionIndex(): string
    {
        $trackedBoards = Board::find()->orderBy(['name' => SORT_ASC])->all();
        $trackedTrelloIds = array_column($trackedBoards, 'trello_board_id');

        $availableBoards = [];
        $trelloError = null;

        try {
            foreach (Yii::$app->trello->getMyBoards() as $trelloBoard) {
                if ($trelloBoard['closed']) {
                    continue;
                }

                if (!in_array($trelloBoard['id'], $trackedTrelloIds, true)) {
                    $availableBoards[] = $trelloBoard;
                }
            }
        } catch (\Throwable $e) {
            $trelloError = $e->getMessage();
        }

        return $this->render('index', [
            'trackedBoards' => $trackedBoards,
            'availableBoards' => $availableBoards,
            'trelloError' => $trelloError,
            'googleToken' => \app\models\GoogleToken::current(),
        ]);
    }

    public function actionAdd(): Response
    {
        $trelloBoardId = Yii::$app->request->post('trelloBoardId');
        $name = Yii::$app->request->post('name');

        if (Board::findOne(['trello_board_id' => $trelloBoardId]) === null) {
            $board = new Board();
            $board->trello_board_id = $trelloBoardId;
            $board->name = $name;
            $board->enabled = true;
            $board->save(false);

            Yii::$app->session->setFlash(
                'success',
                "Доска «{$name}» добавлена. Нажми «Синхронизировать», чтобы подтянуть уже существующие вложения.",
            );
        }

        return $this->redirect(['index']);
    }

    public function actionToggle(int $id): Response
    {
        $board = $this->findBoard($id);
        $board->enabled = !$board->enabled;
        $board->save(false);

        return $this->redirect(['index']);
    }

    public function actionDelete(int $id): Response
    {
        $board = $this->findBoard($id);
        $name = $board->name;

        if ($board->trello_webhook_id !== null) {
            $this->tryRemoveWebhook($board);
        }

        $board->delete();

        Yii::$app->session->setFlash(
            'success',
            "Доска «{$name}» удалена из отслеживания. Файлы на Google Drive не затронуты.",
        );

        return $this->redirect(['index']);
    }

    /** Registers a Trello webhook for this board so changes sync in real time. */
    public function actionWebhookInstall(int $id): Response
    {
        $board = $this->findBoard($id);

        if (Yii::$app->trello->webhookCallbackUrl === '') {
            Yii::$app->session->setFlash(
                'error',
                'TRELLO_WEBHOOK_CALLBACK_URL не настроен в .env (нужен публичный HTTPS-адрес, например через ngrok).',
            );

            return $this->redirect(['index']);
        }

        try {
            $webhook = Yii::$app->trello->createWebhook($board->trello_board_id);
            $board->trello_webhook_id = $webhook['id'];
            $board->save(false);

            Yii::$app->session->setFlash('success', "Вебхук для «{$board->name}» установлен.");
        } catch (\Throwable $e) {
            Yii::$app->session->setFlash('error', "Не удалось установить вебхук: {$e->getMessage()}");
        }

        return $this->redirect(['index']);
    }

    /**
     * The "Синхронизировать" button no longer drives the sync from the browser - the pending
     * card queue lives in the board row itself (sync_pending_card_ids). That's what makes two
     * boards' syncs run fully in parallel (each tick only ever locks its own board row) and makes
     * an accidental page reload harmless: the queue is still there server-side, so the page just
     * resumes calling sync-tick for any board it finds still marked sync_running on load.
     *
     * sync-start seeds the queue; sync-tick claims and processes exactly one card per call, so the
     * client can call it several times concurrently (for one board, or for several at once) without
     * ever stepping on another call's toes.
     */
    public function actionSyncStart(int $id): Response
    {
        $board = $this->findBoard($id);
        ignore_user_abort(true);
        Yii::$app->session->close();
        Yii::$app->response->format = Response::FORMAT_JSON;

        try {
            $cardIds = array_column(Yii::$app->trello->getCards($board->trello_board_id), 'id');

            $board->sync_total = count($cardIds);
            $board->sync_done = 0;
            $board->sync_pending_card_ids = json_encode($cardIds);
            $board->sync_running = $cardIds !== [];

            if ($cardIds === []) {
                $board->last_synced_at = date('Y-m-d H:i:s');
            }

            $board->save(false);

            return $this->asJson(['ok' => true, 'total' => count($cardIds)]);
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);

            return $this->asJson(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /** Atomically claims one pending card for this board, syncs it, and reports the new progress. */
    public function actionSyncTick(int $id): Response
    {
        ignore_user_abort(true);
        Yii::$app->session->close();
        Yii::$app->response->format = Response::FORMAT_JSON;

        $db = Yii::$app->db;

        $transaction = $db->beginTransaction();

        try {
            $row = $db->createCommand(
                'SELECT sync_pending_card_ids, sync_total, sync_done, sync_running, last_synced_at FROM {{%board}} WHERE id=:id FOR UPDATE',
                [':id' => $id],
            )->queryOne();

            if ($row === false) {
                throw new NotFoundHttpException('Board not found.');
            }

            $pending = $row['sync_pending_card_ids'] !== null ? json_decode($row['sync_pending_card_ids'], true) : [];

            // Another concurrent tick may have already finished the board - report the real
            // timestamp regardless of which call actually flipped sync_running off, otherwise
            // whichever worker's response the UI renders last could show a blank time.
            if (!$row['sync_running'] || $pending === []) {
                $transaction->commit();

                return $this->asJson([
                    'ok' => true,
                    'running' => false,
                    'total' => (int) $row['sync_total'],
                    'done' => (int) $row['sync_done'],
                    'lastSyncedAt' => $row['last_synced_at'],
                ]);
            }

            $cardId = array_shift($pending);

            $db->createCommand()->update(
                '{{%board}}',
                ['sync_pending_card_ids' => json_encode($pending)],
                ['id' => $id],
            )->execute();

            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e, __METHOD__);

            return $this->asJson(['ok' => false, 'error' => $e->getMessage()]);
        }

        $cardError = null;

        try {
            (new SyncService())->syncCardById($cardId);
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            $cardError = $e->getMessage();
        }

        $db->createCommand('UPDATE {{%board}} SET sync_done = sync_done + 1 WHERE id=:id', [':id' => $id])->execute();

        $transaction = $db->beginTransaction();
        $row = $db->createCommand(
            'SELECT sync_pending_card_ids, sync_total, sync_done, sync_running FROM {{%board}} WHERE id=:id FOR UPDATE',
            [':id' => $id],
        )->queryOne();
        $stillPending = $row['sync_pending_card_ids'] !== null ? json_decode($row['sync_pending_card_ids'], true) : [];
        $justFinished = $stillPending === [] && (bool) $row['sync_running'];
        $lastSyncedAt = null;

        if ($justFinished) {
            $lastSyncedAt = date('Y-m-d H:i:s');
            $db->createCommand()->update('{{%board}}', [
                'sync_running' => false,
                'last_synced_at' => $lastSyncedAt,
            ], ['id' => $id])->execute();
        }

        $transaction->commit();

        return $this->asJson([
            'ok' => true,
            'running' => !$justFinished,
            'total' => (int) $row['sync_total'],
            'done' => (int) $row['sync_done'],
            'cardError' => $cardError,
            'lastSyncedAt' => $lastSyncedAt,
        ]);
    }

    public function actionWebhookRemove(int $id): Response
    {
        $board = $this->findBoard($id);
        $this->tryRemoveWebhook($board);

        return $this->redirect(['index']);
    }

    private function tryRemoveWebhook(Board $board): void
    {
        try {
            Yii::$app->trello->deleteWebhook($board->trello_webhook_id);
            Yii::$app->session->setFlash('success', "Вебхук для «{$board->name}» убран.");
        } catch (\Throwable $e) {
            Yii::$app->session->setFlash('error', "Не удалось убрать вебхук: {$e->getMessage()}");
        }

        $board->trello_webhook_id = null;
        $board->save(false);
    }

    private function findBoard(int $id): Board
    {
        $board = Board::findOne($id);

        if ($board === null) {
            throw new NotFoundHttpException('Board not found.');
        }

        return $board;
    }
}
