<?php

namespace Database\Factories;

use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use App\Models\WorkOrderStatusChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrderStatusChange>
 */
class WorkOrderStatusChangeFactory extends Factory
{
    protected $model = WorkOrderStatusChange::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory(),
            'to_status' => WorkOrderStatus::InProgress,
        ];
    }
}
