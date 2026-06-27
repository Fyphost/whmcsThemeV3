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

        $currency = $this->invoiceCurrency((int) $invoice->userid);

        try {
            $order = $this->paypal->createOrder(
                (float) $invoice->total,
                $currency['code'],
                'INV-' . $invoice->id,
                url('payment/paypal/return?invoice=' . $invoice->id),
                url('payment/paypal/cancel?invoice=' . $invoice->id)
            );
        } catch (Throwable $e) {
            logger('PayPal create failed', ['error' => $e->getMessage()], 'error');
            // Surface the real reason (currency unsupported, auth, etc.) so the
            // issue is actionable instead of a generic "try again".
            $this->withError('Could not start PayPal payment: ' . $e->getMessage());
            return $this->redirect('checkout/payment');
        }

        $this->session->set('paypal_order_' . $invoice->id, $order['id']);
        return Response::redirect($order['approve_url']);
    }

    /**
     * Bootstrap data for the inline PayPal JS SDK (buttons + advanced card
     * fields). Returns the client id, a short-lived client token and the
     * invoice currency so the front-end can load the SDK.
     */
    public function paypalSetup(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice'));
        if ($invoice === null) {
            return $this->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        $currency = $this->invoiceCurrency((int) $invoice->userid);

        try {
            $clientToken = $this->paypal->generateClientToken();
        } catch (Throwable $e) {
            logger('PayPal setup failed', ['error' => $e->getMessage()], 'error');
            return $this->json(['success' => false, 'message' => 'PayPal setup failed: ' . $e->getMessage()], 502);
        }

        return $this->json([
            'success'      => true,
            'client_id'    => $this->paypal->clientId(),
            'client_token' => $clientToken,
            'currency'     => $currency['code'],
            'mode'         => $this->paypal->mode(),
            'amount'       => number_format((float) $invoice->total, 2, '.', ''),
        ]);
    }

    /**
     * Create a PayPal order for the inline SDK flow. Returns the order id the
     * JS SDK uses to render the approval / card-payment experience.
     */
    public function paypalOrder(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice_id'));
        if ($invoice === null) {
            return $this->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }
        if ($invoice->status === 'Paid') {
            return $this->json(['success' => false, 'message' => 'This invoice is already paid.'], 409);
        }

        $currency = $this->invoiceCurrency((int) $invoice->userid);

        try {
            $orderId = $this->paypal->createOrderApi(
                (float) $invoice->total,
                $currency['code'],
                'INV-' . $invoice->id
            );
        } catch (Throwable $e) {
            logger('PayPal order create failed', ['error' => $e->getMessage()], 'error');
            return $this->json(['success' => false, 'message' => 'Could not start PayPal payment: ' . $e->getMessage()], 502);
        }

        $this->session->set('paypal_order_' . $invoice->id, $orderId);
        return $this->json(['success' => true, 'id' => $orderId]);
    }

    /**
     * Capture an approved PayPal order (button or card) and mark the WHMCS
     * invoice paid. Returns the URL to redirect to on success.
     */
    public function paypalCapture(Request $request): Response
    {
        $invoice = $this->loadOwnedInvoice($request->int('invoice_id'));
        if ($invoice === null) {
            return $this->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        $orderId = $request->string('order_id');
        if ($orderId === '') {
            $orderId = (string) $this->session->get('paypal_order_' . $invoice->id, '');
        }
        if ($orderId === '') {
            return $this->json(['success' => false, 'message' => 'Missing PayPal order reference.'], 422);
        }

        try {
            $capture = $this->paypal->captureOrder($orderId);
        } catch (Throwable $e) {
            logger('PayPal capture failed', ['error' => $e->getMessage()], 'error');
            return $this->json(['success' => false, 'message' => 'We could not confirm your PayPal payment: ' . $e->getMessage()], 502);
        }

        if (!$capture['captured']) {
            return $this->json(['success' => false, 'message' => 'PayPal payment was not completed (status: ' . $capture['status'] . ').'], 402);
        }

        try {
            $this->orders->markOrderPaid(
                (int) $invoice->id,
                $capture['transaction_id'],
                $capture['amount'],
                $this->paypal->moduleName()
            );
        } catch (Throwable $e) {
            logger('PayPal mark paid failed', ['error' => $e->getMessage()], 'error');
        }

        $this->finaliseSession((int) $invoice->id, $capture['transaction_id']);
        ActivityLog::record('payment_success', ['gateway' => 'paypal', 'invoice' => $invoice->id], (int) $invoice->userid, session_id(), $request->ip());

        $this->withSuccess('Payment successful!');
        return $this->json(['success' => true, 'redirect' => url('checkout/complete')]);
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

        try {
            $capture = $this->paypal->captureOrder($orderId);
        } catch (Throwable $e) {
            logger('PayPal capture failed', ['error' => $e->getMessage()], 'error');
            $this->withError('We could not confirm your PayPal payment.');
            return $this->redirect('checkout/payment');
        }

        if (!$capture['captured']) {
            $this->withError('PayPal payment was not completed.');
            return $this->redirect('checkout/payment');
        }

        try {
            $this->orders->markOrderPaid(
                (int) $invoice->id,
                $capture['transaction_id'],
                $capture['amount'],
                $this->paypal->moduleName()
            );
        } catch (Throwable $e) {
            logger('PayPal mark paid failed', ['error' => $e->getMessage()], 'error');
        }

        $this->finaliseSession((int) $invoice->id, $capture['transaction_id']);
        ActivityLog::record('payment_success', ['gateway' => 'paypal', 'invoice' => $invoice->id], (int) $invoice->userid, session_id(), $request->ip());

        $this->withSuccess('Payment successful!');
        return $this->redirect('checkout/complete');
    }

    public function paypalCancel(Request $request): Response
    {
        $this->withError('PayPal payment was cancelled. You can try again.');
        return $this->redirect('checkout/payment');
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
