<?php

namespace App\Filament\Resources\Growth\EmailCampaigns\Pages;

use App\Filament\Resources\Growth\EmailCampaignResource;
use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use App\Services\EmailMarketing\AiCampaignDrafter;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * Editor header actions shared by the create and edit pages: AI draft (fills the form only – nothing is saved or
 * sent), preview and test-to-self of the current editor content.
 */
trait DraftsWithAi
{
    /**
     * @return array<int, Action>
     */
    protected function editorActions(): array
    {
        $current = fn (): array => [
            $this->data['subject'] ?? null, $this->data['preheader'] ?? null, $this->data['html'] ?? null, $this->data['text'] ?? null,
            $this->data['from_email'] ?? null, $this->data['from_name'] ?? null,
        ];

        return [
            Action::make('aiDraft')->label('Ciornă cu AI')->icon('heroicon-o-sparkles')->color('gray')
                ->authorize(fn (): bool => EmailCampaignResource::userCan('update') || EmailCampaignResource::userCan('create'))
                ->disabled(fn (): bool => ! app(AiCampaignDrafter::class)->isAvailable())
                ->tooltip(fn (): ?string => app(AiCampaignDrafter::class)->isAvailable() ? null : (string) __('growth.campaigns.ai.unavailable'))
                ->modalDescription('Asistentul propune un subiect și un text pe baza descrierii de mai jos. Rezultatul completează doar formularul: îl verificați, îl editați și îl salvați dumneavoastră. Nu se trimite nimic.')
                ->schema([
                    Textarea::make('brief')->label('Ce doriți să comunicați?')->required()->rows(4)->maxLength(2000)
                        ->helperText('Includeți doar fapte reale (servicii, perioadă, condiții). Asistentul nu are voie să inventeze prețuri, reduceri sau garanții.'),
                    TextInput::make('audience')->label('Cui se adresează (opțional)')->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $result = app(AiCampaignDrafter::class)->draft((string) $data['brief'], $data['audience'] ?? null);

                    if (! $result['ok']) {
                        Notification::make()->title('Ciorna nu a putut fi generată')->body($result['error'])->danger()->send();

                        return;
                    }

                    $this->data['subject'] = $result['subject'];
                    $this->data['html'] = $result['html'];
                    $this->data['text'] = null;
                    $this->data['ai_generated'] = true;

                    Notification::make()->title('Ciorna a fost completată în formular.')->body('Verificați fiecare afirmație înainte de salvare. Campania rămâne ciornă.')->success()->send();
                }),
            EmailTemplateResource::previewAction(fn (): array => array_slice($current(), 0, 4)),
            EmailTemplateResource::sendTestAction($current),
        ];
    }
}
