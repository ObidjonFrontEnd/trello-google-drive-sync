<?php

declare(strict_types=1);

namespace app\services;

use app\components\GoogleDriveClient;
use app\models\Card;
use app\models\FileVersion;
use Yii;
use yii\base\InvalidConfigException;

class DuplicateFileService
{
    private GoogleDriveClient $_drive;

    public function __construct()
    {
        $drive = Yii::$app->get('googleDrive');

        if (!$drive instanceof GoogleDriveClient) {
            throw new InvalidConfigException('Google Drive client is not configured.');
        }

        $this->_drive = $drive;
    }

    /** Lists duplicate files in card roots, excluding generated links and OLD version folders. */
    public function scan(): array
    {
        $groups = [];
        $cards = Card::find()
            ->where(['not', ['gdrive_folder_id' => null]])
            ->with('board')
            ->orderBy(['id' => SORT_ASC])
            ->all();

        foreach ($cards as $card) {
            $protectedIds = FileVersion::find()
                ->select('gdrive_file_id')
                ->where(['card_id' => $card->id, 'version_index' => 0])
                ->column();

            foreach (
                self::groupFilesByChecksum(
                    $this->_drive->listFolderChildren($card->gdrive_folder_id),
                    $protectedIds,
                ) as $duplicateGroup
            ) {
                $groups[] = [
                    'boardName' => $card->board->name,
                    'cardName' => $card->folderName(),
                    'keep' => $duplicateGroup['keep'],
                    'duplicates' => $duplicateGroup['duplicates'],
                ];
            }
        }

        return $groups;
    }

    /**
     * Groups exact-content duplicates. A file referenced as a current version is protected;
     * otherwise the oldest file is kept.
     */
    public static function groupFilesByChecksum(array $files, array $protectedFileIds): array
    {
        $protected = array_fill_keys($protectedFileIds, true);
        $filesByChecksum = [];

        foreach ($files as $file) {
            $checksum = $file['md5Checksum'] ?? null;

            if (
                $checksum === null
                || $checksum === ''
                || $file['mimeType'] === 'application/vnd.google-apps.folder'
                || strcasecmp($file['name'], 'links.txt') === 0
            ) {
                continue;
            }

            $filesByChecksum[strtolower($checksum)][] = $file;
        }

        $groups = [];

        foreach ($filesByChecksum as $checksum => $sameContentFiles) {
            if (count($sameContentFiles) < 2) {
                continue;
            }

            usort($sameContentFiles, static fn(array $a, array $b): int => [
                $a['createdTime'] ?? '',
                $a['id'],
            ] <=> [
                $b['createdTime'] ?? '',
                $b['id'],
            ]);

            $trackedFiles = array_values(array_filter(
                $sameContentFiles,
                static fn(array $file): bool => isset($protected[$file['id']]),
            ));
            $keep = $trackedFiles[0] ?? $sameContentFiles[0];
            $duplicates = [];

            foreach ($sameContentFiles as $file) {
                if ($file['id'] === $keep['id']) {
                    continue;
                }

                $duplicates[] = [
                    'file' => $file,
                    'removable' => !isset($protected[$file['id']]),
                ];
            }

            $groups[] = [
                'checksum' => $checksum,
                'keep' => $keep,
                'duplicates' => $duplicates,
            ];
        }

        return $groups;
    }

    /** Moves selected, still-duplicate, untracked files to Drive trash. */
    public function trashSelected(array $fileIds): array
    {
        $selectedIds = [];

        foreach ($fileIds as $fileId) {
            if (!is_string($fileId) || $fileId === '') {
                throw new \InvalidArgumentException('Некорректный список файлов.');
            }

            $selectedIds[$fileId] = true;
        }

        if ($selectedIds === []) {
            throw new \InvalidArgumentException('Выбери хотя бы один файл для перемещения в Корзину.');
        }

        $removableIds = [];

        foreach ($this->scan() as $group) {
            foreach ($group['duplicates'] as $duplicate) {
                if ($duplicate['removable']) {
                    $removableIds[$duplicate['file']['id']] = true;
                }
            }
        }

        $staleIds = array_diff_key($selectedIds, $removableIds);

        if ($staleIds !== []) {
            throw new \InvalidArgumentException('Список дублей изменился. Обнови проверку и попробуй снова.');
        }

        $trashed = 0;
        $failed = 0;

        foreach (array_keys($selectedIds) as $fileId) {
            try {
                $this->_drive->trashFile($fileId);
                $trashed++;
            } catch (\Throwable $e) {
                Yii::error($e, __METHOD__);
                $failed++;
            }
        }

        return ['trashed' => $trashed, 'failed' => $failed];
    }
}
