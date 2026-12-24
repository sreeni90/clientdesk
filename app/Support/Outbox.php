<?php

namespace App\Support;

use App\Mail\InvitationMail;
use App\Mail\SmtpTestMail;
use App\Models\Delivery;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ClientDesk\PortalMail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

/**
 * A database outbox for email. Callers record a delivery in the same
 * transaction as the business change and attempt it after commit. A failed
 * attempt never undoes the saved change: it stays visible and retryable.
 */
class Outbox
{
    public static function record(?Workspace $workspace, string $eventKey, string $recipient, string $kind, ?object $subject = null): Delivery
    {
        return Delivery::query()->firstOrCreate(
            ['event_key' => $eventKey],
            [
                'workspace_id' => $workspace?->getKey(),
                'recipient' => User::normalizeEmail($recipient),
                'kind' => $kind,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'state' => Delivery::PENDING,
                'next_try_at' => now(),
            ],
        );
    }

    /** Attempt the delivery once the surrounding transaction has committed. */
    public static function sendAfterCommit(Delivery $delivery): void
    {
        DB::afterCommit(fn () => self::attempt($delivery->fresh()));
    }

    /**
     * Claim the delivery with a lease and try to send it. Returns the new state.
     */
    public static function attempt(?Delivery $delivery): ?string
    {
        if (! $delivery) {
            return null;
        }

        $claimed = Delivery::query()
            ->whereKey($delivery->getKey())
            ->whereIn('state', [Delivery::PENDING, Delivery::FAILED])
            ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', now()))
            ->update([
                'state' => Delivery::SENDING,
                'lease_until' => now()->addSeconds((int) config('starter.deliveries.lease_seconds')),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return $delivery->fresh()->state;
        }

        $delivery->refresh();

        try {
            $mailable = self::build($delivery);
        } catch (\Throwable $e) {
            report($e);
            $mailable = null;
        }

        if ($mailable === null) {
            // The subject changed (for example the invitation was revoked): nothing to send.
            $delivery->forceFill(['state' => Delivery::CANCELLED, 'lease_until' => null])->save();

            return Delivery::CANCELLED;
        }

        try {
            $messageId = substr(hash('sha256', $delivery->event_key.'|'.$delivery->tries), 0, 32).'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
            if (method_exists($mailable, 'withSymfonyMessage')) {
                $mailable->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addIdHeader('Message-ID', $messageId));
            }

            Mail::to($delivery->recipient)->send($mailable);

            $delivery->forceFill([
                'state' => Delivery::SENT,
                'sent_at' => now(),
                'tries' => $delivery->tries + 1,
                'lease_until' => null,
                'last_error_code' => null,
            ])->save();

            return Delivery::SENT;
        } catch (\Throwable $e) {
            $tries = $delivery->tries + 1;
            $max = (int) config('starter.deliveries.max_tries');
            $code = self::errorCode($e);
            Log::warning('Delivery attempt failed', ['delivery_id' => $delivery->getKey(), 'kind' => $delivery->kind, 'error' => $code]);

            $delivery->forceFill([
                'state' => $tries >= $max ? Delivery::FAILED : Delivery::PENDING,
                'tries' => $tries,
                'next_try_at' => now()->addMinutes(min(60, 2 ** $tries)),
                'lease_until' => null,
                'last_error_code' => $code,
            ])->save();

            return $delivery->state;
        }
    }

    /** Rebuild the message from current state, rechecking that it should still go out. */
    public static function build(Delivery $delivery): ?Mailable
    {
        return match ($delivery->kind) {
            'invitation' => self::buildInvitation($delivery),
            'smtp_test' => new SmtpTestMail,
            'portal_link' => PortalMail::link($delivery),
            'portal_message' => PortalMail::message($delivery),
            default => null,
        };
    }

    private static function buildInvitation(Delivery $delivery): ?Mailable
    {
        $invitation = Invitation::query()->with('workspace')->find($delivery->subject_id);

        if (! $invitation || ! $invitation->isPending() || (int) $invitation->workspace_id !== (int) $delivery->workspace_id) {
            return null;
        }

        return new InvitationMail($invitation, $invitation->token_encrypted);
    }

    /** Retry deliveries that are due, in a bounded batch. */
    public static function retryDue(?int $limit = null): int
    {
        $limit ??= (int) config('starter.deliveries.batch_size');

        $due = Delivery::query()
            ->where(fn ($q) => $q->where('state', Delivery::PENDING)
                ->orWhere(fn ($q) => $q->where('state', Delivery::SENDING)->where('lease_until', '<', now())))
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($due as $delivery) {
            if ($delivery->state === Delivery::SENDING) {
                // An expired lease: the earlier attempt may or may not have reached the server.
                $delivery->forceFill(['state' => Delivery::PENDING, 'last_error_code' => 'uncertain_lease_expired'])->save();
            }
            self::attempt($delivery);
        }

        return $due->count();
    }

    public static function errorCode(\Throwable $e): string
    {
        $name = class_basename($e);
        $code = $e->getCode();

        return substr($name.($code ? ':'.$code : ''), 0, 64);
    }
}
