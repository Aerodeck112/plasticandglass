<?php

namespace App\Filament\Resources\Crm\Concerns;

use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reusable form pieces of the CRM resources (customer / vehicle / user pickers).
 */
class CrmForm
{
    /** @return array<int, string> */
    public static function users(): array
    {
        return User::query()->active()->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function userSelect(string $name = 'assigned_to', string $label = 'Responsabil'): Select
    {
        return Select::make($name)->label($label)->options(fn (): array => self::users())->searchable()->preload();
    }

    public static function customerSelect(string $name = 'customer_id'): Select
    {
        return Select::make($name)
            ->label('Client')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => self::searchCustomers($search))
            ->getOptionLabelUsing(fn ($value): ?string => Customer::query()->find($value)?->display_name)
            ->live();
    }

    /** @return array<int, string> */
    public static function searchCustomers(string $search): array
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($search)).'%';

        return Customer::query()
            ->whereNull('anonymized_at')
            ->where(function (Builder $q) use ($like): void {
                $q->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('cui', 'like', $like);
            })
            ->orderBy('id', 'desc')
            ->limit(25)
            ->get()
            ->mapWithKeys(fn (Customer $c): array => [$c->getKey() => trim($c->display_name.' '.($c->phone ? '· '.$c->phone : ''))])
            ->all();
    }

    public static function vehicleSelect(string $name = 'vehicle_id', string $customerField = 'customer_id'): Select
    {
        return Select::make($name)
            ->label('Autovehicul')
            ->searchable()
            ->options(fn (Get $get): array => filled($get($customerField))
                ? Vehicle::query()->where('customer_id', $get($customerField))->limit(50)->get()->mapWithKeys(fn (Vehicle $v): array => [$v->getKey() => $v->label])->all()
                : [])
            ->getSearchResultsUsing(function (string $search, Get $get) use ($customerField): array {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($search)).'%';
                $normalized = '%'.(Vehicle::normalizePlate($search) ?? '').'%';

                return Vehicle::query()
                    ->when(filled($get($customerField)), fn (Builder $q) => $q->where('customer_id', $get($customerField)))
                    ->where(fn (Builder $q) => $q->where('plate', 'like', $normalized)->orWhere('vin', 'like', $normalized)
                        ->orWhere('make', 'like', $term)->orWhere('model', 'like', $term))
                    ->limit(25)->get()
                    ->mapWithKeys(fn (Vehicle $v): array => [$v->getKey() => $v->label])->all();
            })
            ->getOptionLabelUsing(fn ($value): ?string => Vehicle::query()->find($value)?->label);
    }

    /** Streams rows as a UTF-8 CSV (with BOM, `;` separator – opens correctly in Excel with Romanian locale). */
    public static function csv(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';');
            foreach ($rows as $row) {
                // neutralise spreadsheet formulas (CSV injection)
                fputcsv($out, array_map(fn ($value) => is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value, $row), ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
