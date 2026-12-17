<?php

namespace App\Filament\Resources\System\Support;

use App\Support\Permissions;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;

/**
 * Grouped permission matrix (one checkbox list per module, labels from App\Support\Permissions).
 * Field names are "<prefix><module>"; `collect()` flattens the submitted state back to permission names.
 */
class PermissionMatrix
{
    /**
     * @param  array<int, string>|null  $only  restrict the offered permissions (null = all)
     * @return array<int, Component>
     */
    public static function components(string $prefix = 'perm_', ?array $only = null): array
    {
        $lists = [];

        foreach (Permissions::grouped() as $module => $names) {
            $options = [];

            foreach ($names as $name) {
                if ($only === null || in_array($name, $only, true)) {
                    $options[$name] = ucfirst((string) __('permissions.actions.'.explode('.', $name, 2)[1]));
                }
            }

            if ($options === []) {
                continue;
            }

            $lists[] = CheckboxList::make($prefix.$module)
                ->label((string) __('permissions.modules.'.$module))
                ->options($options)
                ->bulkToggleable(count($options) > 2)
                ->columns(1);
        }

        return [Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->schema($lists)];
    }

    /**
     * Split permission names into the per-module form state.
     *
     * @param  array<int, string>  $permissions
     * @return array<string, array<int, string>>
     */
    public static function state(array $permissions, string $prefix = 'perm_'): array
    {
        $state = [];

        foreach (array_keys(Permissions::grouped()) as $module) {
            $state[$prefix.$module] = [];
        }

        foreach ($permissions as $name) {
            $module = explode('.', $name, 2)[0];

            if (array_key_exists($prefix.$module, $state)) {
                $state[$prefix.$module][] = $name;
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $data  form state
     * @return array<int, string>
     */
    public static function collect(array $data, string $prefix = 'perm_'): array
    {
        $names = [];

        foreach (array_keys(Permissions::grouped()) as $module) {
            foreach ((array) ($data[$prefix.$module] ?? []) as $name) {
                if (is_string($name)) {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_unique(array_intersect($names, Permissions::all())));
    }

    /**
     * Remove the matrix fields from form data before it reaches the model.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function strip(array $data, string $prefix = 'perm_'): array
    {
        foreach (array_keys(Permissions::grouped()) as $module) {
            unset($data[$prefix.$module]);
        }

        return $data;
    }
}
