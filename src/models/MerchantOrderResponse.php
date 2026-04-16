<?php

namespace white\rabo\smart\pay\models;

use Craft;
use craft\commerce\base\RequestResponseInterface;
use craft\commerce\models\Transaction;
use craft\helpers\Json;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\request\MerchantOrder;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\response\MerchantOrderResponse as RaboMerchantOrderResponse;

class MerchantOrderResponse implements RequestResponseInterface
{
    protected RaboMerchantOrderResponse $response;
    protected Transaction $transaction;
    protected MerchantOrder $merchantOrder;

    public function __construct(RaboMerchantOrderResponse $response, Transaction $transaction, MerchantOrder $merchantOrder)
    {
        $this->response = $response;
        $this->transaction = $transaction;
        $this->merchantOrder = $merchantOrder;
    }

    public function isSuccessful(): bool
    {
        return false;
    }

    public function isProcessing(): bool
    {
        return false;
    }

    public function isRedirect(): bool
    {
        return $this->response->getRedirectUrl() !== null;
    }

    public function getRedirectMethod(): string
    {
        return 'GET';
    }

    public function getRedirectData(): array
    {
        return [];
    }

    public function getRedirectUrl(): string
    {
        return $this->response->getRedirectUrl();
    }

    public function getTransactionReference(): string
    {
        return $this->response->getOmnikassaOrderId();
    }

    public function getCode(): string
    {
        return '';
    }

    public function getData(): mixed
    {
        return [
            'redirectUrl' => $this->response->getRedirectUrl(),
            'omnikassaOrderId' => $this->response->getOmnikassaOrderId(),
        ];
    }

    public function getMessage(): string
    {
        return Json::encode($this->merchantOrder->jsonSerialize());
    }

    public function redirect(): void
    {
        Craft::$app->getResponse()->redirect($this->getRedirectUrl())->send();
    }
}
