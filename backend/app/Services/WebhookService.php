<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Contracts\WebhookSignatureVerifier;
use App\Exceptions\ConflictException;
use App\Models\PaymentIntent;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class WebhookService
{
    public function __construct(
        private readonly WebhookSignatureVerifier $signatures,
        private readonly PaymentGateway $gateway,
        private readonly PaymentStateService $states,
    ) {}

    public function receive(string $provider, string $rawBody, ?string $signature, ?string $eventId, string $eventType): WebhookEvent
    {
        PaymentAdapterGuard::assertUsable();

        if ($provider !== 'fake' || config('payments.provider') !== 'fake' || $this->gateway->name() !== 'fake') {
            throw new ConflictException('This payment provider is not configured.');
        }

        if (! $this->signatures->verify($rawBody, $signature)) {
            throw new ConflictException('The webhook signature is not valid.');
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            throw new ConflictException('The webhook body is not valid.');
        }

        $eventId = $eventId ?: hash('sha256', $provider.'|'.$eventType.'|'.$rawBody);
        $key = $provider.':'.$eventId;

        try {
            $event = WebhookEvent::query()->create([
                'provider' => $provider,
                'event_id' => $eventId,
                'event_type' => $eventType,
                'idempotency_key' => $key,
                'payload_hash' => hash('sha256', $rawBody),
                'payload' => $this->safePayload($payload),
                'status' => 'received',
                'available_at' => isset($payload['delay_seconds']) ? now()->addSeconds((int) $payload['delay_seconds']) : now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return WebhookEvent::query()->where('idempotency_key', $key)->firstOrFail();
        }

        return $this->process($event);
    }

    public function process(WebhookEvent $event): WebhookEvent
    {
        if ($event->status === 'processed') {
            return $event;
        }

        if ($event->available_at !== null && $event->available_at->isFuture()) {
            return $event;
        }

        return DB::transaction(function () use ($event) {
            $locked = WebhookEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'processed') {
                return $locked;
            }

            $locked->increment('attempts');

            try {
                $this->apply($locked);
                $locked->update([
                    'status' => 'processed',
                    'failure_reason' => null,
                    'processed_at' => now(),
                ]);
            } catch (ConflictException $exception) {
                $locked->update([
                    'status' => 'failed',
                    'failure_reason' => $exception->getMessage(),
                ]);
            }

            return $locked->refresh();
        });
    }

    public function retryFailed(): int
    {
        $count = 0;

        WebhookEvent::query()
            ->where(function ($query) {
                $query->where('status', 'failed')
                    ->orWhere(function ($received) {
                        $received->where('status', 'received')
                            ->where(function ($ready) {
                                $ready->whereNull('available_at')->orWhere('available_at', '<=', now());
                            });
                    });
            })
            ->orderBy('id')
            ->each(function (WebhookEvent $event) use (&$count) {
                if ($event->status === 'failed') {
                    $event->update(['status' => 'received']);
                }

                $this->process($event->fresh());
                $count++;
            });

        return $count;
    }

    private function apply(WebhookEvent $event): void
    {
        if ($event->provider !== 'fake' || $this->gateway->name() !== 'fake') {
            throw new ConflictException('A fake webhook cannot authorize a live capture.');
        }

        $order = $event->payload['order_reference'] ?? null;

        if (! is_string($order)) {
            throw new ConflictException('The webhook does not name a checkout.');
        }

        $intent = PaymentIntent::query()->where('provider_order_reference', $order)->first();

        if ($intent === null) {
            throw new ConflictException('The local checkout is not ready for this event.');
        }

        $fetched = $this->gateway->fetchPaymentForOrder($order);

        if ($fetched === null) {
            throw new ConflictException('The simulated provider has no confirmed payment yet.');
        }

        $actor = User::query()->find($intent->payer_user_id);

        if (! $actor instanceof User) {
            throw new ConflictException('The checkout payer is missing.');
        }

        $this->states->confirm($intent, $actor);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function safePayload(array $payload): array
    {
        unset($payload['secret'], $payload['signature'], $payload['bank_account'], $payload['password']);

        return $payload;
    }
}
