<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Ticket;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendTicketTelegramNotificationJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public bool $deleteWhenMissingModels = true;
    public int $tries = 5;
    public int $timeout = 20;

    /**
     * Exponential backoff in seconds between retries.
     *
     * @var array<int, int>
     */
    public array $backoff = [15, 60, 300, 900];

    /**
     * Without a destination this fans out one job per chat, so a retry never repeats a message that arrived.
     *
     * @param array{chat_id: string, topic_id: ?string, source: string}|null $destination
     * @param array{at: string, ticket: array<string, mixed>}|null $snapshot the ticket as it was when the event happened
     */
    public function __construct(
        public Ticket $ticket,
        public string $event,
        public ?string $remark = null,
        public ?User $actor = null,
        public ?array $destination = null,
        public ?array $snapshot = null
    ) {
        // The ticket may have moved on by the time the worker sends this.
        $this->snapshot ??= [
            'at'     => now()->toIso8601String(),
            'ticket' => $ticket->only(['status', 'assigned_technician_id', 'technician_group_id']),
        ];
    }

    public function handle(TelegramService $telegramService): void
    {
        if (!$telegramService->isConfigured()) {
            return;
        }

        $ticket = $this->ticket->withoutRelations()->forceFill($this->snapshot['ticket'] ?? []);

        if ($this->destination === null) {
            foreach ($telegramService->resolveDestinations($ticket) as $destination) {
                self::dispatch($this->ticket, $this->event, $this->remark, $this->actor, $destination, $this->snapshot);
            }
            return;
        }

        if (!$telegramService->sendTicketNotification($ticket, $this->event, $this->remark ?? '', $this->actor, [$this->destination], Carbon::parse($this->snapshot['at'] ?? 'now'))) {
            throw new \RuntimeException("Notifikasi Telegram ke {$this->destination['source']} gagal terkirim.");
        }
    }

    /**
     * Handle job failure after all retries are exhausted.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error("SendTicketTelegramNotificationJob failed for Ticket #{$this->ticket->ticket_number}: " . ($exception?->getMessage() ?? 'Unknown error'));
    }
}
