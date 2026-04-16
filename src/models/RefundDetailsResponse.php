<?php

namespace white\rabo\smart\pay\models;

use Craft;
use craft\commerce\base\RequestResponseInterface;
use craft\commerce\models\Transaction;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\response\RefundDetailsResponse as RaboRefundDetailsResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class RefundDetailsResponse implements RequestResponseInterface
{
    protected RaboRefundDetailsResponse $response;
    protected Transaction $transaction;

    public function __construct(RaboRefundDetailsResponse $response, Transaction $transaction)
    {
        $this->response = $response;
        $this->transaction = $transaction;
    }

    public function isSuccessful(): bool
    {
        return $this->response->getStatus() === 'SUCCEEDED';
    }

    public function isProcessing(): bool
    {
        return $this->response->getStatus() === 'PENDING';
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
        return $this->response->getRefundTransactionId();
    }

    public function getCode(): string
    {
        return '';
    }

    public function getData(): mixed
    {
        return [
            'createdAt' => $this->response->getCreatedAt(),
            'description' => $this->response->getDescription(),
            'paymentBrand' => $this->response->getPaymentBrand(),
            'refundId' => $this->response->getRefundId(),
            'refundMoney' => $this->response->getRefundMoney(),
            'refundTransactionId' => $this->response->getRefundTransactionId(),
            'status' => $this->response->getStatus(),
            'transactionId' => $this->response->getTransactionId(),
            'updatedAt' => $this->response->getUpdatedAt(),
            'vatCategory' => $this->response->getVatCategory(),
        ];
    }

    public function getMessage(): string
    {
        if ($this->response->getStatus() === 'SUCCEEDED') {
            return Craft::t('commerce-rabo-smart-pay', 'Refund successful');
        } elseif ($this->response->getStatus() === 'PENDING') {
            return Craft::t('commerce-rabo-smart-pay', 'Refund pending');
        } else {
            return Craft::t('commerce-rabo-smart-pay', 'Refund failed');
        }
    }

    public function redirect(): void
    {
        Craft::$app->getResponse()->redirect($this->getRedirectUrl())->send();
    }
}
