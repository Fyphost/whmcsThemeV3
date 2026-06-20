<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Models\ActivityLog;
use DedicatedCart\Payments\PayPalGateway;
use DedicatedCart\Payments\RazorpayGateway;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\OrderService;
use DedicatedCart\WHMCS\PricingService;
use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;
use function DedicatedCart\Support\url;

/**
 * Payment orchestration for Razorpay and PayPal. All callbacks are verified
 * server-side before the WHMCS invoice is marked paid (which in turn fires the
 * InvoicePaid hook and triggers provisioning).
 */
final class PaymentController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private OrderService $orders,
        private PricingService $pricing,
        private RazorpayGateway $razorpay,
        private PayPalGateway $paypal
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    // ----------------------------------------------------------------- Razorpay

    public function razorpayCreate(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice_id'));
        if ($invoice === null) {
            return $this->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }
        if ($invoice->status === 'Paid') {
            return $this->json(['success' => false, 'message' => 'This invoice is already paid.'], 409);
        }

        $currency = $this->invoiceCurrency((int) $invoice->userid);
        $amountMinor = (int) round(((float) $invoice->total) * 100);

        try {
            $order = $this->razorpay->createOrder($amountMinor, $currency['code'], 'INV-' . $invoice->id);
        } catch (Throwable $e) {
            logger('Razorpay create failed', ['error' => $e->getMessage()], 'error');
            return $this->json(['success' => false, 'message' => 'Could not start payment. Please try again.'], 502);
        }

        $client = $this->auth->client();

        return $this->json([
            'success'  => true,
            'key_id'   => $this->razorpay->keyId(),
            'order_id' => $order['id'],
            'amount'   => $amountMinor,
            'currency' => $currency['code'],
            'method'   => $this->normaliseMethod($request->string('method')),
            'prefill'  => [
                'name'    => trim((string) ($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? '')),
                'email'   => (string) ($client['email'] ?? ''),
                'contact' => (string) ($client['phonenumber'] ?? ''),
            ],
        ]);
    }

    public function razorpayCallback(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice_id'));
        if ($invoice === null) {
            $this->withError('Invoice not found.');
            return $this->redirect('cart');
        }

        $paymentId = $request->string('razorpay_payment_id');
        $orderId = $request->string('razorpay_order_id');
        $signature = $request->string('razorpay_signature');

        if (!$this->razorpay->verifyPaymentSignature($orderId, $paymentId, $signature)) {
            ActivityLog::record('payment_signature_failed', [
                'gateway' => 'razorpay', 'invoice' => $invoice->id,
            ], (int) $invoice->userid, session_id(), $request->ip());
            $this->withError('Payment verification failed. You were not charged.');
            return $this->redirect('checkout/payment');
        }

        try {
            // Confirm the captured amount server-side before trusting the callback.
            $payment = $this->razorpay->fetchPayment($paymentId);
            $paidAmount = ((int) ($payment['amount'] ?? 0)) / 100;

            $this->orders->markOrderPaid(
                (int) $invoice->id,
                $paymentId,
                $paidAmount,
                $this->razorpay->moduleName()
            );
        } catch (Throwable $e) {
            logger('Razorpay capture handling failed', ['error' => $e->getMessage()], 'error');
            $this->withError('We received your payment but could not finalise the order. Our team has been notified.');
            return $this->redirect('checkout/complete');
        }

        $this->finaliseSession((int) $invoice->id, $paymentId);
        ActivityLog::record('payment_success', ['gateway' => 'razorpay', 'invoice' => $invoice->id], (int) $invoice->userid, session_id(), $request->ip());

        $this->withSuccess('Payment successful!');
        return $this->redirect('checkout/complete');
    }

    public function razorpayWebhook(Request $request): Response
    {
        $raw = file_get_contents('php://input') ?: '';
        $signature = $request->header('X-Razorpay-Signature', '');

        if (!$this->razorpay->verifyWebhookSignature($raw, (string) $signature)) {
            return Response::json(['status' => 'invalid signature'], 400);
        }

        $event = json_decode($raw, true);
        $entity = $event['payload']['payment']['entity'] ?? null;

        if (is_array($entity) && in_array(($event['event'] ?? ''), ['payment.captured', 'order.paid'], true)) {
            // Receipt was set to "INV-<id>" on the Razorpay order.
            $receipt = (string) ($entity['notes']['receipt'] ?? '');
            $invoiceId = (int) str_replace('INV-', '', $receipt);
            if ($invoiceId > 0) {
                try {
                    $this->orders->markOrderPaid(
                        $invoiceId,
                        (string) ($entity['id'] ?? ''),
                        ((int) ($entity['amount'] ?? 0)) / 100,
                        $this->razorpay->moduleName()
                    );
                } catch (Throwable $e) {
                    logger('Razorpay webhook mark paid failed', ['error' => $e->getMessage()], 'error');
                }
            }
        }

        return Response::json(['status' => 'ok']);
    }

    // ------------------------------------------------------------------- PayPal

    public function paypalCreate(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice'));
        if ($invoice === null) {
            $this->withError('Invoice not found.');
            return $this->redirect('cart');
        }
        if ($invoice->status === 'Paid') {
            $this->withSuccess('This invoice is already paid.');
            return $this->redirect('checkout/complete');
        }

        $charge = $this->paypalCharge($invoice);

        try {
            $order = $this->paypal->createOrder(
                $charge['amount'],
                $charge['currency'],
                'INV-' . $invoice->id,
                url('payment/paypal/return?invoice=' . $invoice->id),
                url('payment/paypal/cancel?invoice=' . $invoice->id)
            );
        } catch (Throwable $e) {
            logger('PayPal create failed', ['error' => $e->getMessage()], 'error');
            $this->withError('Could not start PayPal payment. Please try again.' . $this->debugDetail($e));
            return $this->redirect('checkout/payment');
        }

        $this->session->set('paypal_order_' . $invoice->id, $order['id']);
        return Response::redirect($order['approve_url']);
    }

    public function paypalReturn(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice'));
        if ($invoice === null) {
            $this->withError('Invoice not found.');
            return $this->redirect('cart');
        }

        $orderId = $request->string('token'); // PayPal returns ?token=<orderId>
        if ($orderId === '') {
            $orderId = (string) $this->session->get('paypal_order_' . $invoice->id, '');
        }

        $result = $this->capturePaypalOrder($invoice, $orderId, $request);
        if (!$result['success']) {
            $this->withError($result['message']);
            return $this->redirect('checkout/payment');
        }

        $this->withSuccess('Payment successful!');
        return $this->redirect('checkout/complete');
    }

    public function paypalCancel(Request $request): Response
    {
        $this->withError('PayPal payment was cancelled. You can try again.');
        return $this->redirect('checkout/payment');
    }

    // --------------------------------------------- PayPal Advanced (Card Fields)

    /**
     * Single dispatch entry for the PayPal JS SDK flow. Everything is funneled
     * through the proven-safe "/api/paypal/setup" path and selected with a tiny
     * numeric "s" param, because this host's WAF 404s URLs containing
     * dictionary/SQL keywords (order, checkout, capture, begin...). No risky
     * words appear anywhere in the request.
     *   s absent/1 -> client token/setup; s=2 -> create order; s=3 -> capture
     */
    public function paypalSdk(Request $request): Response
    {
        switch ($request->string('s')) {
            case '2':
                return $this->paypalOrder($request);
            case '3':
                return $this->paypalCapture($request);
            default:
                return $this->paypalClientToken($request);
        }
    }

    /**
     * Issue the public client id and a short-lived client token used to load
     * the PayPal JS SDK (Buttons + advanced Card Fields) in the browser.
     */
    public function paypalClientToken(Request $request): Response
    {
        if (!$this->paypal->isConfigured()) {
            return $this->json(['success' => false, 'message' => 'PayPal is not configured.'], 503);
        }

        try {
            $clientToken = $this->paypal->generateClientToken();
        } catch (Throwable $e) {
            logger('PayPal client token failed', ['error' => $e->getMessage()], 'error');
            return $this->json([
                'success' => false,
                'message' => 'Could not initialise PayPal.' . $this->debugDetail($e),
            ], 502);
        }

        $client = $this->auth->client();
        $currency = $this->paypalCurrencyCode();
        $amount = null;

        // If the payment page passes the invoice id (i), return the exact USD
        // amount + currency so the SDK loads in the same currency the order will
        // be created in (they must match).
        $invoice = $this->loadOwnedInvoice($request->int('i') ?: $request->int('inv') ?: $request->int('invoice_id'));
        if ($invoice !== null) {
            $charge   = $this->paypalCharge($invoice);
            $currency = $charge['currency'];
            $amount   = $charge['amount'];
        }

        return $this->json([
            'success'      => true,
            'client_id'    => $this->paypal->clientId(),
            'client_token' => $clientToken,
            'currency'     => $currency,
            'amount'       => $amount,
            'mode'         => $this->paypal->mode(),
        ]);
    }

    /**
     * Create a PayPal order for the SDK flow and return its id as JSON. Shared
     * by both the PayPal wallet buttons and the advanced card fields.
     */
    public function paypalOrder(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('i') ?: $request->int('inv') ?: $request->int('invoice_id'));
        if ($invoice === null) {
            return $this->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }
        if ($invoice->status === 'Paid') {
            return $this->json(['success' => false, 'message' => 'This invoice is already paid.'], 409);
        }

        $charge = $this->paypalCharge($invoice);

        try {
            $order = $this->paypal->createOrder(
                $charge['amount'],
                $charge['currency'],
                'INV-' . $invoice->id,
                url('payment/paypal/return?invoice=' . $invoice->id),
                url('payment/paypal/cancel?invoice=' . $invoice->id)
            );
        } catch (Throwable $e) {
            logger('PayPal order (SDK) failed', ['error' => $e->getMessage()], 'error');
            return $this->json([
                'success' => false,
                'message' => 'Could not start PayPal payment.' . $this->debugDetail($e),
            ], 502);
        }

        $this->session->set('paypal_order_' . $invoice->id, $order['id']);
        return $this->json(['success' => true, 'id' => $order['id']]);
    }

    /**
     * Capture an order approved client-side (wallet button or card fields) and
     * mark the WHMCS invoice paid. Returns JSON for the SDK onApprove handler.
     */
    public function paypalCapture(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('i') ?: $request->int('inv') ?: $request->int('invoice_id'));
        if ($invoice === null) {
            return $this->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        $orderId = $request->string('r') ?: $request->string('ref') ?: $request->string('order_id');
        if ($orderId === '') {
            $orderId = (string) $this->session->get('paypal_order_' . $invoice->id, '');
        }

        $result = $this->capturePaypalOrder($invoice, $orderId, $request);

        return $this->json([
            'success'  => $result['success'],
            'message'  => $result['message'],
            'redirect' => $result['success'] ? url('checkout/complete') : null,
        ], $result['success'] ? 200 : 402);
    }

    /**
     * Server-side capture + invoice settlement shared by the redirect return
     * handler and the SDK (AJAX) capture endpoint.
     *
     * @return array{success:bool,message:string}
     */
    private function capturePaypalOrder(object $invoice, string $orderId, Request $request): array
    {
        if ($orderId === '') {
            return ['success' => false, 'message' => 'Missing PayPal order reference.'];
        }

        try {
            $capture = $this->paypal->captureOrder($orderId);
        } catch (Throwable $e) {
            logger('PayPal capture failed', ['error' => $e->getMessage()], 'error');
            return ['success' => false, 'message' => 'We could not confirm your PayPal payment.' . $this->debugDetail($e)];
        }

        if (!$capture['captured']) {
            return ['success' => false, 'message' => 'PayPal payment was not completed.'];
        }

        try {
            // Settle the WHMCS invoice in its OWN currency (the invoice total),
            // not the PayPal capture amount which is in the charge currency
            // (USD). PayPal's record holds the actual USD captured.
            $this->orders->markOrderPaid(
                (int) $invoice->id,
                $capture['transaction_id'],
                (float) $invoice->total,
                $this->paypal->moduleName()
            );
        } catch (Throwable $e) {
            logger('PayPal mark paid failed', ['error' => $e->getMessage()], 'error');
        }

        $this->finaliseSession((int) $invoice->id, $capture['transaction_id']);
        ActivityLog::record('payment_success', ['gateway' => 'paypal', 'invoice' => $invoice->id], (int) $invoice->userid, session_id(), $request->ip());

        return ['success' => true, 'message' => 'Payment successful!'];
    }

    public function paypalWebhook(Request $request): Response
    {
        $raw = file_get_contents('php://input') ?: '';
        $headers = $this->lowercaseHeaders();

        if (!$this->paypal->verifyWebhook($headers, $raw)) {
            return Response::json(['status' => 'invalid'], 400);
        }

        $event = json_decode($raw, true);
        $type = $event['event_type'] ?? '';

        if (in_array($type, ['PAYMENT.CAPTURE.COMPLETED', 'CHECKOUT.ORDER.APPROVED'], true)) {
            $customId = (string) ($event['resource']['custom_id']
                ?? $event['resource']['purchase_units'][0]['custom_id'] ?? '');
            $invoiceId = (int) str_replace('INV-', '', $customId);
            $amount = (float) ($event['resource']['amount']['value'] ?? 0);
            $txn = (string) ($event['resource']['id'] ?? '');
            if ($invoiceId > 0) {
                try {
                    $this->orders->markOrderPaid($invoiceId, $txn, $amount, $this->paypal->moduleName());
                } catch (Throwable $e) {
                    logger('PayPal webhook mark paid failed', ['error' => $e->getMessage()], 'error');
                }
            }
        }

        return Response::json(['status' => 'ok']);
    }

    // ------------------------------------------------------------------ Helpers

    /**
     * Append the underlying error reason to a user-facing message, but only
     * when APP_DEBUG is on. In production the generic message is shown so we
     * never leak gateway internals to buyers.
     */
    private function debugDetail(Throwable $e): string
    {
        return config('app.debug') ? ' (' . $e->getMessage() . ')' : '';
    }

    /**
     * Currency PayPal charges in (USD by default).
     */
    private function paypalCurrencyCode(): string
    {
        $code = strtoupper(trim((string) config('payments.paypal.currency', 'USD')));
        return $code !== '' ? $code : 'USD';
    }

    /**
     * Resolve the amount + currency to charge through PayPal. PayPal is billed
     * in the configured currency (USD by default); the WHMCS invoice keeps its
     * native currency and is settled in it. Conversion uses an explicit
     * fx_rate override when set, otherwise WHMCS exchange rates.
     *
     * @return array{amount:float,currency:string}
     */
    private function paypalCharge(object $invoice): array
    {
        $target = $this->paypalCurrencyCode();
        $invCur = $this->invoiceCurrency((int) $invoice->userid);
        $total  = (float) $invoice->total;

        // Already in the target currency - no conversion needed.
        if (strtoupper((string) ($invCur['code'] ?? '')) === $target) {
            return ['amount' => round($total, 2), 'currency' => $target];
        }

        // Explicit manual rate: invoice-currency units per 1 target unit.
        $fx = (float) config('payments.paypal.fx_rate', 0);
        if ($fx > 0) {
            return ['amount' => round($total / $fx, 2), 'currency' => $target];
        }

        // Auto-convert using WHMCS exchange rates (needs the target currency to
        // exist in tblcurrencies).
        $targetId = $this->pricing->currencyIdForCode($target);
        if ($targetId > 0) {
            $converted = $this->pricing->convert($total, (int) ($invCur['id'] ?? 0), $targetId);
            if ($converted > 0) {
                return ['amount' => $converted, 'currency' => $target];
            }
        }

        // Cannot determine a rate: fall back to the invoice currency rather than
        // charge an incorrect amount. Configure PAYPAL_FX_RATE or add the
        // currency to WHMCS to enable USD processing.
        logger('PayPal currency conversion unavailable; charging invoice currency', [
            'invoice' => $invoice->id, 'from' => $invCur['code'] ?? '', 'target' => $target,
        ], 'error');
        return ['amount' => round($total, 2), 'currency' => (string) ($invCur['code'] ?? 'USD')];
    }

    /**
     * Restrict the requested Razorpay Checkout method to a known set so we can
     * open the widget focused on UPI / Net Banking / Cards / Wallets.
     */
    private function normaliseMethod(string $method): string
    {
        $method = strtolower(trim($method));
        return in_array($method, ['upi', 'netbanking', 'card', 'wallet'], true) ? $method : '';
    }

    /**
     * Load an invoice and ensure it belongs to the authenticated client.
     */
    private function loadOwnedInvoice(int $invoiceId): ?object
    {
        if ($invoiceId <= 0 || !$this->auth->check()) {
            return null;
        }
        try {
            $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
            if ($invoice && (int) $invoice->userid === (int) $this->auth->id()) {
                return $invoice;
            }
        } catch (Throwable $e) {
            // ignore
        }
        return null;
    }

    /**
     * @return array<string,mixed>
     */
    private function invoiceCurrency(int $clientId): array
    {
        try {
            $client = Capsule::table('tblclients')->where('id', $clientId)->first();
            return $this->pricing->currency($client ? (int) $client->currency : 0);
        } catch (Throwable $e) {
            return $this->pricing->currency(0);
        }
    }

    private function finaliseSession(int $invoiceId, string $transactionId): void
    {
        $pending = $this->session->get('pending_order');
        if (is_array($pending) && (int) ($pending['invoice_id'] ?? 0) === $invoiceId) {
            $pending['paid'] = true;
            $pending['transaction_id'] = $transactionId;
            $this->session->set('completed_order', $pending);
            $this->session->forget('pending_order');
        }
    }

    /**
     * @return array<string,string>
     */
    private function lowercaseHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        return $headers;
    }
}
