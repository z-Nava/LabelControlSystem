<?php

namespace App\Services\Labels;

use Illuminate\Support\Collection;

class LpkJobReservationCalculator
{
    /**
     * Reserve the largest Rating or Serial quantity per Job. Inner and Shipping
     * quantities are independent and do not consume production availability.
     *
     * @param  iterable<int, array<string, mixed>>  $labelGroups
     * @return Collection<string, int>
     */
    public function calculate(iterable $labelGroups): Collection
    {
        return collect($labelGroups)
            ->filter(fn (array $group): bool => in_array($group['label_type'] ?? '', ['serial', 'rating'], true))
            ->flatMap(fn (array $group): array => $group['items'] ?? [])
            ->filter(fn ($item): bool => is_array($item) && filled($item['job_number'] ?? null))
            ->groupBy(fn (array $item): string => strtoupper(trim((string) $item['job_number'])))
            ->map(fn (Collection $items): int => (int) $items->max('quantity'));
    }
}
