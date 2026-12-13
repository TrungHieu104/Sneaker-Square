<?php

namespace App\Services;

use App\Logging\LogChannel;
use App\Mail\ConfirmOrder;
use App\Models\OrderModel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the order confirmation. The address comes from the order record, never
 * from whoever is logged in, so nobody can have someone else's order mailed to them.
 */
class OrderMailer
{
    public function sendConfirmation(OrderModel $order): void
    {
        $recipient = $order->order_email ?: $order->User?->email;

        if (! $recipient) {
            Log::channel(LogChannel::MAIL)->warning('No address to send the order confirmation to', [
                'order_code' => $order->order_code,
            ]);

            return;
        }

        // The sale has happened by now. A mail server that is down must not turn
        // it into an error page, least of all after the money has moved.
        try {
            Mail::to($recipient)->send(new ConfirmOrder($order));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
