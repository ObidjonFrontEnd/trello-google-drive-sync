<?php

declare(strict_types=1);

use yii\db\Migration;

class m261116_000006_add_webhook_id_to_board extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%board}}', 'trello_webhook_id', $this->string(32));
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%board}}', 'trello_webhook_id');
    }
}
