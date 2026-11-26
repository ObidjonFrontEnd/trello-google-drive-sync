<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Single-row store for the Google OAuth token used to act on behalf of the Drive account owner.
 *
 * @property int $id
 * @property string|null $account_email
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property string|null $expires_at
 * @property string $updated_at
 */
class GoogleToken extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%google_token}}';
    }

    /** There is only ever one row - the current connection. */
    public static function current(): self
    {
        return static::findOne(1) ?? new self(['id' => 1]);
    }
}
