<?php

namespace white\rabo\smart\pay\models\forms;

use craft\commerce\models\payments\BasePaymentForm;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\PaymentBrandForce;

class RaboSmartPayOffsitePaymentForm extends BasePaymentForm
{
    public ?string $paymentBrand = null;

    public string $paymentBrandForce = PaymentBrandForce::FORCE_ONCE;

    public ?array $paymentBrandMetaData = null;
}
