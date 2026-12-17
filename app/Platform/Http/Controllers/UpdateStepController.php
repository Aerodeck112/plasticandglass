<?php

namespace App\Platform\Http\Controllers;

use App\Platform\Support\Maintenance;
use App\Platform\Update\Updater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Drives the updater one short step per request (called in a loop by the "Actualizări" page).
 * A plain controller on purpose: it loads very little framework code, which matters while
 * application files are being replaced. Reachable during maintenance (Maintenance::EXCEPT) but
 * always behind authentication + the `updates.install` permission + CSRF.
 */
class UpdateStepController extends Controller
{
    public function step(Request $request, Updater $updater, Maintenance $maintenance): JsonResponse
    {
        Gate::authorize('updates.install');

        $id = (string) $request->input('id');
        abort_if($updater->state($id) === null, 404);

        $state = $updater->step($id);

        return $this->respond($state, $maintenance);
    }

    public function status(Request $request, Updater $updater, Maintenance $maintenance): JsonResponse
    {
        Gate::authorize('updates.install');

        $state = $updater->state((string) $request->query('id'));
        abort_if($state === null, 404);

        return $this->respond($state, $maintenance);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function respond(array $state, Maintenance $maintenance): JsonResponse
    {
        $steps = $state['mode'] === 'rollback' ? Updater::ROLLBACK_STEPS : Updater::STEPS;
        $index = (int) array_search($state['step'], $steps, true);
        $done = in_array($state['status'], ['completed', 'rolled_back', 'failed'], true);

        $response = response()->json([
            'id' => $state['id'],
            'status' => $state['status'],
            'mode' => $state['mode'],
            'step' => $state['step'],
            'label' => Updater::LABELS[$state['step']] ?? $state['step'],
            'percent' => $done ? 100 : (int) round(100 * $index / count($steps)),
            'error' => $state['error'],
            'from_version' => $state['from_version'],
            'to_version' => $state['to_version'],
            'log' => array_slice($state['log'], -40),
        ])->header('Cache-Control', 'no-store');

        // Let this administrator keep using the panel while visitors see the maintenance page.
        if (! $done && ! empty($state['maintenance_secret']) && $maintenance->isDown()) {
            $response->withCookie($maintenance->bypassCookie($state['maintenance_secret']));
        }

        return $response;
    }
}
