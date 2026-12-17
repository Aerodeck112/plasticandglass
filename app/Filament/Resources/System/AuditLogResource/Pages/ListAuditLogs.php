<?php

namespace App\Filament\Resources\System\AuditLogResource\Pages;

use App\Filament\Resources\System\AuditLogResource;
use App\Services\System\AuditPresenter;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    public const EXPORT_LIMIT = 50000;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Exportă CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => AuditLogResource::canViewAny())
                ->modalDescription('Se exportă înregistrările care corespund filtrelor curente (cel mult '.number_format(self::EXPORT_LIMIT, 0, ',', '.').').')
                ->requiresConfirmation()
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(AuditLogResource::canViewAny(), 403);

        $query = $this->getFilteredTableQuery()->with('user')->reorder('id', 'desc')->limit(self::EXPORT_LIMIT);

        audit('audit_log.exported', null, ['rows' => (clone $query)->toBase()->getCountForPagination()]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM so Excel opens diacritics correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Data', 'Utilizator', 'Acțiune', 'Cod acțiune', 'Tip obiect', 'ID obiect', 'Valori vechi', 'Valori noi', 'Detalii', 'IP'], ';');

            foreach ($query->lazy(500) as $log) {
                fputcsv($out, array_map([AuditPresenter::class, 'csvSafe'], [
                    $log->id,
                    $log->created_at?->format('d.m.Y H:i:s'),
                    $log->user?->name ?? '',
                    AuditPresenter::actionLabel($log->action),
                    $log->action,
                    $log->subject_type ? AuditPresenter::typeLabel($log->subject_type) : '',
                    $log->subject_id,
                    $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                    $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                    $log->meta ? json_encode($log->meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                    $log->ip,
                ]), ';');
            }

            fclose($out);
        }, 'jurnal-audit-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
