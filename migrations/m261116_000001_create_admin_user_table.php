<?php

declare(strict_types=1);

use yii\db\Migration;

class m261116_000001_create_admin_user_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%admin_user}}', [
            'id' => $this->primaryKey(),
            'username' => $this->string(64)->notNull()->unique(),
            'password_hash' => $this->string(255)->notNull(),
            'auth_key' => $this->string(32)->notNull(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
        ]);

        $username = $_ENV['ADMIN_USERNAME'] ?? 'admin';
        $password = $_ENV['ADMIN_PASSWORD'] ?? null;

        if ($password) {
            $this->insert('{{%admin_user}}', [
                'username' => $username,
                'password_hash' => Yii::$app->security->generatePasswordHash($password),
                'auth_key' => Yii::$app->security->generateRandomString(),
            ]);
        }
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%admin_user}}');
    }
}
