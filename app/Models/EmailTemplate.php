<?php

namespace App\Models;

use App\Enums\EmailTemplateType;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Reusable e-mail template (transactional or marketing).
 *
 * Table: `email_templates`
 */
class EmailTemplate extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'marketing',
    ];

    protected $fillable = [
        'name',
        'type',
        'subject',
        'html',
        'text',
        'variables',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EmailTemplateType::class,
            'variables' => 'array',
        ];
    }
}
