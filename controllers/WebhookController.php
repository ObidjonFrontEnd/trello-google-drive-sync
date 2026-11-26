<?php

declare(strict_types=1);

namespace app\controllers;

use app\services\SyncService;
use Yii;
use yii\web\Controller;
use yii\web\Response;

/**
 * Receives Trello's real-time webhook callbacks.
 * Trello first sends a HEAD request when a webhook is created, to confirm the URL is reachable.
 */
class WebhookController extends Controller
{
    public $enableCsrfValidation = false;

    public function beforeAction($action): bool
    {
        // Webhooks are server-to-server; browser-oriented protections don't apply here.
        Yii::$app->response->format = Response::FORMAT_RAW;

        return parent::beforeAction($action);
    }

    public function actionTrello(): string
    {
        $request = Yii::$app->request;

        if ($request->isHead) {
            // Trello's URL-reachability check when the webhook is first created.
            return '';
        }

        $rawBody = $request->getRawBody();
        $signature = $request->headers->get('X-Trello-Webhook', '');
        $trello = Yii::$app->trello;

        // TRELLO_API_SECRET not set yet (e.g. local test) - skip verification rather than reject everything.
        if ($trello->apiSecret !== '' && !$trello->verifyWebhookSignature($rawBody, $signature)) {
            Yii::$app->response->statusCode = 401;

            return 'invalid signature';
        }

        $payload = json_decode($rawBody, true);
        $cardId = $payload['action']['data']['card']['id'] ?? null;

        if ($cardId !== null) {
            try {
                (new SyncService())->syncCardById($cardId);
            } catch (\Throwable $e) {
                Yii::error($e, __METHOD__);
                Yii::$app->response->statusCode = 500;

                return 'sync failed';
            }
        }

        return 'ok';
    }
}
