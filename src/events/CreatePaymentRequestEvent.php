<?php

namespace white\rabo\smart\pay\events;

use craft\commerce\models\Transaction;
use yii\base\Event;

class CreatePaymentRequestEvent extends Event
{
    public array $request = [];

    public Transaction $transaction;
}
