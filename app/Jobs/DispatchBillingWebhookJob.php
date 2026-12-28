<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\BillingInstance;
use App\Models\Ticket;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DispatchBillingWebhookJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public int $tries = 5;
    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300, 1800];

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public BillingInstance $billingInstance,
        public array $payload,
        public ?int $ticketId = null
    ) {}

    public function handle(): void
    {
        $url = $this->resolveCallbackUrl($this->billingInstance);
        if (!$url) {
            return;
        }

        $payload = $this->payload;

        // A retried update may arrive after newer ones, so always report the current status.
        if ($this->ticketId && isset($payload['status'])) {
            $payload['status'] = Ticket::whereKey($this->ticketId)->value('status') ?? $payload['status'];
        }

        $timestamp = time();
        $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', "{$timestamp}.{$payloadJson}", $this->billingInstance->api_key ?? '');

        // Failures are thrown so the queue retries them.
        $response = $this->billingInstance->httpClient(10)->withHeaders([
            'X-Central-Signature' => $signature,
            'X-Central-Timestamp' => (string) $timestamp,
        ])->withBody($payloadJson, 'application/json')->post($url)->throw();

        $helpId = $response->json('help_id');
        if ($this->ticketId && $helpId && ($payload['event'] ?? null) === 'ticket_created') {
            Ticket::whereKey($this->ticketId)->update(['remote_ticket_id' => $helpId]);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Log::error("Billing webhook failed for {$this->billingInstance->name}: " . $exception?->getMessage());
    }

    private function resolveCallbackUrl(BillingInstance $instance): ?string
    {
        $url = $instance->callback_url;
        if (empty($url) || str_contains($url, '/help/api_callback')) {
            $domain = rtrim((string) $instance->domain_url, '/');
            return !empty($domain) ? "{$domain}/central/callback" : null;
        }
        return $url;
    }
}
