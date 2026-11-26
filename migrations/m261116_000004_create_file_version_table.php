<?php

declare(strict_types=1);

use yii\db\Migration;

class m261116_000004_create_file_version_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%file_version}}', [
            'id' => $this->primaryKey(),
            'card_id' => $this->integer()->notNull(),
            'trello_attachment_id' => $this->string(32),
            'file_name' => $this->string(255)->notNull(),
            'gdrive_file_id' => $this->string(128)->notNull(),
            // 0 = current/live file in the card folder, 1..n = archived copy in OLD/ (file_name_v{n})
            'version_index' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
        ]);

        $this->createIndex('idx-file_version-card_id', '{{%file_version}}', 'card_id');
        $this->createIndex(
            'idx-file_version-card_id-file_name',
            '{{%file_version}}',
            ['card_id', 'file_name'],
        );

        $this->addForeignKey(
            'fk-file_version-card_id',
            '{{%file_version}}',
            'card_id',
            '{{%card}}',
            'id',
            'CASCADE',
        );
    }

    public function safeDown(): void
    {
        $this->dropForeignKey('fk-file_version-card_id', '{{%file_version}}');
        $this->dropTable('{{%file_version}}');
    }
}
