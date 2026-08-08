<?php

declare(strict_types=1);

namespace Core45\RedSys\Http\Controllers;

use App\Models\Order;
use Core45\Payments\Actions\MarkOrderAsPaid;
use Core45\Payments\Events\PaymentFailed;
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

    public function ok(Request $request)
    {
        $signature = $this->redsys->createMerchantSignatureNotif(config('redsys.clave_sha256'), $request->Ds_MerchantParameters);

        if ($signature != $request->Ds_Signature) {
            alert()->error('Transaction Error');

            return redirect()->route('front.page.welcome');
        }

        $transactionData = json_decode($this->redsys->decodeMerchantParameters($request->Ds_MerchantParameters));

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

            return redirect()->route('front.checkout.payment.failed');
        }

        app(MarkOrderAsPaid::class)->handle($order, 'RedSys', [
            'payment_gateway_order_id' => $transactionData->Ds_Order,
            'payment_gateway_method_id' => $transactionData->Ds_ProcessedPayMethod,
            'payment_gateway_statement' => $transactionData->Ds_AuthorisationCode,
            'data' => $data,
        ]);

        alert()->success(__('Transaction successful'))->persistent('OK');

        return redirect()->route('front.checkout.payment.success');
    }

    public function ko(Request $request)
    {
        $signature = $this->redsys->createMerchantSignatureNotif(config('redsys.clave_sha256'), $request->Ds_MerchantParameters);

        if ($signature != $request->Ds_Signature) {
            return redirect()->route('front.checkout.payment.failed');
        }

        $transactionData = json_decode($this->redsys->decodeMerchantParameters($request->Ds_MerchantParameters));

        //        ray($transactionData);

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

        $order->paid = false;
        $order->data = $data;
        $order->payment_gateway_name = 'RedSys';
        $order->payment_gateway_order_id = $transactionData->Ds_Order;
        $order->payment_gateway_method_id = $transactionData->Ds_ProcessedPayMethod;
        $order->payment_gateway_statement = $transactionData->Ds_AuthorisationCode;
        $order->save();

        event(new PaymentFailed($order, 'RedSys', (string) $transactionData->Ds_Response));

        return redirect()->route('front.checkout.payment.failed');
    }

    public function notification(Request $request)
    {
        //        ray($request->all())->color('green');
    }
}
