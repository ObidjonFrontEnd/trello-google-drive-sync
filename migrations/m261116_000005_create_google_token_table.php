<?php

declare(strict_types=1);

use yii\db\Migration;

class m261116_000005_create_google_token_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%google_token}}', [
            'id' => $this->primaryKey(),
            'account_email' => $this->string(255),
            'access_token' => $this->text(),
            'refresh_token' => $this->text(),
            'expires_at' => $this->timestamp(),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%google_token}}');
    }
}
