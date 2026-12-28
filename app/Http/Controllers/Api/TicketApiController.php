<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketRequest;
use App\Jobs\SendTicketTelegramNotificationJob;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Support\GpsCoordinates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketApiController extends Controller
{
    /**
     * Ingest new ticket from CI billing instance
     */
    public function store(StoreTicketRequest $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        $validated = $request->validated();

        if (blank($validated['remote_ticket_id'] ?? null)) {
            return $this->createTicket($tenant, $validated);
        }

        // Billing may resend after a timeout; the lock covers two copies arriving together.
        return Cache::lock("ticket-ingest:{$tenant->id}:" . sha1($validated['remote_ticket_id']), 10)
            ->block(5, function () use ($tenant, $validated) {
                $existing = Ticket::where('billing_instance_id', $tenant->id)
                    ->where('remote_ticket_id', $validated['remote_ticket_id'])
                    ->oldest('id')
                    ->first();

                return $existing
                    ? $this->ticketResponse($existing, $tenant, 'Tiket sudah diterima sebelumnya', 200)
                    : $this->createTicket($tenant, $validated);
            });
    }

    /** @param array<string, mixed> $validated */
    private function createTicket(BillingInstance $tenant, array $validated): JsonResponse
    {
        $ticketNumber = 'TKT-' . date('Ymd') . '-' . strtoupper(Str::random(5));

        // A location set in Central wins; otherwise billing's, then the last one known for this customer.
        $customer = Customer::where('billing_node_id', $tenant->id)->where('no_services', $validated['no_services'])->first();
        $known = GpsCoordinates::normalize($customer?->latitude, $customer?->longitude);
        $gps = ($customer?->gps_verified_at ? $known : null)
            ?? GpsCoordinates::normalize($validated['latitude'] ?? null, $validated['longitude'] ?? null)
            ?? $known;

        $ticket = DB::transaction(function () use ($validated, $ticketNumber, $tenant, $gps) {
            $ticket = Ticket::create([
                'ticket_number'       => $ticketNumber,
                'billing_instance_id' => $tenant->id,
                'remote_ticket_id'    => $validated['remote_ticket_id'] ?? null,
                'no_services'         => $validated['no_services'],
                'customer_name'       => $validated['customer_name'],
                'customer_phone'      => $validated['customer_phone'] ?? null,
                'customer_address'    => $validated['customer_address'] ?? null,
                'latitude'            => $gps['latitude'] ?? null,
                'longitude'           => $gps['longitude'] ?? null,
                'category_name'       => $validated['category_name'] ?? null,
                'problem_description' => $validated['problem_description'],
                'picture'             => $validated['picture'] ?? null,
                'status'              => TicketStatus::Pending->value,
                'created_by_name'     => $validated['created_by_name'] ?? 'System',
                'created_by_role'     => $validated['created_by_role'] ?? 'Client',
            ]);

            TicketTimeline::create([
                'ticket_id' => $ticket->id,
                'user_id'   => null,
                'status'    => TicketStatus::Pending->value,
                'remark'    => 'Tiket dibuat via ' . $tenant->name,
            ]);

            return $ticket;
        });

        SendTicketTelegramNotificationJob::dispatch($ticket, 'ticket_created', $ticket->problem_description, null);

        return $this->ticketResponse($ticket, $tenant, 'Tiket berhasil diterima di Central System', 201);
    }

    private function ticketResponse(Ticket $ticket, BillingInstance $tenant, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data'    => [
                'ticket_id'     => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'status'        => $ticket->status,
                'tenant_code'   => $tenant->tenant_code,
            ],
        ], $status);
    }

    /**
     * Get list of tickets for the calling tenant
     */
    public function list(Request $request)
    {
        $tenant = $request->attributes->get('tenant');

        $tickets = Ticket::where('billing_instance_id', $tenant->id)
            ->with(['assignedTechnician:id,name,phone', 'timelines'])
            ->latest()
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $tickets
        ]);
    }

    /**
     * Get detail of a specific ticket for the tenant
     */
    public function show(Request $request, $id)
    {
        $tenant = $request->attributes->get('tenant');

        $ticket = Ticket::where('billing_instance_id', $tenant->id)
            ->where(function ($q) use ($id) {
                $q->where('ticket_number', $id)
                  ->orWhere('remote_ticket_id', $id)
                  ->when(ctype_digit((string) $id), fn ($q) => $q->orWhere('id', $id));
            })
            ->with(['assignedTechnician:id,name,phone', 'timelines.user:id,name,role'])
            ->get()
            // Billing asks with its own ticket ID, which can equal the Central ID of another ticket.
            ->sortBy(fn (Ticket $ticket) => match ((string) $id) {
                (string) $ticket->ticket_number    => 0,
                (string) $ticket->remote_ticket_id => 1,
                default                            => 2,
            })
            ->first();

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket tidak ditemukan.'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $ticket
        ]);
    }
}
