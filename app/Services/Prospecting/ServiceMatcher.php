<?php

namespace App\Services\Prospecting;

use App\Models\Service;
use App\Services\Prospecting\Support\TextNormalizer;
use Illuminate\Support\Collection;

/**
 * Matches a prospect's industry category against the REAL published services of the company (table `services`).
 * Nothing is invented: when no published service matches, the result is empty.
 */
class ServiceMatcher
{
    /** Needs typically associated with each category, as keywords searched in the service title/category/excerpt. */
    public const NEEDS = [
        'fleet' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'luneta', 'far', 'plastic', 'bara', 'tinichigerie', 'vopsi', 'polish', 'flota', 'daun', 'caroserie'],
        'transport' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'bara', 'tinichigerie', 'vopsi', 'camion', 'autoutilitar', 'caroserie'],
        'courier' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'bara', 'tinichigerie', 'vopsi', 'autoutilitar', 'caroserie'],
        'distribution' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'bara', 'tinichigerie', 'vopsi', 'autoutilitar', 'caroserie'],
        'logistics' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'bara', 'tinichigerie', 'vopsi', 'camion', 'caroserie'],
        'rent_a_car' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'bara', 'polish', 'detailing', 'vopsi', 'tinichigerie', 'zgarietur', 'caroserie', 'daun'],
        'car_dealer' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'polish', 'detailing', 'far', 'plastic', 'parbriz', 'vopsi', 'zgarietur', 'folie', 'caroserie'],
        'car_park' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'polish', 'detailing', 'far', 'plastic', 'parbriz', 'vopsi', 'caroserie'],
        'leasing' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'tinichigerie', 'vopsi', 'daun', 'plastic', 'far', 'caroserie'],
        'insurance_broker' => ['daun', 'parbriz', 'geam', 'tinichigerie', 'vopsi', 'asigur', 'caroserie'],
        'construction' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'utilaj', 'autoutilitar', 'tinichigerie', 'caroserie'],
        'commercial_vehicles' => ['mecanic', 'diagnoz', 'climatiz', 'electric', 'parbriz', 'geam', 'far', 'plastic', 'bara', 'camion', 'autoutilitar', 'tinichigerie', 'caroserie'],
        'auto_service' => ['parbriz', 'geam', 'far', 'plastic', 'bara', 'luneta'],
    ];

    /** @var Collection<int, Service>|null */
    protected ?Collection $services = null;

    /**
     * @return array<int, array{id: int, title: string, slug: string, matched: array<int, string>}>
     */
    public function match(?string $industryCategory): array
    {
        $needs = self::NEEDS[$industryCategory] ?? null;

        if ($needs === null) {
            return [];
        }

        $matches = [];

        foreach ($this->services() as $service) {
            $haystack = TextNormalizer::plain($service->title.' '.$service->short_title.' '.$service->category.' '.$service->excerpt);
            $found = array_values(array_filter($needs, fn (string $need) => str_contains($haystack, $need)));

            if ($found !== []) {
                $matches[] = ['id' => (int) $service->id, 'title' => (string) $service->title, 'slug' => (string) $service->slug, 'matched' => $found];
            }
        }

        usort($matches, fn ($a, $b) => [count($b['matched']), $a['id']] <=> [count($a['matched']), $b['id']]);

        return array_slice($matches, 0, 6);
    }

    public function flush(): void
    {
        $this->services = null;
    }

    /**
     * @return Collection<int, Service>
     */
    protected function services(): Collection
    {
        return $this->services ??= Service::query()->published()->ordered()->get(['id', 'title', 'short_title', 'slug', 'category', 'excerpt']);
    }
}
