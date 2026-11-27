<?php

declare(strict_types=1);

namespace app\services;

use app\components\GoogleDriveClient;
use app\components\TrelloClient;
use app\models\Board;
use app\models\Card;
use app\models\FileVersion;
use GuzzleHttp\Client as HttpClient;
use Yii;

/**
 * Core sync logic: Trello board/card/attachment state -> Google Drive folder structure.
 * See CLAUDE.md for the full spec this implements.
 */
class SyncService
{
    /** Extensions that are always treated as a direct downloadable file (skip the HEAD lookup). */
    private const DIRECT_FILE_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'rtf',
        'zip', 'rar', '7z',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp',
        'mp4', 'mov', 'avi', 'mkv', 'mp3', 'wav',
    ];

    private TrelloClient $trello;
    private GoogleDriveClient $drive;
    private HttpClient $http;

    public function __construct()
    {
        $this->trello = Yii::$app->trello;
        $this->drive = Yii::$app->googleDrive;
        $this->http = new HttpClient(['timeout' => 10]);
    }

    public function syncBoard(Board $board): void
    {
        if ($board->gdrive_folder_id === null) {
            $board->gdrive_folder_id = $this->drive->ensureFolder($this->drive->rootFolderId, $board->name);
            $board->save(false);
        }

        $lists = [];

        foreach ($this->trello->getLists($board->trello_board_id) as $list) {
            $lists[$list['id']] = $list['name'];
        }

        foreach ($this->trello->getCards($board->trello_board_id) as $trelloCard) {
            $trelloCard['listName'] = $lists[$trelloCard['idList']] ?? $trelloCard['idList'];

            try {
                $this->syncCard($board, $trelloCard);
            } catch (\Throwable $e) {
                // One broken card shouldn't abort the rest of the board's sync.
                Yii::error($e, __METHOD__);
            }
        }

        $board->last_synced_at = date('Y-m-d H:i:s');
        $board->save(false);
    }

    public function syncCardById(string $trelloCardId): void
    {
        $trelloCard = $this->trello->getCard($trelloCardId);
        $board = Board::findOne(['trello_board_id' => $trelloCard['idBoard']]);

        if ($board === null || !$board->enabled) {
            return;
        }

        // getCard() already embeds the list (list=true), so no separate getLists() round trip
        // is needed here - this runs once per card via sync-tick, so that call adds up fast.
        $trelloCard['listName'] = $trelloCard['list']['name'] ?? $trelloCard['idList'];

        if ($board->gdrive_folder_id === null) {
            $board->gdrive_folder_id = $this->drive->ensureFolder($this->drive->rootFolderId, $board->name);
            $board->save(false);
        }

        $this->syncCard($board, $trelloCard);
    }

    private function syncCard(Board $board, array $trelloCard): void
    {
        $card = Card::findOne(['trello_card_id' => $trelloCard['id']]);
        $isNew = $card === null;

        if ($isNew) {
            $card = new Card();
            $card->trello_card_id = $trelloCard['id'];
            $card->board_id = $board->id;
            $card->year_month = $this->trello->getCardCreatedAt($trelloCard['id'])->format('Y-m');
        }

        $previousFolderName = $isNew ? null : $card->folderName();

        $card->trello_list_id = $trelloCard['idList'];
        $card->list_name = $trelloCard['listName'];
        $card->name = $trelloCard['name'];
        $card->closed = (bool) $trelloCard['closed'];

        $attachments = $trelloCard['attachments'] ?? [];

        if ($attachments === [] && $card->gdrive_folder_id === null) {
            // Spec: a card folder is only created once it has its first attachment/link.
            $card->save(false);

            return;
        }

        if ($card->gdrive_folder_id === null) {
            $monthFolderId = $this->ensureYearMonthFolder($board->gdrive_folder_id, $card->year_month);
            $card->gdrive_folder_id = $this->drive->ensureFolder($monthFolderId, $card->folderName());
        } elseif ($previousFolderName !== null && $previousFolderName !== $card->folderName()) {
            $this->drive->rename($card->gdrive_folder_id, $card->folderName());
        }

        $card->save(false);

        $linkLines = [];

        foreach ($attachments as $attachment) {
            $driveLink = $this->googleDriveLinkInfo($attachment['url'] ?? '');

            if ($driveLink !== null) {
                try {
                    $this->syncGoogleDriveLink($card, $driveLink);
                } catch (\Throwable $e) {
                    Yii::error($e, __METHOD__);
                    $linkLines[] = sprintf(
                        '%s: %s (не удалось скопировать с Google Drive: %s)',
                        $attachment['name'],
                        $attachment['url'],
                        $e->getMessage(),
                    );
                }

                continue;
            }

            if ($this->isDirectFile($attachment)) {
                $this->syncFileAttachment($card, $attachment);
            } else {
                $linkLines[] = sprintf('%s: %s', $attachment['name'], $attachment['url']);
            }
        }

        $this->syncLinksFile($card, $linkLines);
    }

    private function ensureYearMonthFolder(string $boardFolderId, string $yearMonth): string
    {
        [$year, $month] = explode('-', $yearMonth);

        $monthNames = [
            '01' => 'Январь', '02' => 'Февраль', '03' => 'Март', '04' => 'Апрель',
            '05' => 'Май', '06' => 'Июнь', '07' => 'Июль', '08' => 'Август',
            '09' => 'Сентябрь', '10' => 'Октябрь', '11' => 'Ноябрь', '12' => 'Декабрь',
        ];

        $yearFolderId = $this->drive->ensureFolder($boardFolderId, $year);

        return $this->drive->ensureFolder($yearFolderId, $monthNames[$month] ?? $month);
    }

    public function isDirectFile(array $attachment): bool
    {
        if ($attachment['isUpload'] ?? false) {
            return true;
        }

        $url = $attachment['url'] ?? '';
        $extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));

        if (in_array($extension, self::DIRECT_FILE_EXTENSIONS, true)) {
            return true;
        }

        if ($extension !== '') {
            // Has *some* extension but not a known one - don't guess further, treat as a web page.
            return false;
        }

        try {
            $response = $this->http->head($url);
            $contentType = $response->getHeaderLine('Content-Type');

            return $contentType !== '' && !str_starts_with($contentType, 'text/html');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Recognizes a Trello attachment link that actually points at Google Drive (a shared file
     * or folder, e.g. pasted as "usp=sharing") so its contents get copied instead of just logged
     * in links.txt.
     */
    public function googleDriveLinkInfo(string $url): array|null
    {
        if (!str_contains($url, 'drive.google.com')) {
            return null;
        }

        if (preg_match('~/drive/folders/([a-zA-Z0-9_-]+)~', $url, $m) === 1) {
            return ['type' => 'folder', 'id' => $m[1]];
        }

        if (preg_match('~/file/d/([a-zA-Z0-9_-]+)~', $url, $m) === 1) {
            return ['type' => 'file', 'id' => $m[1]];
        }

        if (preg_match('~[?&]id=([a-zA-Z0-9_-]+)~', $url, $m) === 1) {
            try {
                $meta = $this->drive->getFileMeta($m[1]);
            } catch (\Throwable) {
                return null;
            }

            $isFolder = $meta['mimeType'] === 'application/vnd.google-apps.folder';

            return ['type' => $isFolder ? 'folder' : 'file', 'id' => $m[1]];
        }

        return null;
    }

    /** Copies a linked Google Drive file, or mirrors a whole shared folder (recursively), into the card's folder. */
    private function syncGoogleDriveLink(Card $card, array $info): void
    {
        if ($info['type'] === 'file') {
            $meta = $this->drive->getFileMeta($info['id']);
            $this->copyGoogleDriveFileIfMissing($info['id'], $meta['name'], $meta['mimeType'], $card->gdrive_folder_id);

            return;
        }

        $this->mirrorGoogleDriveFolder($info['id'], $card->gdrive_folder_id);
    }

    private function mirrorGoogleDriveFolder(string $sourceFolderId, string $destParentId): void
    {
        foreach ($this->drive->listFolderChildren($sourceFolderId) as $child) {
            if ($child['mimeType'] === 'application/vnd.google-apps.folder') {
                $subFolderId = $this->drive->ensureFolder($destParentId, $child['name']);
                $this->mirrorGoogleDriveFolder($child['id'], $subFolderId);

                continue;
            }

            $this->copyGoogleDriveFileIfMissing($child['id'], $child['name'], $child['mimeType'], $destParentId);
        }
    }

    /** Idempotent: a file already copied by name stays untouched on re-sync (one-way mirror, not Trello versioning). */
    private function copyGoogleDriveFileIfMissing(string $sourceFileId, string $name, string $mimeType, string $destParentId): void
    {
        if ($mimeType === 'application/vnd.google-apps.folder' || $this->drive->findChild($destParentId, $name) !== null) {
            return;
        }

        $this->drive->copyFile($sourceFileId, $destParentId, $name);
    }

    public function attachmentFileName(array $attachment): string
    {
        return $attachment['name'] !== ''
            ? $attachment['name']
            : basename(parse_url($attachment['url'], PHP_URL_PATH) ?? 'file');
    }

    private function syncFileAttachment(Card $card, array $attachment): void
    {
        $fileName = $this->attachmentFileName($attachment);

        $current = FileVersion::findOne([
            'card_id' => $card->id,
            'file_name' => $fileName,
            'version_index' => 0,
        ]);

        if ($current !== null && $current->trello_attachment_id === $attachment['id']) {
            // Already synced, nothing changed.
            return;
        }

        $contents = $this->trello->downloadAttachment($attachment['url']);
        $mimeType = $attachment['mimeType'] ?: 'application/octet-stream';

        if ($current !== null) {
            $currentChecksum = $this->drive->getMd5Checksum($current->gdrive_file_id);

            if ($currentChecksum !== null && hash_equals($currentChecksum, md5($contents))) {
                $current->trello_attachment_id = $attachment['id'];
                $current->save(false);

                return;
            }

            $this->archiveOldVersion($card, $current);
        }

        $newFileId = $this->drive->uploadFile($card->gdrive_folder_id, $fileName, $contents, $mimeType);

        $version = new FileVersion();
        $version->card_id = $card->id;
        $version->trello_attachment_id = $attachment['id'];
        $version->file_name = $fileName;
        $version->gdrive_file_id = $newFileId;
        $version->version_index = 0;
        $version->save(false);
    }

    private function archiveOldVersion(Card $card, FileVersion $old): void
    {
        $nextIndex = (int) (FileVersion::find()
            ->where(['card_id' => $card->id, 'file_name' => $old->file_name])
            ->andWhere(['>', 'version_index', 0])
            ->max('version_index') ?? 0) + 1;

        $oldFolderId = $this->drive->ensureFolder($card->gdrive_folder_id, 'OLD');

        $pathInfo = pathinfo($old->file_name);
        $archivedName = isset($pathInfo['extension'])
            ? sprintf('%s_v%d.%s', $pathInfo['filename'], $nextIndex, $pathInfo['extension'])
            : sprintf('%s_v%d', $old->file_name, $nextIndex);

        $this->drive->moveToParent($old->gdrive_file_id, $oldFolderId, $card->gdrive_folder_id);
        $this->drive->rename($old->gdrive_file_id, $archivedName);

        $old->version_index = $nextIndex;
        $old->save(false);
    }

    private function syncLinksFile(Card $card, array $linkLines): void
    {
        $existingId = $this->drive->findChild($card->gdrive_folder_id, 'links.txt');

        if ($linkLines === []) {
            return;
        }

        $content = implode("\n", $linkLines) . "\n";

        if ($existingId !== null) {
            $this->drive->deleteFile($existingId);
        }

        $this->drive->uploadFile($card->gdrive_folder_id, 'links.txt', $content, 'text/plain');
    }
}
