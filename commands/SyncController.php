<?php

declare(strict_types=1);

namespace app\commands;

use app\models\Board;
use app\services\SyncService;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Trello <-> Google Drive sync commands.
 */
class SyncController extends Controller
{
    /**
     * Full sync of every enabled board: scans all cards/attachments and builds the Drive folder tree.
     * Run this once after adding boards in the admin panel, and periodically as a fallback to webhooks.
     */
    public function actionInitial(): int
    {
        $service = new SyncService();
        $boards = Board::find()->where(['enabled' => true])->all();

        if ($boards === []) {
            $this->stdout("No enabled boards found - add some in the admin panel first.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        foreach ($boards as $board) {
            $this->stdout("Syncing board \"{$board->name}\"... ");

            try {
                $service->syncBoard($board);
                $this->stdout("done\n", Console::FG_GREEN);
            } catch (\Throwable $e) {
                $this->stdout("failed: {$e->getMessage()}\n", Console::FG_RED);
                Yii::error($e, __METHOD__);
            }
        }

        return ExitCode::OK;
    }

    /** Syncs a single Trello card by id. Mainly useful for debugging. */
    public function actionCard(string $trelloCardId): int
    {
        (new SyncService())->syncCardById($trelloCardId);
        $this->stdout("Card $trelloCardId synced.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

}
