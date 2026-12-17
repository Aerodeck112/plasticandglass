# Team brief (common to all module teams)

Project: /home/user/plasticandglass — Laravel 13, Filament 5.12, PHP 8.3. Read `CLAUDE.md`, `docs/ARCHITECTURE.md`,
`docs/DATABASE_SCHEMA.md` first, then the models (`app/Models`), enums (`app/Enums`) and helpers (`app/Support`) you need.

Core is finished and tested. Facts you must know:
- Do NOT modify core migrations/models/enums. If you really need a schema change, add a NEW migration and report it.
  Small additive model changes (a relation/scope) are OK if they cannot break others; report them.
- Morph map is registered: `*_type` columns hold aliases (`lead`, `work_order`…) – always use `$model->getMorphClass()`.
- Relations: `communications()` morph is named `related`; notes relation is `crmNotes()` (trait HasNotes); workshop resources model is
  `WorkshopResource`; lead stage relation is `stage()` (FK `pipeline_stage_id`); `Lead::moveToStage()`, `Claim::transitionTo()`,
  `WorkOrder::transitionTo()` record history – use them.
- Helpers: `settings('group.key', $default)`, `Settings::set/setEncrypted`, `audit($action, $subject, $meta)`,
  `ReferenceNumber::next($type)`, `Money::totals()`, `Tokens::generate/hash/verify/fingerprint`, `PortalToken::issue()/findValid()`,
  `Quote::issuePublicToken()/findByPublicToken()`.
- Permissions: `module.action` (see `App\Support\Permissions`). Every Filament resource/page/action must check them
  (`canViewAny/canCreate/canEdit/canDelete`, `->visible()/->authorize()` on actions). super-admin bypasses via Gate::before.
- Filament 5: confirm every API against `vendor/filament/**` source – do not rely on memories of v3 (namespaces for
  schemas/actions/tables changed). Navigation groups are constants in `AdminPanelProvider::NAVIGATION_GROUPS`.
- Mail: two mailers exist/will exist in config: `transactional` (default) and `marketing`; the System team configures both from settings
  at runtime. Use `Mail::mailer('transactional')` / `Mail::mailer('marketing')`. In tests use `Mail::fake()`.
- AI contract (implemented by the AI team in `app/Services/Ai/AiManager.php`, resolve from the container):
  `isConfigured(): bool`; `generate(string $feature, string $system, string $user, array $options = []): AiResult`
  where `AiResult` has `bool $ok`, `?string $text`, `?string $error`. It enforces limits/cost logging itself. Callers must work
  (with a deterministic template fallback) when `isConfigured()` is false, and must treat output as a draft to be reviewed.
- Scheduled tasks: `routes/schedule/<module>.php` using `Schedule::command(...)`. Bindings/listeners: your own
  `app/Providers/Modules/<Module>ServiceProvider.php`. Lang: `lang/ro/<module>.php`.

Working rules (several teams edit this working tree at the same time):
- Touch only the paths your module owns (CLAUDE.md table + your brief). Never edit `bootstrap/*`, `composer.json`, `package.json`,
  `AdminPanelProvider` unless your brief says you own that.
- No `composer require` / `npm install`. No commits. No `migrate:fresh` on the default dev DB – for manual checks use
  `DB_DATABASE=/tmp/claude-0/s/793057142580/scratchpad/<module>.sqlite` with `migrate --seed` and your own `serve` port; stop servers you start.
- Tests: write real feature tests for every screen/endpoint/service (Livewire::test for Filament pages incl. permission denial).
  Run your module's tests while working; at the end run the full `php artisan test` once and report failures that belong to others
  without fixing them (another team may be mid-edit; re-run once before concluding).
- Romanian UI with diacritics. No invented company facts, no fake data in seeders, no dead buttons, no TODO placeholders presented as features.
- If something can't be finished or verified, say so explicitly – an honest "not done" is required, never claim untested work as done.

Final report format: (1) what was built – screens/routes/commands/services; (2) how it was verified – exact test counts, manual checks;
(3) NOT done / partial / unverified; (4) deviations and anything other teams or the lead must know (new permissions, settings keys, migrations).
Also append a section for your module to the docs your brief names.
