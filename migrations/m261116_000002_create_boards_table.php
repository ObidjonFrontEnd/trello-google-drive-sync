<?php

declare(strict_types=1);

use yii\db\Migration;

class m261116_000002_create_boards_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%board}}', [
            'id' => $this->primaryKey(),
            'trello_board_id' => $this->string(32)->notNull()->unique(),
            'name' => $this->string(255)->notNull(),
            'gdrive_folder_id' => $this->string(128),
            'enabled' => $this->boolean()->notNull()->defaultValue(true),
            'last_synced_at' => $this->timestamp(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%board}}');
    }
}
