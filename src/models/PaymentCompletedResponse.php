<?php

namespace white\rabo\smart\pay\models;

use Craft;
use craft\commerce\base\RequestResponseInterface;
use craft\commerce\models\Transaction;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\response\PaymentCompletedResponse as RaboPaymentCompletedResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class PaymentCompletedResponse implements RequestResponseInterface
{
    protected RaboPaymentCompletedResponse $response;
    protected Transaction $transaction;

    public function __construct(RaboPaymentCompletedResponse $response, Transaction $transaction)
    {
        $this->response = $response;
        $this->transaction = $transaction;
    }

    public function isSuccessful(): bool
    {
        return $this->response->getStatus() === 'COMPLETED';
    }

    public function isProcessing(): bool
    {
        return $this->response->getStatus() === 'IN_PROGRESS';
    }

    public function isRedirect(): bool
    {
        return false;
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
        return '';
    }

    public function getTransactionReference(): string
    {
        return $this->transaction->reference;
    }

    public function getCode(): string
    {
        return '';
    }

    public function getData(): mixed
    {
        return [
            'status' => $this->response->getStatus(),
            'merchantOrderId' => $this->response->getOrderID(),
        ];
    }

    public function getMessage(): string
    {
        return match ($this->response->getStatus()) {
            'COMPLETED' => Craft::t('commerce-rabo-smart-pay', 'Payment completed'),
            'EXPIRED' => Craft::t('commerce-rabo-smart-pay', 'The payment expired. Please try again.'),
            'CANCELLED' => Craft::t('commerce-rabo-smart-pay', 'The payment was cancelled.'),
            default => '',
        };
    }

    public function redirect(): void
    {
        Craft::$app->getResponse()->redirect($this->getRedirectUrl())->send();
    }
}
