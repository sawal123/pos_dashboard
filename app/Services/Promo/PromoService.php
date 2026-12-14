<?php

namespace App\Services\Promo;

use App\Enums\PromoScope;
use App\Enums\PromoStatus;
use App\Models\Business;
use App\Models\Promo;
use App\Models\PromoTarget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dashboard CRUD for server-defined promos (PROMO-D01).
 */
final class PromoService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data): Promo
    {
        return DB::transaction(function () use ($business, $data): Promo {
            $promo = Promo::create($this->attributes($business, $data));
            $this->syncTargets($promo, $data);
            $this->syncOutlets($promo, $data);
            $this->assertNoConflict($promo);

            return $promo->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Promo $promo, array $data): Promo
    {
        return DB::transaction(function () use ($promo, $data): Promo {
            $promo->fill($this->attributes($promo->business ?? Business::findOrFail($promo->business_id), $data));
            $promo->save();
            $this->syncTargets($promo, $data);
            $this->syncOutlets($promo, $data);
            $this->assertNoConflict($promo);

            return $promo->refresh();
        });
    }

    public function updateStatus(Promo $promo, string $status): void
    {
        $promo->status = $status;
        $promo->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(Business $business, array $data): array
    {
        return [
            'business_id' => $business->id,
            'name' => trim((string) ($data['name'] ?? '')),
            'code' => $this->nullableString($data['code'] ?? null),
            'discount_type' => (string) $data['discount_type'],
            'discount_value' => (int) ($data['discount_value'] ?? 0),
            'scope' => (string) ($data['scope'] ?? PromoScope::All->value),
            'min_purchase' => (int) ($data['min_purchase'] ?? 0),
            'max_discount' => isset($data['max_discount']) && $data['max_discount'] !== '' ? (int) $data['max_discount'] : null,
            'weekdays' => $this->weekdays($data['weekdays'] ?? null),
            'starts_at' => $this->date($data['starts_at'] ?? null),
            'ends_at' => $this->date($data['ends_at'] ?? null, true),
            'start_time' => $this->nullableString($data['start_time'] ?? null),
            'end_time' => $this->nullableString($data['end_time'] ?? null),
            'usage_limit_total' => isset($data['usage_limit_total']) && $data['usage_limit_total'] !== '' ? (int) $data['usage_limit_total'] : null,
            'usage_limit_per_customer' => isset($data['usage_limit_per_customer']) && $data['usage_limit_per_customer'] !== '' ? (int) $data['usage_limit_per_customer'] : null,
            'priority' => (int) ($data['priority'] ?? 0),
            'is_stackable' => (bool) ($data['is_stackable'] ?? false),
            'status' => (string) ($data['status'] ?? PromoStatus::Draft->value),
            'outlet_scope' => (isset($data['outlet_scope']) && $data['outlet_scope'] === Promo::OUTLET_SCOPE_SELECTED)
                ? Promo::OUTLET_SCOPE_SELECTED
                : Promo::OUTLET_SCOPE_ALL,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncOutlets(Promo $promo, array $data): void
    {
        if ($promo->outlet_scope !== Promo::OUTLET_SCOPE_SELECTED) {
            $promo->outlets()->detach();

            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($data['outlet_ids'] ?? null) ? $data['outlet_ids'] : []))));
        $pivot = [];
        foreach ($ids as $outletId) {
            $pivot[$outletId] = ['business_id' => $promo->business_id];
        }
        $promo->outlets()->sync($pivot);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncTargets(Promo $promo, array $data): void
    {
        $promo->targets()->delete();

        if ((string) $promo->scope === PromoScope::All->value) {
            return;
        }

        $targets = $data['targets'] ?? [];
        if (! is_array($targets)) {
            return;
        }

        foreach ($targets as $target) {
            if (! is_array($target) || ! isset($target['id'])) {
                continue;
            }

            PromoTarget::create([
                'business_id' => $promo->business_id,
                'promo_id' => $promo->id,
                'target_type' => (string) ($target['type'] ?? PromoScope::Product->value),
                'target_id' => (int) $target['id'],
            ]);
        }
    }

    private function assertNoConflict(Promo $promo): void
    {
        if ((string) $promo->status !== PromoStatus::Active->value || $promo->is_stackable) {
            return;
        }

        $query = Promo::query()
            ->where('business_id', $promo->business_id)
            ->where('status', PromoStatus::Active->value)
            ->where('is_stackable', false)
            ->whereKeyNot($promo->id);

        if ($promo->starts_at !== null) {
            $query->where(function ($sub) use ($promo): void {
                $sub->whereNull('ends_at')->orWhere('ends_at', '>=', $promo->starts_at);
            });
        }

        if ($promo->ends_at !== null) {
            $query->where(function ($sub) use ($promo): void {
                $sub->whereNull('starts_at')->orWhere('starts_at', '<=', $promo->ends_at);
            });
        }

        $candidates = $query->get();

        foreach ($candidates as $candidate) {
            if ($this->hasDistinctCodes($promo, $candidate)) {
                continue;
            }

            if (! $this->sharesSchedule($promo, $candidate)) {
                continue;
            }

            if ($this->sharesTargets($promo, $candidate)) {
                throw ValidationException::withMessages([
                    'name' => 'Sudah ada promo aktif dengan target dan periode yang sama.',
                ]);
            }
        }
    }

    private function hasDistinctCodes(Promo $first, Promo $second): bool
    {
        $firstCode = $this->nullableString($first->code);
        $secondCode = $this->nullableString($second->code);

        return $firstCode !== null
            && $secondCode !== null
            && strcasecmp($firstCode, $secondCode) !== 0;
    }

    private function sharesSchedule(Promo $first, Promo $second): bool
    {
        $firstWeekdays = is_array($first->weekdays) ? array_map('intval', $first->weekdays) : [];
        $secondWeekdays = is_array($second->weekdays) ? array_map('intval', $second->weekdays) : [];

        if ($firstWeekdays !== [] && $secondWeekdays !== [] && array_intersect($firstWeekdays, $secondWeekdays) === []) {
            return false;
        }

        $firstStart = $this->nullableString($first->start_time);
        $firstEnd = $this->nullableString($first->end_time);
        $secondStart = $this->nullableString($second->start_time);
        $secondEnd = $this->nullableString($second->end_time);

        if ($firstStart !== null && $firstEnd !== null && $secondStart !== null && $secondEnd !== null) {
            if ($firstEnd < $secondStart || $secondEnd < $firstStart) {
                return false;
            }
        }

        return true;
    }

    private function sharesTargets(Promo $first, Promo $second): bool
    {
        if (! $this->sharesOutlets($first, $second)) {
            return false;
        }

        if ((string) $first->scope !== (string) $second->scope) {
            return false;
        }

        if ((string) $first->scope === PromoScope::All->value) {
            return true;
        }

        $firstIds = $first->targets()->pluck('target_id')->map(static fn ($id): int => (int) $id)->all();
        $secondIds = $second->targets()->pluck('target_id')->map(static fn ($id): int => (int) $id)->all();

        if ($firstIds === [] || $secondIds === []) {
            return true;
        }

        return array_intersect($firstIds, $secondIds) !== [];
    }

    private function sharesOutlets(Promo $first, Promo $second): bool
    {
        if ($first->outlet_scope !== Promo::OUTLET_SCOPE_SELECTED || $second->outlet_scope !== Promo::OUTLET_SCOPE_SELECTED) {
            return true;
        }

        $firstOutlets = $first->outlets()->pluck('outlets.id')->map(fn ($id) => (int) $id)->all();
        $secondOutlets = $second->outlets()->pluck('outlets.id')->map(fn ($id) => (int) $id)->all();

        if ($firstOutlets === [] || $secondOutlets === []) {
            return false;
        }

        return array_intersect($firstOutlets, $secondOutlets) !== [];
    }

    /**
     * @return array<int, int>|null
     */
    private function weekdays(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        return array_values(array_map(static fn (mixed $day): int => (int) $day, $value));
    }

    private function date(mixed $value, bool $endOfDay = false): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        $parsed = Carbon::parse($trimmed);

        if ($endOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            return $parsed->endOfDay();
        }

        return $parsed;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
