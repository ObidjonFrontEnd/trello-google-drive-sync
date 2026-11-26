<?php

declare(strict_types=1);

namespace app\components;

use GuzzleHttp\Client;
use yii\base\Component;
use yii\base\InvalidConfigException;

/**
 * Thin wrapper around the Trello REST API (https://developer.atlassian.com/cloud/trello/rest/).
 * Authenticates with a single account's API key + token (see .env TRELLO_KEY / TRELLO_TOKEN).
 */
class TrelloClient extends Component
{
    public string $key = '';
    public string $token = '';
    public string $apiSecret = '';
    public string $webhookCallbackUrl = '';

    private Client $http;

    public function init(): void
    {
        parent::init();

        if ($this->key === '' || $this->token === '') {
            throw new InvalidConfigException('Trello API key/token are not configured (TRELLO_KEY / TRELLO_TOKEN).');
        }

        $this->http = new Client(['base_uri' => 'https://api.trello.com/1/']);
    }

    /** All boards visible to the configured account. */
    public function getMyBoards(): array
    {
        return $this->request('GET', 'members/me/boards', [
            'fields' => 'id,name,closed',
        ]);
    }

    public function getLists(string $boardId): array
    {
        return $this->request('GET', "boards/$boardId/lists", [
            'fields' => 'id,name,closed',
            'filter' => 'all',
        ]);
    }

    /** All cards on a board, including archived/closed ones, with attachments inlined. */
    public function getCards(string $boardId): array
    {
        return $this->request('GET', "boards/$boardId/cards", [
            'filter' => 'all',
            'fields' => 'id,name,idList,closed,dateLastActivity',
            'attachments' => 'true',
            'attachment_fields' => 'id,name,url,isUpload,mimeType',
        ]);
    }

    /** Includes the card's list name directly (list=true) so callers don't need a separate getLists() round trip. */
    public function getCard(string $cardId): array
    {
        return $this->request('GET', "cards/$cardId", [
            'fields' => 'id,name,idList,idBoard,closed,dateLastActivity',
            'attachments' => 'true',
            'attachment_fields' => 'id,name,url,isUpload,mimeType',
            'list' => 'true',
            'list_fields' => 'name',
        ]);
    }

    /** The card's creation timestamp, derived from the first part of its Trello id (Mongo ObjectId). */
    public function getCardCreatedAt(string $cardId): \DateTimeImmutable
    {
        $timestamp = hexdec(substr($cardId, 0, 8));

        return (new \DateTimeImmutable())->setTimestamp($timestamp);
    }

    public function downloadAttachment(string $url): string
    {
        $response = $this->http->get($url, [
            'headers' => [
                'Authorization' => sprintf(
                    'OAuth oauth_consumer_key="%s", oauth_token="%s"',
                    $this->key,
                    $this->token,
                ),
            ],
        ]);

        return (string) $response->getBody();
    }

    /** Registers (or re-registers) a webhook on the given model (typically a board id) for real-time sync. */
    public function createWebhook(string $modelId): array
    {
        return $this->request('POST', 'webhooks', [
            'description' => 'Trello <-> Google Drive sync',
            'callbackURL' => $this->webhookCallbackUrl,
            'idModel' => $modelId,
        ]);
    }

    public function deleteWebhook(string $webhookId): void
    {
        $this->request('DELETE', "webhooks/$webhookId");
    }

    /**
     * Validates the X-Trello-Webhook header per Trello's HMAC-SHA1 scheme:
     * base64(hmac_sha1(rawBody + callbackURL, apiSecret)).
     */
    public function verifyWebhookSignature(string $rawBody, string $signatureHeader): bool
    {
        if ($this->apiSecret === '' || $signatureHeader === '') {
            return false;
        }

        $expected = base64_encode(
            hash_hmac('sha1', $rawBody . $this->webhookCallbackUrl, $this->apiSecret, true),
        );

        return hash_equals($expected, $signatureHeader);
    }

    private function request(string $method, string $path, array $query = []): array
    {
        $query['key'] = $this->key;
        $query['token'] = $this->token;

        $attempt = 0;

        while (true) {
            try {
                $response = $this->http->request($method, $path, ['query' => $query]);
                $body = (string) $response->getBody();

                return $body === '' ? [] : json_decode($body, true);
            } catch (\GuzzleHttp\Exception\ClientException $e) {
                $status = $e->getResponse()?->getStatusCode();

                // Trello's rate limit (100 req/10s per key) - several boards syncing at once can
                // hit this; back off and retry rather than failing the card outright.
                if ($status !== 429 || $attempt >= 3) {
                    throw $e;
                }

                $retryAfter = (float) ($e->getResponse()->getHeaderLine('Retry-After') ?: 0);
                usleep((int) (max($retryAfter, 0.5 * ($attempt + 1)) * 1_000_000));
                $attempt++;
            }
        }
    }
}
