<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $card_id
 * @property string|null $trello_attachment_id
 * @property string $file_name
 * @property string $gdrive_file_id
 * @property int $version_index
 * @property string $created_at
 */
class FileVersion extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%file_version}}';
    }

    public function getCard(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Card::class, ['id' => 'card_id']);
    }
}
