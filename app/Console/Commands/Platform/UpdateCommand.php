<?php

namespace App\Console\Commands\Platform;

use App\Platform\Update\Updater;
use Illuminate\Console\Command;
use Throwable;

/**
 * Command line access to the SAME updater the admin page uses.
 *   platform:update stage <zip>      verify + stage a package, prints the update id
 *   platform:update confirm <id>     accept the staged package
 *   platform:update step <id>        run ONE step (call repeatedly; each call is a fresh process,
 *                                    exactly like the web flow – required so new code is loaded after "apply")
 *   platform:update status <id>
 *   platform:update rollback         roll back the last completed update (then use `step`)
 */
class UpdateCommand extends Command
{
    protected $signature = 'platform:update {action : stage | confirm | step | status | rollback} {target? : package path or update id} {--files-only : (rollback) do not restore the database}';

    protected $description = 'Stage / apply / roll back a ZIP update from the command line (one step per invocation)';

    public function handle(Updater $updater): int
    {
        try {
            $target = (string) $this->argument('target');

            $state = match ($this->argument('action')) {
                'stage' => $updater->stage($target),
                'confirm' => $updater->confirm($target),
                'step' => $updater->step($target),
                'status' => $updater->state($target),
                'rollback' => $updater->rollbackLast(null, ! $this->option('files-only')),
                default => null,
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($state === null) {
            $this->error('Acțiune sau identificator necunoscut.');

            return self::FAILURE;
        }

        $this->line(json_encode([
            'id' => $state['id'], 'status' => $state['status'], 'mode' => $state['mode'], 'step' => $state['step'],
            'from' => $state['from_version'], 'to' => $state['to_version'], 'error' => $state['error'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $state['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
