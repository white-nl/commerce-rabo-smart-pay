<?php

namespace white\rabo\smart\pay\gateways;

use Craft;
use craft\commerce\base\RequestResponseInterface;
use craft\commerce\errors\RefundException;
use craft\commerce\models\payments\BasePaymentForm;
use craft\commerce\models\PaymentSource;
use craft\commerce\models\Transaction;
use craft\commerce\records\Transaction as TransactionRecord;
use craft\helpers\App;
use craft\helpers\Json;
use craft\helpers\UrlHelper;
use craft\web\Response as WebResponse;
use craft\web\View;
use Exception;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\endpoint\Endpoint;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\Environment;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\Money;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\request\InitiateRefundRequest;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\request\MerchantOrder;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\response\AnnouncementResponse;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\response\PaymentBrandInfo;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\response\PaymentCompletedResponse;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\signing\SigningKey;
use nl\rabobank\gict\payments_savings\omnikassa_sdk\model\VatCategory;
use white\rabo\smart\pay\api\TokenProvider;
use white\rabo\smart\pay\events\CreatePaymentRequestEvent;
use white\rabo\smart\pay\models\forms\RaboSmartPayOffsitePaymentForm;
use white\rabo\smart\pay\models\MerchantOrderResponse;
use white\rabo\smart\pay\models\RefundDetailsResponse;
use white\rabo\smart\pay\Plugin;
use yii\base\NotSupportedException;

class Gateway extends \craft\commerce\base\Gateway
{
    /**
     * @var string|null
     */
    private ?string $_signKey = null;

    /**
     * @var string|null
     */
    private ?string $_refreshToken = null;

    /**
     * @return bool|string
     */
    private bool|string $_testMode = false;

    private ?Endpoint $_endpoint = null;

    public const EVENT_CREATE_PAYMENT_REQUEST = 'createPaymentRequestEvent';

    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return Craft::t('commerce-rabo-smart-pay', 'Rabo Smart Pay');
    }

    /**
     * @inheritdoc
     */
    public function getSettings(): array
    {
        $settings = parent::getSettings();
        $settings['signKey'] = $this->getSignKey(false);
        $settings['refreshToken'] = $this->getRefreshToken(false);
        $settings['testMode'] = $this->getTestMode(false);

        return $settings;
    }

    /**
     * @param bool $parse
     * @return string|null
     */
    public function getSignKey(bool $parse = true): ?string
    {
        return $parse ? App::parseEnv($this->_signKey) : $this->_signKey;
    }

    /**
     * @param string|null $signKey
     * @return void
     */
    public function setSignKey(?string $signKey): void
    {
        $this->_signKey = $signKey;
    }

    /**
     * @param bool $parse
     * @return string|null
     */
    public function getRefreshToken(bool $parse = true): ?string
    {
        return $parse ? App::parseEnv($this->_refreshToken) : $this->_refreshToken;
    }

    /**
     * @param string|null $refreshToken
     * @return void
     */
    public function setRefreshToken(?string $refreshToken): void
    {
        $this->_refreshToken = $refreshToken;
    }

    /**
     * @param bool $parse
     * @return bool|string
     */
    public function getTestMode(bool $parse = true): bool|string
    {
        return $parse ? App::parseBooleanEnv($this->_testMode) : $this->_testMode;
    }

    /**
     * @param bool|string $testMode
     * @return void
     */
    public function setTestMode(bool|string $testMode): void
    {
        $this->_testMode = $testMode;
    }

    public function getPaymentTypeOptions(): array
    {
        return [
            'purchase' => Craft::t('commerce', 'Purchase (Authorize and Capture Immediately)'),
        ];
    }

    public function getPaymentFormModel(): BasePaymentForm
    {
        return new RaboSmartPayOffsitePaymentForm();
    }

    public function getPaymentFormHtml(array $params): ?string
    {
        try {
            $defaults = [
                'gateway' => $this,
                'paymentForm' => $this->getPaymentFormModel(),
                'paymentBrands' => $this->fetchPaymentBrands(),
            ];
        } catch (\Throwable $exception) {
            return $exception->getMessage();
        }

        $params = array_merge($defaults, $params);

        $view = Craft::$app->getView();

        $previousMode = $view->getTemplateMode();
        $view->setTemplateMode(View::TEMPLATE_MODE_CP);

        $html = $view->renderTemplate('commerce-rabo-smart-pay/paymentForm', $params);

        $view->setTemplateMode($previousMode);

        return $html;
    }

    public function fetchPaymentBrands(): array
    {
        $response = $this->getEndpoint()->retrievePaymentBrands();
        return array_filter($response->getPaymentBrands(), fn(PaymentBrandInfo $brand) => $brand->getActive());
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('commerce-rabo-smart-pay/gatewaySettings', ['gateway' => $this]);
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules[] = ['paymentType', 'compare', 'compareValue' => 'purchase'];

        return $rules;
    }

    public function authorize(Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        throw new NotSupportedException(Craft::t('commerce', 'Authorizing is not supported by this gateway'));
    }

    public function capture(Transaction $transaction, string $reference): RequestResponseInterface
    {
        throw new NotSupportedException(Craft::t('commerce', 'Capturing is not supported by this gateway'));
    }

    public function completeAuthorize(Transaction $transaction): RequestResponseInterface
    {
        throw new NotSupportedException(Craft::t('commerce', 'Completing authorization is not supported by this gateway'));
    }

    public function completePurchase(Transaction $transaction): RequestResponseInterface
    {
        if (!$this->supportsCompletePurchase()) {
            throw new NotSupportedException(Craft::t('commerce', 'Completing purchase is not supported by this gateway'));
        }

        $request = Craft::$app->getRequest();
        $orderId = $request->getParam('order_id');
        $status = $request->getParam('status');
        $signature = $request->getParam('signature');
        $signKey = new SigningKey(base64_decode($this->getSignKey()));
        $response = PaymentCompletedResponse::createInstance($orderId, $status, $signature, $signKey);
        if (!$response) {
            throw new \Exception(Craft::t('commerce', 'Payment completed failed'));
        }
        return new \white\rabo\smart\pay\models\PaymentCompletedResponse($response, $transaction);
    }

    public function createPaymentSource(BasePaymentForm $sourceData, int $customerId): PaymentSource
    {
        throw new NotSupportedException(Craft::t('commerce', 'Payment sources are not supported by this gateway'));
    }

    public function deletePaymentSource(string $token): bool
    {
        throw new NotSupportedException(Craft::t('commerce', 'Payment sources are not supported by this gateway'));
    }

    public function purchase(Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        $request = $this->createRequest($transaction, $form);
        $order = MerchantOrder::createFrom($request);
        $response = $this->getEndpoint()->announce($order);
        return new MerchantOrderResponse($response, $transaction, $order);
    }

    public function refund(Transaction $transaction): RequestResponseInterface
    {
        if (!$this->supportsRefund()) {
            throw new NotSupportedException(Craft::t('commerce', 'Refunding is not supported by this gateway'));
        }

        $raboTransactionId = $transaction->code;
        if ($raboTransactionId === null) {
            $orderStatus = $this->getEndpoint()->getOrderById($transaction->reference);
            /** @var \nl\rabobank\gict\payments_savings\omnikassa_sdk\model\Transaction|null $completedTransaction */
            $completedTransaction = collect($orderStatus->transactions)->first(fn($transaction) => $transaction->getStatus() === 'SUCCESS');
            if (!$completedTransaction) {
                throw new RefundException(Craft::t('commerce', 'No successful transaction found to refund'));
            }
            $raboTransactionId = $completedTransaction->getId();
        }

        $refundableDetails = $this->getEndpoint()->fetchRefundableTransactionDetails($raboTransactionId);
        if ($refundableDetails->getRefundableMoney()->getAmount() < round($transaction->paymentAmount * 100)) {
            throw new RefundException(Craft::t('commerce', "The request refund is higher than the refundable amount of " . $refundableDetails->getRefundableMoney()->getAmount() / 100));
        }

        $request = new InitiateRefundRequest(Money::fromDecimal($transaction->paymentCurrency, $transaction->paymentAmount), $transaction->note, VatCategory::NONE);
        $refund = $this->getEndpoint()->initiateRefundTransaction($request, $raboTransactionId, $transaction->hash);
        $response = $this->getEndpoint()->fetchRefundTransaction($raboTransactionId, $refund->getRefundId());
        return new RefundDetailsResponse($response, $transaction);
    }

    public function processWebHook(): WebResponse
    {
        $response = Craft::$app->getResponse();

        $signingKey = new SigningKey(base64_decode($this->getSignKey()));
        $json = Json::encode(Craft::$app->getRequest()->getBodyParams());
        $announcementResponse = new AnnouncementResponse($json, $signingKey);
        $mutex = Craft::$app->getMutex();
        do {
            $announcements = $this->getEndpoint()->retrieveAnnouncement($announcementResponse);
            $orders = $announcements->getOrderResults();
            foreach ($orders as $order) {
                $raboTransaction = $order->getTransactionInfo()[0] ?? null;
                $transactionReference = $order->getOmnikassaOrderId();
                $transaction = \craft\commerce\Plugin::getInstance()->getTransactions()->getTransactionByReference($transactionReference);
                if (!$transaction) {
                    Craft::warning("Transaction with hash $transactionReference not found", 'commerce');
                    continue;
                }

                $transactionLockName = 'raboTransaction:' . $transaction->hash;
                if (!$mutex->acquire($transactionLockName, 15)) {
                    throw new Exception('Unable to acquire a lock for transaction: ' . $transaction->hash);
                }

                try {
                    $successfulPurchaseChildTransaction = TransactionRecord::find()
                        ->where([
                            'parentId' => $transaction->id,
                            'status' => TransactionRecord::STATUS_SUCCESS,
                            'type' => TransactionRecord::TYPE_PURCHASE,
                        ])
                        ->exists();
                    if ($successfulPurchaseChildTransaction) {
                        Craft::warning("Transaction with reference $transactionReference already has a successful purchase child transaction, skipping processing", 'commerce');
                        continue;
                    }

                    $childTransaction = \craft\commerce\Plugin::getInstance()->getTransactions()->createTransaction(null, $transaction);
                    $childTransaction->type = $transaction->type;

                    if ($raboTransaction?->getStatus() === "SUCCESS" || $order->getOrderStatus() === "COMPLETED") {
                        $childTransaction->status = TransactionRecord::STATUS_SUCCESS;
                        $childTransaction->message = Craft::t('commerce-rabo-smart-pay', 'Payment completed');
                    } elseif ($raboTransaction?->getStatus() === "EXPIRED" || $order->getOrderStatus() === "EXPIRED") {
                        $childTransaction->status = TransactionRecord::STATUS_FAILED;
                        $childTransaction->message = Craft::t('commerce-rabo-smart-pay', 'The payment expired. Please try again.');
                    } elseif ($raboTransaction?->getStatus() === "CANCELLED" || $order->getOrderStatus() === "CANCELLED") {
                        $childTransaction->status = TransactionRecord::STATUS_FAILED;
                        $childTransaction->message = Craft::t('commerce-rabo-smart-pay', 'The payment was cancelled.');
                    } elseif ($raboTransaction?->getStatus() === "FAILURE") {
                        $childTransaction->status = TransactionRecord::STATUS_FAILED;
                        $childTransaction->message = Craft::t('commerce-rabo-smart-pay', 'The payment failed. Please try again.');
                    } else {
                        continue;
                    }
                    $childTransaction->response = (array)$order;
                    $childTransaction->code = $raboTransaction?->getId();
                    $childTransaction->reference = $transactionReference;
                    \craft\commerce\Plugin::getInstance()->getTransactions()->saveTransaction($childTransaction);
                } catch (\Throwable $exception) {
                    $message = 'Exception while processing webhook: ' . $exception->getMessage() . "\n";
                    $message .= 'Exception thrown in ' . $exception->getFile() . ':' . $exception->getLine() . "\n";
                    $message .= 'Stack trace:' . "\n" . $exception->getTraceAsString();

                    Craft::error($message, 'commerce');
                }

                $mutex->release($transactionLockName);
            }
        } while ($announcements->isMoreOrderResultsAvailable());

        $response->data = 'ok';
        return $response;
    }

    public function supportsAuthorize(): bool
    {
        return false;
    }

    public function supportsCapture(): bool
    {
        return false;
    }

    public function supportsCompleteAuthorize(): bool
    {
        return false;
    }

    public function supportsCompletePurchase(): bool
    {
        return true;
    }

    public function supportsPaymentSources(): bool
    {
        return false;
    }

    public function supportsPurchase(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    public function supportsPartialRefund(): bool
    {
        return true;
    }

    public function supportsWebhooks(): bool
    {
        return true;
    }

    public function populateRequest(array &$request, BasePaymentForm $paymentForm = null): void
    {
        if ($paymentForm) {
            /** @var RaboSmartPayOffsitePaymentForm $paymentForm */
            if ($paymentForm->paymentBrand) {
                $request['paymentBrand'] = $paymentForm->paymentBrand;
            }

            if ($paymentForm->paymentBrandForce) {
                $request['paymentBrandForce'] = $paymentForm->paymentBrandForce;
            }

            if ($paymentForm->paymentBrandMetaData) {
                $request['paymentBrandMetaData'] = $paymentForm->paymentBrandMetaData;
            }
        }
    }

    protected function createRequest(Transaction $transaction, ?BasePaymentForm $form = null): array
    {
        // For authorize and capture we're referring to a transaction that already took place so no card or item shenanigans.
        $request = $this->createPaymentRequest($transaction);
        $this->populateRequest($request, $form);

        return $request;
    }

    protected function createPaymentRequest(Transaction $transaction): array
    {
        $order = $transaction->getOrder();

        $request = [
            'merchantOrderId' => $order->getShortNumber(),
            'shopperBankstatementReference' => $order->reference,
            'description' => Craft::t('commerce', 'Order') . ' #' . $transaction->orderId,
            'amount' => Money::fromDecimal($transaction->paymentCurrency, $transaction->paymentAmount),
            'merchantReturnURL' => UrlHelper::actionUrl('commerce/payments/complete-payment', [
                'commerceTransactionId' => $transaction->id,
                'commerceTransactionHash' => $transaction->hash,
            ]),
            'language' => $order->orderLanguage,
            'shippingCost' => Money::fromDecimal($transaction->paymentCurrency, $order->getTotalShippingCost()),
            'shopperRef' => $order->getCustomer()->uid,
            'skipHppResultPage' => true,
        ];

        if ($this->hasEventHandlers(static::EVENT_CREATE_PAYMENT_REQUEST)) {
            $event = new CreatePaymentRequestEvent([
                'request' => $request,
                'transaction' => $transaction,
            ]);
            $this->trigger(self::EVENT_CREATE_PAYMENT_REQUEST, $event);

            $request = $event->request;
        }

        return $request;
    }

    private function getEndpoint(): Endpoint
    {
        if (!$this->_endpoint) {
            $signingKey = new SigningKey(base64_decode($this->getSignKey()));
            $tokenProvider = new TokenProvider($this->getRefreshToken());
            $this->_endpoint = Endpoint::createInstance(
                $this->getTestMode() ? Environment::SANDBOX : Environment::PRODUCTION,
                $signingKey,
                $tokenProvider,
                sprintf('CraftRaboSmartPay/%s', Plugin::getInstance()->getVersion()),
                "RSP-K3K8-1043",
            );
        }

        return $this->_endpoint;
    }
}
