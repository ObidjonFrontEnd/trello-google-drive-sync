<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\GoogleToken;
use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\Response;

/**
 * One-time (and re-doable) OAuth authorization of the Google account that owns the
 * "Trello Sync" root Drive folder. See components/GoogleDriveClient for why this is
 * needed instead of a Service Account.
 */
class GoogleOauthController extends Controller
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

    public function actionConnect(): Response
    {
        $client = Yii::$app->googleDrive->getOauthClient();

        return $this->redirect($client->createAuthUrl());
    }

    public function actionCallback(): Response
    {
        $code = Yii::$app->request->get('code');

        if ($code === null) {
            Yii::$app->session->setFlash('error', 'Google не вернул код авторизации.');

            return $this->redirect(['board/index']);
        }

        $client = Yii::$app->googleDrive->getOauthClient();
        $result = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($result['error'])) {
            Yii::$app->session->setFlash('error', 'Ошибка авторизации Google: ' . $result['error']);

            return $this->redirect(['board/index']);
        }

        $client->setAccessToken($result);
        $email = $client->verifyIdToken()['email'] ?? null;

        $token = GoogleToken::current();
        $token->account_email = $email;
        $token->access_token = $result['access_token'];
        $token->refresh_token = $result['refresh_token'] ?? $token->refresh_token;
        $token->expires_at = date('Y-m-d H:i:s', time() + (int) $result['expires_in']);
        $token->save(false);

        Yii::$app->session->setFlash('success', "Google Drive подключён как {$email}.");

        return $this->redirect(['board/index']);
    }
}
