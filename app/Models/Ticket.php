<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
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
            $processTimeline = $this->timelines->where('status', TicketStatus::Process->value)->sortByDesc('created_at')->first();
            if ($processTimeline && !empty($processTimeline->remark)) {
                return $this->cleanActionRemark($processTimeline->remark);
            }
            $otherTimeline = $this->timelines->whereNotNull('remark')->sortByDesc('created_at')->first();
            return $otherTimeline ? $this->cleanActionRemark($otherTimeline->remark) : '-';
        }

        return '-';
    }

    // Strips audit suffix (" dari Windows ...") and status prefix ("Ubah status ke ...:") for export/UI.
    public function cleanActionRemark(?string $remark): string
    {
        if (empty($remark)) {
            return '-';
        }

        $cleaned = preg_replace('/\s+dari\s+(?:Windows|Unknown|Android|iOS|MacOS|Macintosh|Linux|Chrome|Edge|Firefox|Safari|Opera|\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}|::1).*$/i', '', $remark);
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
