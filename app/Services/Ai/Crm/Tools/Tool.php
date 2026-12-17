<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\User;
use App\Services\Ai\Crm\ToolResult;

/**
 * A read-only, permission-scoped capability of the internal assistant.
 *
 * Tools never write. Everything is computed with the permissions of the user who is chatting: a tool the user may
 * not use is not offered to the model, and run() is refused again server-side if it is called anyway.
 */
abstract class Tool
{
    abstract public function name(): string;

    /** Short English description for the model. */
    abstract public function description(): string;

    /** Romanian label for the quick-action button. */
    abstract public function label(): string;

    /**
     * JSON schema of the arguments.
     *
     * @return array<string, mixed>
     */
    abstract public function schema(): array;

    /**
     * Permissions the user needs (all of them).
     *
     * @return array<int, string>
     */
    abstract public function permissions(): array;

    /**
     * @param  array<string, mixed>  $args
     */
    abstract protected function handle(User $user, array $args): ToolResult;

    public function allowed(User $user): bool
    {
        foreach ($this->permissions() as $permission) {
            if (! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    final public function run(User $user, array $args): ToolResult
    {
        if (! $this->allowed($user)) {
            return ToolResult::error(__('ai.crm.tool_forbidden'));
        }

        return $this->handle($user, $args);
    }

    /**
     * Whether the tool can be run without arguments from a quick-action button.
     */
    public function quick(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function objectSchema(array $properties = [], array $required = []): array
    {
        return [
            'type' => 'object',
            'properties' => $properties === [] ? new \stdClass : $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     */
    protected function limit(array $args, int $default = 10, int $max = 20): int
    {
        return max(1, min($max, (int) ($args['limit'] ?? $default)));
    }
}
