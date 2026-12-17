<?php

namespace App\Services\Crm\Support;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * Back-office link + short label of a CRM record (used by task lists and notifications).
 * Returns null for records the current user may not view.
 */
class RecordLink
{
    /** @var array<class-string<Model>, array{0: class-string, 1: string, 2: string}> model => [resource, permission, label attribute] */
    protected const MAP = [
        Lead::class => [LeadResource::class, 'leads.view', 'reference'],
        Customer::class => [CustomerResource::class, 'customers.view', 'display_name'],
        Vehicle::class => [VehicleResource::class, 'vehicles.view', 'plate'],
        Quote::class => [QuoteResource::class, 'quotes.view', 'number'],
        Claim::class => [ClaimResource::class, 'claims.view', 'number'],
        WorkOrder::class => [WorkOrderResource::class, 'work_orders.view', 'number'],
    ];

    public static function url(?Model $record): ?string
    {
        if (! $record || ! isset(self::MAP[$record::class])) {
            return null;
        }

        [$resource, $permission] = self::MAP[$record::class];

        if (! auth()->user()?->can($permission)) {
            return null;
        }

        return $resource::getUrl('view', ['record' => $record], panel: 'admin');
    }

    public static function label(?Model $record): ?string
    {
        if (! $record || ! isset(self::MAP[$record::class])) {
            return null;
        }

        $names = [Lead::class => 'Solicitare', Customer::class => 'Client', Vehicle::class => 'Autovehicul',
            Quote::class => 'Ofertă', Claim::class => 'Dosar', WorkOrder::class => 'Comandă'];

        return trim($names[$record::class].' '.(string) $record->getAttribute(self::MAP[$record::class][2]));
    }
}
