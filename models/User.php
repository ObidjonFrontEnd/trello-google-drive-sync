<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveRecord;
use yii\web\IdentityInterface;

/**
 * Admin panel user, backed by the admin_user table.
 *
 * @property int $id
 * @property string $username
 * @property string $password_hash
 * @property string $auth_key
 * @property string $created_at
 * @property-read string $passwordHash
 */
class User extends ActiveRecord implements IdentityInterface
{
    public static function tableName(): string
    {
        return '{{%admin_user}}';
    }

    public static function findIdentity($id): self|null
    {
        return static::findOne($id);
    }

    public static function findIdentityByAccessToken($token, $type = null): self|null
    {
        return null;
    }

    public static function findByUsername(string $username): self|null
    {
        return static::findOne(['username' => $username]);
    }

    public function getId(): int|string
    {
        return $this->id;
    }

    public function getAuthKey(): string|null
    {
        return $this->auth_key;
    }

    public function validateAuthKey($authKey): bool
    {
        return $this->auth_key === $authKey;
    }

    public function getPasswordHash(): string
    {
        return $this->password_hash;
    }
}
