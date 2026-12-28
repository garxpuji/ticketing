<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
use App\Support\GpsCoordinates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $fillable = [
        'ticket_number',
        'billing_instance_id',
        'remote_ticket_id',
        'no_services',
        'customer_name',
        'customer_phone',
        'customer_address',
        'latitude',
        'longitude',
        'category_name',
        'problem_description',
        'picture',
        'status',
        'assigned_technician_id',
        'technician_group_id',
        'created_by_name',
        'created_by_role',
    ];

    public function billingInstance(): BelongsTo
    {
        return $this->belongsTo(BillingInstance::class);
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function technicianGroup(): BelongsTo
    {
        return $this->belongsTo(TechnicianGroup::class, 'technician_group_id');
    }

    public function timelines(): HasMany
    {
        return $this->hasMany(TicketTimeline::class);
    }

    /** @return array{latitude: string, longitude: string}|null */
    public function gps(): ?array
    {
        return GpsCoordinates::normalize($this->latitude, $this->longitude);
    }

    public function isClosed(): bool
    {
        return $this->status === TicketStatus::Close->value;
    }

    public function getClosedAtAttribute()
    {
        if ($this->status !== TicketStatus::Close->value) {
            return null;
        }

        if ($this->relationLoaded('timelines')) {
            $closeTimeline = $this->timelines->where('status', TicketStatus::Close->value)->sortByDesc('created_at')->first();
            return $closeTimeline?->created_at ?? $this->updated_at;
        }

        return $this->updated_at;
    }

    public function getActionRemarkAttribute(): string
    {
        if ($this->relationLoaded('timelines')) {
            $closeTimeline = $this->timelines->where('status', TicketStatus::Close->value)->sortByDesc('created_at')->first();
            if ($closeTimeline && !empty($closeTimeline->remark)) {
                return $this->cleanActionRemark($closeTimeline->remark);
            }
            // Assigning a technician is logged under the current status, but says nothing about the work done.
            $processTimeline = $this->timelines->where('status', TicketStatus::Process->value)
                ->reject(fn (TicketTimeline $timeline) => str_starts_with((string) $timeline->remark, 'Ditugaskan ke teknisi:'))
                ->sortByDesc('created_at')->first();
            if ($processTimeline && !empty($processTimeline->remark)) {
                return $this->cleanActionRemark($processTimeline->remark);
            }
            $otherTimeline = $this->timelines->whereNotNull('remark')->sortByDesc('created_at')->first();
            return $otherTimeline ? $this->cleanActionRemark($otherTimeline->remark) : '-';
        }

        return '-';
    }

    // Strips the audit suffix that getClientDeviceInfo() appends (" dari Windows 10 <ip> Chrome <version>") and status prefix ("Ubah status ke ...:") for export/UI.
    public function cleanActionRemark(?string $remark): string
    {
        if (empty($remark)) {
            return '-';
        }

        $cleaned = preg_replace('/\s+dari\s+(?:Windows(?:\s+\d+)?|Android|iOS|MacOS|Linux)\s+[0-9a-f.:]+\s+(?:Chrome|Edge|Firefox|Safari)\s+[\d.]+\s*$/i', '', $remark);
        $cleaned = trim((string) $cleaned);

        $cleaned = preg_replace('/^ubah\s+status\s+(?:ke\s+)?[^:]*:\s*/i', '', $cleaned);
        $cleaned = preg_replace('/^ubah\s+status\s+(?:ke\s+)?[^(:]*(?:\([^)]*\))?\s*$/i', '', (string) $cleaned);

        $cleaned = trim((string) $cleaned);
        $cleaned = preg_replace('/^:\s*/', '', $cleaned);
        $cleaned = preg_replace('/:\s*$/', '', (string) $cleaned);

        return $cleaned !== '' ? $cleaned : '-';
    }

    public function getKeteranganLaporanAttribute(): string
    {
        if ($this->category_name && $this->problem_description && $this->category_name !== $this->problem_description) {
            return "[{$this->category_name}] {$this->problem_description}";
        }
        return $this->problem_description ?: ($this->category_name ?: '-');
    }
}
