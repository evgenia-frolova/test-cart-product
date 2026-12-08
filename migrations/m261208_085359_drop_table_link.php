<?php

use yii\db\Migration;

class m261208_085359_drop_table_link extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->dropTable('link');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        
    }
}
