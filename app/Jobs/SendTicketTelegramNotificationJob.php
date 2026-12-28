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
     */
    public function __construct(
        public Ticket $ticket,
        public string $event,
        public ?string $remark = null,
        public ?User $actor = null,
        public ?array $destination = null,
        public ?string $status = null
    ) {
        // The ticket may have moved on by the time the worker sends this.
        $this->status ??= $ticket->status;
    }

    public function handle(TelegramService $telegramService): void
    {
        if (!$telegramService->isConfigured()) {
            return;
        }

        if ($this->destination === null) {
            foreach ($telegramService->resolveDestinations($this->ticket) as $destination) {
                self::dispatch($this->ticket, $this->event, $this->remark, $this->actor, $destination, $this->status);
            }
            return;
        }

        if (!$telegramService->sendTicketNotification($this->ticket, $this->event, $this->remark ?? '', $this->actor, [$this->destination], $this->status)) {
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
