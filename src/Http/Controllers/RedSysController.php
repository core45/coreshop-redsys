<?php

declare(strict_types=1);

namespace Core45\RedSys\Http\Controllers;

use App\Models\Order;
use Core45\Payments\Actions\MarkOrderAsPaid;
use Core45\Payments\Events\PaymentFailed;
use Core45\Payments\Support\OrderReturnReference;
use Core45\RedSys\Services\RedsysAPI;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class RedSysController extends Controller
{
    private $redsys;

    public function __construct()
    {
        $this->redsys = new RedsysAPI;
    }

    public function redirect()
    {
        $signatureVersion = session()->pull('signatureVersion');
        $parameters = session()->pull('parameters');
        $signature = session()->pull('signature');
        $redsysPath = config('redsys.path');

        $html = <<<HTML
            <form method="POST" action="$redsysPath" id="payment-form">
                <input type="hidden" name="Ds_SignatureVersion" value="$signatureVersion">
                <input type="hidden" name="Ds_MerchantParameters" value="$parameters">
                <input type="hidden" name="Ds_Signature" value="$signature">
            </form>
            <script>
                const form = document.getElementById('payment-form');
                document.addEventListener("DOMContentLoaded", function() {
                    form.submit();
                });
            </script>
        HTML;

        return response($html)->header('Content-Type', 'text/html');
    }

    /**
     * Verify a RedSys notification and return its decoded parameters, or null.
     *
     * Three checks, and all three are load-bearing — a `hash_equals` on its own does
     * NOT make this safe:
     *
     * 1. **Empty shop key rejected.** `config('redsys.clave_sha256')` defaults to `''`.
     *    With no key configured, the whole derivation below is reproducible by anyone,
     *    and the routes are registered unconditionally whether or not RedSys is set up.
     *
     * 2. **Empty order number rejected, before any signature is computed.** RedSys
     *    diversifies the shop key per transaction as `encrypt_3DES($orderNumber, $key)`.
     *    That helper computes `$l = ceil(strlen($message) / 8) * 8` and returns
     *    `substr($ciphertext, 0, $l)` — so for an empty order number it returns the
     *    **empty string regardless of the key**, and the HMAC below is then keyed on
     *    `''`. `getOrderNotif()` falls back to `DS_ORDER` when `Ds_Order` is falsy, and
     *    both keys come from the attacker-supplied blob, so an attacker can force that
     *    empty-key path and forge a valid signature with no credentials at all. Verified
     *    against this exact class: a signature computed with a random 24-byte secret and
     *    one computed with `''` are byte-identical once the order number is empty.
     *
     * 3. **Timing-safe comparison.** `!=` also type-juggles, which is its own hazard.
     */
    private function verifiedTransactionData(Request $request): ?\stdClass
    {
        $key = (string) config('redsys.clave_sha256');
        $parameters = (string) $request->input('Ds_MerchantParameters', '');
        $presented = (string) $request->input('Ds_Signature', '');

        if ($key === '' || $parameters === '' || $presented === '') {
            return null;
        }

        $transactionData = json_decode((string) $this->redsys->decodeMerchantParameters($parameters));

        if (!$transactionData instanceof \stdClass) {
            return null;
        }

        // Both spellings, because getOrderNotif() accepts either.
        $orderNumber = (string) ($transactionData->Ds_Order ?? $transactionData->DS_ORDER ?? '');

        if ($orderNumber === '') {
            return null;
        }

        $expected = (string) $this->redsys->createMerchantSignatureNotif($key, $parameters);

        if (!hash_equals($expected, $presented)) {
            return null;
        }

        return $transactionData;
    }

    public function ok(Request $request)
    {
        $transactionData = $this->verifiedTransactionData($request);

        if ($transactionData === null) {
            alert()->error(__('Transaction Error'));

            return redirect()->route('front.page.welcome');
        }

        $order = Order::where('payment_gateway_order_id', $transactionData->Ds_Order)->first();

        if (!$order) {
            return redirect()->route('front.checkout.payment.failed');
        }

        $data = $order->data;
        $data['transactionData'] = $transactionData;

        // Ds_Response '0000' is an authorisation. Anything else is a decline.
        if ($transactionData->Ds_Response != '0000') {
            // Previously this method dispatched the payment-received emails here
            // regardless of the response code, so a declined card told the customer
            // and the admin that payment had succeeded. Only the success path below
            // reaches MarkOrderAsPaid now, so a decline notifies nobody.
            $order->data = $data;
            $order->payment_gateway_name = 'RedSys';
            $order->payment_gateway_order_id = $transactionData->Ds_Order;
            $order->payment_gateway_method_id = $transactionData->Ds_ProcessedPayMethod;
            $order->payment_gateway_statement = $transactionData->Ds_AuthorisationCode;
            $order->save();

            event(new PaymentFailed($order, 'RedSys', (string) $transactionData->Ds_Response));

            return redirect(OrderReturnReference::localizedRoute('front.checkout.payment.failed', $order));
        }

        app(MarkOrderAsPaid::class)->handle($order, 'RedSys', [
            'payment_gateway_order_id' => $transactionData->Ds_Order,
            'payment_gateway_method_id' => $transactionData->Ds_ProcessedPayMethod,
            'payment_gateway_statement' => $transactionData->Ds_AuthorisationCode,
            'data' => $data,
        ]);

        alert()->success(__('Transaction successful'))->persistent('OK');

        return redirect(OrderReturnReference::localizedRoute('front.checkout.payment.success', $order));
    }

    public function ko(Request $request)
    {
        $transactionData = $this->verifiedTransactionData($request);

        if ($transactionData === null) {
            return redirect()->route('front.checkout.payment.failed');
        }

        // Looked the order up by a `payment_id` column that nothing in the application
        // ever populates, so this always missed and the reservation-release below was
        // dead code — a cancelled RedSys payment never gave its stock back. Uses the
        // same column ok() does.
        $order = Order::where('payment_gateway_order_id', $transactionData->Ds_Order)->first();

        if (!$order) {
            return redirect()->route('front.checkout.payment.failed');
        }

        $data = $order->data;
        $data['transactionData'] = $transactionData;

        // Deliberately does NOT touch `paid`. It used to set it back to false, which
        // reset MarkOrderAsPaid's idempotency guard: a settled order could be knocked
        // back to unpaid by a cancellation notice and then re-confirmed, firing the
        // payment-received emails again on every cycle. A cancellation must never
        // un-settle an order that already went through.
        $order->data = $data;
        $order->payment_gateway_name = 'RedSys';
        $order->payment_gateway_order_id = $transactionData->Ds_Order;
        $order->payment_gateway_method_id = $transactionData->Ds_ProcessedPayMethod;
        $order->payment_gateway_statement = $transactionData->Ds_AuthorisationCode;
        $order->save();

        event(new PaymentFailed($order, 'RedSys', (string) $transactionData->Ds_Response));

        return redirect(OrderReturnReference::localizedRoute('front.checkout.payment.failed', $order));
    }

    public function notification(Request $request)
    {
        //        ray($request->all())->color('green');
    }
}
