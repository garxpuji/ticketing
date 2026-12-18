<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Tiket Gangguan Gayuhnet</title>
    <link rel="stylesheet" href="{{ public_path('css/pdf.css') }}">
</head>
<body>
    @php($statusLabels = ['pending' => 'Pending', 'process' => 'Dalam Proses', 'close' => 'Selesai'])
    <div class="footer">
        <span class="page-number">Halaman </span>
        Gayuhnet &copy; {{ date('Y') }} · Laporan Tiket Gangguan
    </div>
    <table class="header-table">
        <tr>
            <td style="width: 70%;">
                <div class="header-title">Gayuhnet</div>
                <div class="header-subtitle">Laporan Tiket Gangguan Pelanggan</div>
            </td>
            <td style="width: 30%; text-align: right;">
                <div style="font-size: 9px; color: #4a5568;">
                    Dicetak: <strong>{{ date('d M Y, H:i') }} WIB</strong><br>
                    Oleh: <strong>{{ auth()->user()->name }} ({{ ucfirst(auth()->user()->role) }})</strong>
                </div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 22%;">
                <strong>Periode:</strong> {{ $periodLabel ?? 'Semua waktu' }}
            </td>
            <td style="width: 18%;">
                <strong>Status:</strong> {{ $statusLabels[request('status')] ?? 'Semua Status' }}
            </td>
            <td style="width: 24%;">
                <strong>Billing:</strong>
                @if(request('billing_instance_id') && isset($selectedTenant))
                    {{ $selectedTenant->name }} ({{ $selectedTenant->tenant_code }})
                @else
                    Semua Billing
                @endif
            </td>
            <td style="width: 22%;">
                <strong>Teknisi:</strong>
                @if(request('technician_id') && isset($selectedTechnician))
                    {{ $selectedTechnician->name }}
                @elseif(request('technician_group_id') && isset($selectedGroup))
                    Grup {{ $selectedGroup->name }}
                @else
                    Semua Teknisi
                @endif
            </td>
            <td style="width: 14%; text-align: right;">
                <strong>Total:</strong> {{ $tickets->count() }} Tiket
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 25px;" class="text-center">No</th>
                <th style="width: 70px;">Tanggal</th>
                <th style="width: 95px;">No Tiket</th>
                <th style="width: 100px;">Billing</th>
                <th style="width: 80px;">No Layanan</th>
                <th style="width: 110px;">Pelanggan</th>
                <th style="width: 80px;">No WA</th>
                <th>Laporan Gangguan</th>
                <th style="width: 90px;">Teknisi</th>
                <th style="width: 76px;" class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($tickets as $index => $ticket)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td>{{ $ticket->created_at->format('d/m/Y H:i') }}</td>
                <td class="font-mono" style="font-weight: bold;">{{ $ticket->ticket_number }}</td>
                <td>
                    <span class="badge badge-tenant">{{ $ticket->billingInstance->name ?? '-' }}</span>
                </td>
                <td class="font-mono">{{ $ticket->no_services ?? '-' }}</td>
                <td>
                    <strong>{{ $ticket->customer_name }}</strong>
                    @if($ticket->customer_address)
                        <div style="font-size: 9px; color: #4a5568; margin-top: 2px;">{{ Str::limit($ticket->customer_address, 40) }}</div>
                    @endif
                </td>
                <td class="font-mono">{{ $ticket->customer_phone ?? '-' }}</td>
                <td>
                    <div style="font-weight: bold; color: #1e293b;">{{ $ticket->keterangan_laporan }}</div>
                    @if($ticket->action_remark && $ticket->action_remark !== '-')
                        <div style="font-size: 9px; color: #166534; margin-top: 3px;"><strong>Tindakan:</strong> {{ Str::limit($ticket->action_remark, 90) }}</div>
                    @endif
                </td>
                <td>{{ $ticket->assignedTechnician->name ?? 'Belum ditugaskan' }}</td>
                <td class="text-center">
                    <span class="badge badge-{{ $ticket->status }}">{{ $statusLabels[$ticket->status] ?? $ticket->status }}</span>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10" class="text-center" style="padding: 20px; color: #4a5568;">
                    Tidak ada data tiket yang memenuhi filter pencarian.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
