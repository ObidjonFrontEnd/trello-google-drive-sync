<?php

declare(strict_types=1);

namespace app\services;

use app\components\GoogleDriveClient;
use app\components\TrelloClient;
use app\models\Board;
use app\models\Card;
use Yii;

/**
 * Live diagnostics: for each board, compares what Trello's cards say should be on Drive against
 * what is actually there, and reports anything sync silently missed (failed upload, a card that
 * was never synced, etc). Each check makes a fresh pass over Trello + Drive, so it's meant for the
 * admin "Диагностика" page, not something run automatically on every request.
 */
class SyncHealthService
{
    private TrelloClient $trello;
    private GoogleDriveClient $drive;
    private SyncService $sync;

    public function __construct()
    {
        $this->trello = Yii::$app->trello;
        $this->drive = Yii::$app->googleDrive;
        $this->sync = new SyncService();
    }

    /**
     * @return array{board: Board, expected: int, found: int, percent: int, missing: array<array{card: string, file: string, reason: string}>}
     */
    public function checkBoard(Board $board): array
    {
        $cardsByTrelloId = [];

        foreach (Card::find()->where(['board_id' => $board->id])->all() as $card) {
            $cardsByTrelloId[$card->trello_card_id] = $card;
        }

        $expected = 0;
        $found = 0;
        $missing = [];

        foreach ($this->trello->getCards($board->trello_board_id) as $trelloCard) {
            $attachments = $trelloCard['attachments'] ?? [];

            if ($attachments === []) {
                continue;
            }

            $card = $cardsByTrelloId[$trelloCard['id']] ?? null;

            if ($card === null || $card->gdrive_folder_id === null) {
                foreach ($attachments as $attachment) {
                    $expected++;
                    $missing[] = [
                        'card' => $trelloCard['name'],
                        'file' => $this->sync->attachmentFileName($attachment),
                        'reason' => 'карточка ещё не синхронизирована (нет папки на Drive)',
                    ];
                }

                continue;
            }

            $cardFiles = null; // one Drive list call per card, not one per attachment

            foreach ($attachments as $attachment) {
                $names = $this->expectedFileNames($attachment);

                if ($names === []) {
                    continue;
                }

                if ($cardFiles === null) {
                    try {
                        $cardFiles = array_column($this->drive->listFolderChildren($card->gdrive_folder_id), 'name');
                    } catch (\Throwable $e) {
                        $cardFiles = [];
                        Yii::error($e, __METHOD__);
                    }
                }

                foreach ($names as $name) {
                    $expected++;

                    if (in_array($name, $cardFiles, true)) {
                        $found++;
                    } else {
                        $missing[] = [
                            'card' => $card->name,
                            'file' => $name,
                            'reason' => 'нет в папке карточки на Drive',
                        ];
                    }
                }
            }
        }

        return [
            'board' => $board,
            'expected' => $expected,
            'found' => $found,
            'percent' => $expected === 0 ? 100 : (int) round($found / $expected * 100),
            'missing' => $missing,
        ];
    }

    /** File name(s) Drive should have for this attachment - a Drive-link mirrors every top-level child by name. */
    private function expectedFileNames(array $attachment): array
    {
        $driveLink = $this->sync->googleDriveLinkInfo($attachment['url'] ?? '');

        if ($driveLink !== null) {
            try {
                if ($driveLink['type'] === 'file') {
                    return [$this->drive->getFileMeta($driveLink['id'])['name']];
                }

                return array_column($this->drive->listFolderChildren($driveLink['id']), 'name');
            } catch (\Throwable $e) {
                Yii::error($e, __METHOD__);

                return [];
            }
        }

        if (!$this->sync->isDirectFile($attachment)) {
            return [];
        }

        return [$this->sync->attachmentFileName($attachment)];
    }
}
