<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Models\Ticket;
use App\Models\BillingInstance;
use App\Models\TechnicianGroup;
use App\Models\User;
use App\Services\TicketFilterService;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Illuminate\Support\Collection;

class TicketExportController extends Controller
{
    public function __construct(
        protected TicketFilterService $ticketFilter
    ) {}

    protected function getFilteredTicketsQuery(Request $request)
    {
        $user = Auth::user();
        $query = Ticket::with(['billingInstance', 'assignedTechnician', 'technicianGroup', 'timelines']);
        $this->ticketFilter->apply($query, $request, $user, true);

        return $query->latest()->latest('id');
    }

    protected function getFilteredTickets(Request $request)
    {
        return $this->getFilteredTicketsQuery($request)->get();
    }

    // An invalid period is not applied, so the file would silently hold every ticket.
    private function rejectInvalidPeriod(Request $request): ?RedirectResponse
    {
        $error = $this->ticketFilter->resolveDateFilter($request)['error'];

        return $error
            ? redirect()->route('tickets.index', $request->query())->with('error', "Ekspor dibatalkan. {$error}")
            : null;
    }

    public function exportCsv(Request $request)
    {
        if ($rejected = $this->rejectInvalidPeriod($request)) {
            return $rejected;
        }

        $tickets = $this->getFilteredTicketsQuery($request)->lazy(500);
        $filename = 'tickets_export_' . date('Ymd_His') . '.csv';

        $response = new StreamedResponse(function () use ($tickets) {
            $handle = fopen('php://output', 'w');

            // Add UTF-8 BOM so Excel displays Indonesian characters/accents correctly
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'No',
                'Tanggal Lapor',
                'No Tiket',
                'Billing',
                'No Layanan',
                'Nama Pelanggan',
                'No WA / HP',
                'Alamat Pelanggan',
                'Keterangan Laporan',
                'Action',
                'Teknisi',
                'Status',
                'Waktu Selesai'
            ]);

            foreach ($tickets as $index => $ticket) {
                $row = [
                    $index + 1,
                    $ticket->created_at->format('Y-m-d H:i:s'),
                    $ticket->ticket_number,
                    $ticket->billingInstance->name ?? '-',
                    $ticket->no_services ?? '-',
                    $ticket->customer_name,
                    $ticket->customer_phone ?? '-',
                    $ticket->customer_address ?? '-',
                    $ticket->keterangan_laporan,
                    $ticket->action_remark,
                    $ticket->assignedTechnician->name ?? 'Belum Ditugaskan',
                    strtoupper($ticket->status),
                    $ticket->closed_at ? $ticket->closed_at->format('Y-m-d H:i:s') : '-'
                ];

                // Sanitize formula characters (=, +, -, @) to prevent CSV Injection in Excel
                $sanitizedRow = array_map(function ($val) {
                    if (is_string($val)) {
                        $trimmed = ltrim($val);
                        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"])) {
                            return "'" . $val;
                        }
                    }
                    return $val;
                }, $row);

                fputcsv($handle, $sanitizedRow);
            }

            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    public function exportExcel(Request $request)
    {
        if ($rejected = $this->rejectInvalidPeriod($request)) {
            return $rejected;
        }

        $tickets = $this->getFilteredTickets($request);
        $filename = 'tickets_export_' . date('Ymd_His') . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Tiket');

        $sheet->setCellValue('A1', 'CENTRAL TICKET SYSTEM - REKAPITULASI TIKET GANGGUAN');
        $sheet->mergeCells('A1:M1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('1E3A8A'));

        $dateFilter = $this->ticketFilter->resolveDateFilter($request);
        $periodMeta = $dateFilter['label'] ? ' | Periode: ' . $dateFilter['label'] : '';

        $sheet->setCellValue('A2', 'Dicetak pada: ' . date('d M Y, H:i') . ' WIB | Oleh: ' . Auth::user()->name . ' (' . ucfirst(Auth::user()->role) . ')' . $periodMeta);
        $sheet->mergeCells('A2:M2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('64748B'));

        $headers = [
            'A4' => 'No',
            'B4' => 'Tanggal Lapor',
            'C4' => 'No Tiket',
            'D4' => 'Billing',
            'E4' => 'No Layanan',
            'F4' => 'Nama Pelanggan',
            'G4' => 'No WA / HP',
            'H4' => 'Alamat Pelanggan',
            'I4' => 'Keterangan Laporan',
            'J4' => 'Action',
            'K4' => 'Teknisi',
            'L4' => 'Status',
            'M4' => 'Waktu Selesai'
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }

        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E3A8A'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '0F172A'],
                ],
            ],
        ];
        $sheet->getStyle('A4:M4')->applyFromArray($headerStyle);
        $sheet->getRowDimension(4)->setRowHeight(26);

        $row = 5;
        foreach ($tickets as $index => $ticket) {
            // User-supplied text is stored as plain strings so Excel never evaluates it as a formula.
            $sheet->setCellValue('A' . $row, $index + 1);
            $sheet->setCellValue('B' . $row, $ticket->created_at->format('d/m/Y H:i'));
            $sheet->setCellValueExplicit('C' . $row, $ticket->ticket_number, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D' . $row, $ticket->billingInstance->name ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $row, $ticket->no_services ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('F' . $row, (string) $ticket->customer_name, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('G' . $row, $ticket->customer_phone ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('H' . $row, $ticket->customer_address ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('I' . $row, (string) $ticket->keterangan_laporan, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('J' . $row, (string) $ticket->action_remark, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('K' . $row, $ticket->assignedTechnician->name ?? 'Belum Ditugaskan', DataType::TYPE_STRING);
            $sheet->setCellValue('L' . $row, strtoupper($ticket->status));
            $sheet->setCellValue('M' . $row, $ticket->closed_at ? $ticket->closed_at->format('d/m/Y H:i') : '-');

            if ($row % 2 === 0) {
                $sheet->getStyle('A' . $row . ':M' . $row)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F8FAFC');
            }

            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('C' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('E' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('G' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('L' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('M' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $statusCell = 'L' . $row;
            if ($ticket->status === 'pending') {
                $sheet->getStyle($statusCell)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('B45309'));
            } elseif ($ticket->status === 'process') {
                $sheet->getStyle($statusCell)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('1D4ED8'));
            } else {
                $sheet->getStyle($statusCell)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('047857'));
            }

            $row++;
        }

        $lastRow = max(5, $row - 1);
        $sheet->getStyle('A4:M' . $lastRow)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');

        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $response = new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }

    public function exportPdf(Request $request)
    {
        if ($rejected = $this->rejectInvalidPeriod($request)) {
            return $rejected;
        }

        $tickets = $this->getFilteredTickets($request);
        $filename = 'tickets_laporan_' . date('Ymd_His') . '.pdf';

        $selectedTenant = null;
        if ($request->filled('billing_instance_id')) {
            $selectedTenant = BillingInstance::find($request->billing_instance_id);
        }

        $selectedTechnician = null;
        if ($request->filled('technician_id')) {
            $selectedTechnician = User::find($request->technician_id);
        }

        $selectedGroup = null;
        if ($request->filled('technician_group_id')) {
            $selectedGroup = TechnicianGroup::find($request->technician_group_id);
        }

        $dateFilter = $this->ticketFilter->resolveDateFilter($request);
        $periodLabel = $dateFilter['label'] ?? 'Semua waktu';

        $canvas = $this->renderPdf($tickets, compact('selectedTenant', 'selectedTechnician', 'selectedGroup', 'periodLabel'));

        return response($canvas->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    // Dompdf needs about 1 MB per ticket, so the pages are rendered in parts onto one shared canvas.
    private function renderPdf(Collection $tickets, array $data): Canvas
    {
        set_time_limit(300);
        $canvas = null;

        foreach ($tickets->isEmpty() ? [$tickets] : $tickets->chunk(100) as $part) {
            $dompdf = Pdf::loadView('tickets.pdf', $data + [
                'tickets'   => $part,
                'total'     => $tickets->count(),
                'firstPart' => $canvas === null,
            ])->setPaper('a4', 'landscape')->getDomPDF();

            if ($canvas) {
                $canvas->new_page();
                $dompdf->setCanvas($canvas);
                $dompdf->getFontMetrics()->setCanvas($canvas);
            }

            $dompdf->render();
            $canvas = $dompdf->getCanvas();
            $font = $dompdf->getFontMetrics()->getFont('Helvetica');
            unset($dompdf);
            gc_collect_cycles();
        }

        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 26, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7, [0.29, 0.33, 0.41]);

        return $canvas;
    }
}
