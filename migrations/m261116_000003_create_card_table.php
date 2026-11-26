<?php

declare(strict_types=1);

use yii\db\Migration;

class m261116_000003_create_card_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%card}}', [
            'id' => $this->primaryKey(),
            'board_id' => $this->integer()->notNull(),
            'trello_card_id' => $this->string(32)->notNull()->unique(),
            'trello_list_id' => $this->string(32)->notNull(),
            'list_name' => $this->string(255)->notNull(),
            // Year/month folder, fixed forever from the card's creation date, e.g. "2026-11"
            'year_month' => $this->string(7)->notNull(),
            'name' => $this->string(255)->notNull(),
            'closed' => $this->boolean()->notNull()->defaultValue(false),
            // Null until the card gets its first attachment/link (folder is created lazily)
            'gdrive_folder_id' => $this->string(128),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
        ]);

        $this->createIndex('idx-card-board_id', '{{%card}}', 'board_id');

        $this->addForeignKey(
            'fk-card-board_id',
            '{{%card}}',
            'board_id',
            '{{%board}}',
            'id',
            'CASCADE',
        );
    }

    public function safeDown(): void
    {
        $this->dropForeignKey('fk-card-board_id', '{{%card}}');
        $this->dropTable('{{%card}}');
    }
}
