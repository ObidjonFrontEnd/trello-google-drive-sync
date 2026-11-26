<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $trello_board_id
 * @property string $name
 * @property string|null $gdrive_folder_id
 * @property string|null $trello_webhook_id
 * @property bool $enabled
 * @property string|null $last_synced_at
 * @property string $created_at
 * @property string $updated_at
 * @property bool $sync_running
 * @property int|null $sync_total
 * @property int $sync_done
 * @property string|null $sync_pending_card_ids JSON-encoded array of Trello card ids left to process
 */
class Board extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%board}}';
    }

    public function rules(): array
    {
        return [
            [['trello_board_id', 'name'], 'required'],
            [['trello_board_id'], 'string', 'max' => 32],
            [['trello_board_id'], 'unique'],
            [['name', 'gdrive_folder_id'], 'string', 'max' => 255],
            [['enabled'], 'boolean'],
            [['last_synced_at', 'created_at', 'updated_at'], 'safe'],
        ];
    }
}
