<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Board;
use app\services\SyncHealthService;
use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Admin page: for each tracked board, how many Trello attachments actually made it to Drive,
 * and a drill-down into exactly which file is missing on which card.
 *
 * The check itself runs client-side, one board at a time via actionCheckBoard - actionIndex only
 * lists which boards there are, so opening the page is instant instead of running a live Trello +
 * Drive pass over every board on every load.
 */
class DiagnosticsController extends Controller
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
        ];
    }

    public function actionIndex(): string
    {
        $boards = Board::find()->where(['enabled' => true])->orderBy(['name' => SORT_ASC])->all();

        return $this->render('index', ['boards' => $boards]);
    }

    /** JSON endpoint the diagnostics page calls once per board; closes the session so checks can run concurrently. */
    public function actionCheckBoard(int $id): Response
    {
        $board = Board::findOne($id);

        if ($board === null) {
            throw new NotFoundHttpException('Board not found.');
        }

        // Session is only needed for the access check above; release its lock so other
        // in-flight board checks from the same browser session don't queue behind this one.
        Yii::$app->session->close();

        Yii::$app->response->format = Response::FORMAT_JSON;

        try {
            $result = (new SyncHealthService())->checkBoard($board);

            return $this->asJson([
                'ok' => true,
                'board' => $board->name,
                'expected' => $result['expected'],
                'found' => $result['found'],
                'percent' => $result['percent'],
                'missing' => $result['missing'],
            ]);
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);

            return $this->asJson(['ok' => false, 'board' => $board->name, 'error' => $e->getMessage()]);
        }
    }
}
