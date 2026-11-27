<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $board_id
 * @property Board|null $board
 * @property string $trello_card_id
 * @property string $trello_list_id
 * @property string $list_name
 * @property string $year_month
 * @property string $name
 * @property bool $closed
 * @property string|null $gdrive_folder_id
 * @property string $created_at
 * @property string $updated_at
 */
class Card extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%card}}';
    }

    public function getBoard(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Board::class, ['id' => 'board_id']);
    }

    public function getFileVersions(): \yii\db\ActiveQuery
    {
        return $this->hasMany(FileVersion::class, ['card_id' => 'id']);
    }

    /** "[Status Tag] Card Name" - the folder name as it should appear on Drive. */
    public function folderName(): string
    {
        $tag = $this->closed ? 'Архив' : $this->list_name;

        return sprintf('[%s] %s', $tag, $this->name);
    }
}
