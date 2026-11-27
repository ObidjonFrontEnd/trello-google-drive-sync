<?php

declare(strict_types=1);

namespace app\controllers;

use app\services\DuplicateFileService;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\Response;

class DuplicatesController extends Controller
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
                    'trash' => ['post'],
                ],
            ],
        ];
    }

    public function actionIndex(): string
    {
        $groups = [];
        $scanError = false;

        try {
            $groups = (new DuplicateFileService())->scan();
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            $scanError = true;
        }

        return $this->render('index', [
            'groups' => $groups,
            'scanError' => $scanError,
        ]);
    }

    public function actionTrash(): Response
    {
        $fileIds = Yii::$app->request->post('fileIds', []);

        if (!is_array($fileIds)) {
            Yii::$app->session->setFlash('error', 'Некорректный список файлов.');

            return $this->redirect(['index']);
        }

        try {
            $result = (new DuplicateFileService())->trashSelected($fileIds);

            if ($result['failed'] === 0) {
                Yii::$app->session->setFlash(
                    'success',
                    sprintf('В Корзину перемещено файлов: %d.', $result['trashed']),
                );
            } else {
                Yii::$app->session->setFlash(
                    'warning',
                    sprintf(
                        'В Корзину перемещено файлов: %d. Не удалось переместить: %d. Обнови проверку.',
                        $result['trashed'],
                        $result['failed'],
                    ),
                );
            }
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('warning', $e->getMessage());
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Не удалось обработать дубликаты. Проверь подключение Google Drive.');
        }

        return $this->redirect(['index']);
    }
}
