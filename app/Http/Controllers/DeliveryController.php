<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Support\CurrentWorkspace;
use App\Support\Outbox;
use Illuminate\Http\RedirectResponse;

class DeliveryController extends Controller
{
    /** A permission-checked manual retry, for hosts without cron. */
    public function retry(CurrentWorkspace $current, string $delivery): RedirectResponse
    {
        $record = $current->workspace->deliveries()->whereKey($delivery)
            ->whereIn('state', [Delivery::PENDING, Delivery::FAILED])->firstOrFail();
        $this->authorize('retryDelivery', $current->workspace);

        $record->forceFill(['next_try_at' => now()])->save();
        $state = Outbox::attempt($record);

        return back()->with('status', match ($state) {
            Delivery::SENT => 'Email sent.',
            Delivery::CANCELLED => 'This email is no longer needed and was cancelled.',
            default => 'The email could not be sent yet. It stays in the outbox.',
        })->setStatusCode(303);
    }
}
