<?php

namespace App\Mail\Crm;

use App\Models\Appointment;
use App\Services\Crm\Support\CrmMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AppointmentReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Appointment $appointment) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('crm.mail.reminder.subject', ['company' => CrmMail::companyName()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.crm.appointment-reminder', with: [
            'appointment' => $this->appointment,
            'company' => CrmMail::companyName(),
            'phone' => settings('company.phone'),
        ]);
    }
}
