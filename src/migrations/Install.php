<?php

namespace white\rabo\smart\pay\migrations;

use craft\db\Migration;

class Install extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp(): void
    {
        if (!$this->db->tableExists('{{%commerce_rabo_smart_pay_access_tokens}}')) {
            $this->createTable('{{%commerce_rabo_smart_pay_access_tokens}}', [
                'id' => $this->primaryKey(),
                'token' => $this->text()->notNull(),
                'validUntil' => $this->dateTime()->notNull(),
                'duration' => $this->integer()->notNull(),
            ]);
        }
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): void
    {
        $this->dropTableIfExists('{{%commerce_rabo_smart_pay_access_tokens}}');
    }
}
