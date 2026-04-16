<?php

namespace white\rabo\smart\pay\records;

use craft\db\ActiveRecord;

/**
 * @property string $token
 * @property \DateTime $validUntil
 * @property int $duration
 */
class AccessToken extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName(): string
    {
        return '{{%commerce_rabo_smart_pay_access_tokens}}';
    }
}
