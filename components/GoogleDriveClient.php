<?php

declare(strict_types=1);

namespace app\components;

use app\models\GoogleToken;
use Google\Client as GoogleClient;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use yii\base\Component;
use yii\base\InvalidConfigException;

/**
 * Thin wrapper around the Google Drive API v3, authenticated via OAuth as the Drive owner
 * (not a Service Account - Service Accounts have no storage quota and can't upload real files
 * into a personal My Drive, see https://developers.google.com/workspace/drive/api/guides/about-shareddrives).
 *
 * The owner authorizes once through the admin panel ("Подключить Google Drive" ->
 * GoogleOauthController), which stores a refresh token in the google_token table.
 */
class GoogleDriveClient extends Component
{
    public string $clientId = '';
    public string $clientSecret = '';
    public string $redirectUri = '';
    public string $rootFolderId = '';

    private GoogleClient $client;
    private Drive|null $drive = null;

    public function init(): void
    {
        parent::init();

        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new InvalidConfigException(
                'Google OAuth client is not configured (GOOGLE_OAUTH_CLIENT_ID / GOOGLE_OAUTH_CLIENT_SECRET).',
            );
        }

        if ($this->rootFolderId === '') {
            throw new InvalidConfigException('GOOGLE_DRIVE_ROOT_FOLDER_ID is not configured.');
        }

        $this->client = new GoogleClient();
        $this->client->setClientId($this->clientId);
        $this->client->setClientSecret($this->clientSecret);
        $this->client->setRedirectUri($this->redirectUri);
        $this->client->addScope(Drive::DRIVE);
        $this->client->addScope('email');
        $this->client->setAccessType('offline');
        $this->client->setPrompt('consent');
    }

    /** Exposed so GoogleOauthController can build the consent URL and exchange the auth code. */
    public function getOauthClient(): GoogleClient
    {
        return $this->client;
    }

    public function isConnected(): bool
    {
        return (GoogleToken::current())->refresh_token !== null;
    }

    private function drive(): Drive
    {
        if ($this->drive !== null) {
            return $this->drive;
        }

        $token = GoogleToken::current();

        if ($token->refresh_token === null) {
            throw new InvalidConfigException(
                'Google Drive is not connected yet - open the admin panel and click "Подключить Google Drive".',
            );
        }

        $expired = $token->expires_at === null || strtotime($token->expires_at) <= time();

        if ($expired) {
            $newToken = $this->client->fetchAccessTokenWithRefreshToken($token->refresh_token);

            if (isset($newToken['error'])) {
                throw new InvalidConfigException(
                    'Google refresh token is no longer valid (' . $newToken['error'] . '). Reconnect in the admin panel.',
                );
            }

            $token->access_token = $newToken['access_token'];
            $token->expires_at = date('Y-m-d H:i:s', time() + (int) $newToken['expires_in']);
            $token->save(false);
        }

        $this->client->setAccessToken([
            'access_token' => $token->access_token,
            'refresh_token' => $token->refresh_token,
        ]);

        return $this->drive = new Drive($this->client);
    }

    /** Finds a direct child folder by exact name, or creates it. Returns the folder id. */
    public function ensureFolder(string $parentId, string $name): string
    {
        $existing = $this->findChild($parentId, $name, true);

        if ($existing !== null) {
            return $existing;
        }

        $folder = new DriveFile([
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
            'parents' => [$parentId],
        ]);

        $created = $this->drive()->files->create($folder, ['fields' => 'id']);

        return $created->getId();
    }

    /** Renames a folder/file in place (used when a card's status tag changes). */
    public function rename(string $fileId, string $newName): void
    {
        $this->drive()->files->update($fileId, new DriveFile(['name' => $newName]));
    }

    /** Finds a direct child (file or folder) by exact name. */
    public function findChild(string $parentId, string $name, bool $foldersOnly = false): string|null
    {
        // Backslash must be escaped first, otherwise a name ending in "\" breaks the query
        // (the backslash would end up escaping the closing quote instead of itself).
        $escapedName = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
        $q = sprintf(
            "'%s' in parents and name = '%s' and trashed = false",
            $parentId,
            $escapedName,
        );

        if ($foldersOnly) {
            $q .= " and mimeType = 'application/vnd.google-apps.folder'";
        }

        $result = $this->drive()->files->listFiles([
            'q' => $q,
            'fields' => 'files(id, name)',
            'pageSize' => 1,
        ]);

        $files = $result->getFiles();

        return $files === [] ? null : $files[0]->getId();
    }

    public function uploadFile(string $parentId, string $name, string $contents, string $mimeType): string
    {
        $file = new DriveFile([
            'name' => $name,
            'parents' => [$parentId],
        ]);

        $created = $this->drive()->files->create($file, [
            'data' => $contents,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id',
        ]);

        return $created->getId();
    }

    /** Moves an existing file into a (possibly different) parent folder. */
    public function moveToParent(string $fileId, string $newParentId, string $previousParentId): void
    {
        $this->drive()->files->update($fileId, new DriveFile(), [
            'addParents' => $newParentId,
            'removeParents' => $previousParentId,
            'fields' => 'id, parents',
        ]);
    }

    public function deleteFile(string $fileId): void
    {
        $this->drive()->files->delete($fileId);
    }

    /** Moves a file to the owner's Drive trash so it can be restored. */
    public function trashFile(string $fileId): void
    {
        $this->drive()->files->update($fileId, new DriveFile(['trashed' => true]), ['fields' => 'id, trashed']);
    }

    /** Metadata for a file/folder the connected account can at least view (e.g. a link pasted into a Trello card). */
    public function getFileMeta(string $fileId): array
    {
        $file = $this->drive()->files->get($fileId, ['fields' => 'id, name, mimeType']);

        return ['id' => $file->getId(), 'name' => $file->getName(), 'mimeType' => $file->getMimeType()];
    }

    /** Returns the MD5 checksum for a binary file, or null when Drive has no checksum. */
    public function getMd5Checksum(string $fileId): string|null
    {
        $file = $this->drive()->files->get($fileId, ['fields' => 'id, md5Checksum']);

        return $file->getMd5Checksum();
    }

    /** Server-side copy of a file the connected account can view into a folder it owns/can edit. */
    public function copyFile(string $sourceFileId, string $destParentId, string $name): string
    {
        $copy = new DriveFile(['name' => $name, 'parents' => [$destParentId]]);
        $created = $this->drive()->files->copy($sourceFileId, $copy, ['fields' => 'id']);

        return $created->getId();
    }

    /** All direct children (files and sub-folders) of a folder, for mirroring an external shared folder. */
    public function listFolderChildren(string $folderId): array
    {
        $children = [];
        $pageToken = null;

        do {
            $result = $this->drive()->files->listFiles([
                'q' => sprintf("'%s' in parents and trashed = false", $folderId),
                'fields' => 'nextPageToken, files(id, name, mimeType, md5Checksum, createdTime)',
                'pageSize' => 1000,
                'pageToken' => $pageToken,
            ]);

            foreach ($result->getFiles() as $file) {
                $children[] = [
                    'id' => $file->getId(),
                    'name' => $file->getName(),
                    'mimeType' => $file->getMimeType(),
                    'md5Checksum' => $file->getMd5Checksum(),
                    'createdTime' => $file->getCreatedTime(),
                ];
            }

            $pageToken = $result->getNextPageToken();
        } while ($pageToken !== null);

        return $children;
    }
}
