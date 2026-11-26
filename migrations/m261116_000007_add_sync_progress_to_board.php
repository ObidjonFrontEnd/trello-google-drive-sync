<?php

declare(strict_types=1);

use yii\db\Migration;

/**
 * Server-side sync progress for a board, so an in-progress sync survives a page reload and two
 * boards' syncs never block each other (each tick claims exactly one pending card atomically).
 */
class m261116_000007_add_sync_progress_to_board extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%board}}', 'sync_running', $this->boolean()->notNull()->defaultValue(false));
        $this->addColumn('{{%board}}', 'sync_total', $this->integer());
        $this->addColumn('{{%board}}', 'sync_done', $this->integer()->notNull()->defaultValue(0));
        $this->addColumn('{{%board}}', 'sync_pending_card_ids', $this->text());
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%board}}', 'sync_running');
        $this->dropColumn('{{%board}}', 'sync_total');
        $this->dropColumn('{{%board}}', 'sync_done');
        $this->dropColumn('{{%board}}', 'sync_pending_card_ids');
    }
}
