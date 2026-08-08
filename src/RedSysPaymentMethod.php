<?php

declare(strict_types=1);

namespace Core45\RedSys;

use App\Models\Order;
use Core45\Payments\AbstractPaymentMethod;
use Core45\Payments\Contracts\ProcessablePaymentMethodInterface;
use Core45\Payments\Enums\PaymentMethodId;
use Core45\RedSys\Services\RedsysAPI;
use Illuminate\Http\RedirectResponse;

/**
 * RedSys payment method.
 *
 * Spanish payment gateway commonly used for credit/debit card payments.
 * Redirects customer to RedSys secure payment page.
 */
final class RedSysPaymentMethod extends AbstractPaymentMethod implements ProcessablePaymentMethodInterface
{
    public function getId(): int
    {
        return PaymentMethodId::RedSys->value;
    }

    public function getName(): string
    {
        return 'RedSys';
    }

    public function getRemarks(): string
    {
        return __('Pay on-line by card');
    }

    public function isOnline(): bool
    {
        return true;
    }

    public function requiresExternalRedirect(): bool
    {
        return true;
    }

    public function processPayment(Order $order): RedirectResponse
    {
        try {
            $redsys = new RedsysAPI;
            // Use order's currency ISO 4217 code (e.g., 978 for EUR, 840 for USD)
            $currencyCode = $order->currency_iso4217_code ?? 978;

            $redsys->setParameter('DS_MERCHANT_AMOUNT', $order->total);
            $redsys->setParameter('DS_MERCHANT_ORDER', $order->payment_gateway_order_id);
            $redsys->setParameter('DS_MERCHANT_MERCHANTCODE', config('redsys.ds_merchantcode'));
            $redsys->setParameter('DS_MERCHANT_CURRENCY', $currencyCode);
            $redsys->setParameter('DS_MERCHANT_CONSUMERLANGUAGE', '2');
            $redsys->setParameter('DS_MERCHANT_TRANSACTIONTYPE', '0');
            $redsys->setParameter('DS_MERCHANT_TERMINAL', config('redsys.ds_merchant_terminal'));
            // Server-to-server notification URL. The previous value, route('redsys.api.response'),
            // named a route that does not exist anywhere in the application and threw
            // RouteNotFoundException on every call — masked only because RedSys is inactive.
            $redsys->setParameter('DS_MERCHANT_MERCHANTURL', route('redsys.response.notification'));
            $redsys->setParameter('DS_MERCHANT_URLOK', route('redsys.response.ok'));
            $redsys->setParameter('DS_MERCHANT_URLKO', route('redsys.response.ko'));

            $parameters = $redsys->createMerchantParameters();
            $signature = $redsys->createMerchantSignature(config('redsys.clave_sha256'));

            session([
                'signatureVersion' => 'HMAC_SHA256_V1',
                'parameters' => $parameters,
                'signature' => $signature,
            ]);

            $this->storeOrderSessionId($order);

            return new RedirectResponse(route('redsys.redirect'));
        } catch (\Exception $e) {
            return $this->handleError($e, 'RedSysPaymentMethod->processPayment', $order);
        }
    }
}
