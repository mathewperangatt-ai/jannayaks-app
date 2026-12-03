<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RazorpayCallbackController extends Controller
{
    public function show(Request $request): View|RedirectResponse|JsonResponse
    {
        $paymentId = $request->input('payment_id');
        $razorpayPaymentId = $request->input('razorpay_payment_id');
        $razorpayLinkId = $request->input('razorpay_payment_link_id');
        $razorpayLinkRefId = $request->input('razorpay_payment_link_reference_id');
        $razorpayStatus = $request->input('razorpay_payment_link_status');

        $applicationId = null;
        $payment = null;
        if (is_numeric($paymentId)) {
            $payment = Payment::query()->find((int) $paymentId);
        }
        if (! $payment instanceof Payment && is_string($razorpayLinkId) && $razorpayLinkId !== '') {
            $payment = Payment::query()->where('razorpay_link_id', $razorpayLinkId)->first();
        }
        if (! $payment instanceof Payment && is_string($razorpayLinkRefId) && $razorpayLinkRefId !== '') {
            $payment = Payment::query()->where('transaction_reference', $razorpayLinkRefId)->first();
        }

        if ($payment instanceof Payment && $payment->application_id !== null) {
            $applicationId = (int) $payment->application_id;
        }

        // P2-18 (owner decision): all payment-related messages are English-only.
        $messages = [
            'paid' => 'Payment is being verified. You will be updated once confirmation is received.',
            'failed' => 'Payment failed. You can retry from your application dashboard.',
            'cancelled' => 'Payment was cancelled. You can retry whenever ready.',
            'expired' => 'Payment link has expired. Please initiate a fresh payment.',
            'default' => 'Payment verification is in progress. Please check back shortly.',
        ];

        $key = 'default';
        if (is_string($razorpayStatus) && isset($messages[strtolower($razorpayStatus)])) {
            $key = strtolower($razorpayStatus);
        }

        $message = $messages[$key];

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'verified' => false,
                'callback_only' => true,
                'message' => $message,
                'redirect_to' => $applicationId !== null && Auth::check()
                    ? route('applications.payment', ['application' => $applicationId])
                    : route('home'),
            ]);
        }

        if ($applicationId !== null) {
            return redirect()
                ->route('applications.payment', ['application' => $applicationId])
                ->with('payment_callback_message_en', $message)
                ->with('payment_callback_status', $key);
        }

        return redirect()
            ->route('home')
            ->with('payment_callback_message_en', $message);
    }
}
