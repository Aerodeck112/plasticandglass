<?php

namespace App\Services\Crm\Console;

use App\Services\Crm\AppointmentService;
use Illuminate\Console\Command;

class SendAppointmentRemindersCommand extends Command
{
    use RecordsCronRun;

    protected $signature = 'crm:send-appointment-reminders';

    protected $description = 'Sends due appointment reminders (customer e-mail + notification to the assignee). Idempotent.';

    public function handle(AppointmentService $appointments): int
    {
        return $this->recorded(fn (): string => 'Reminders sent: '.$appointments->sendDueReminders());
    }
}
