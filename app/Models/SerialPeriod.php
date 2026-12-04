<?php

namespace App\Models;

use App\Support\SerialPeriods;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class SerialPeriod extends Model
{
    /**
     * Kept on the historical table to avoid rewriting established range foreign keys.
     */
    protected $table = 'serial_weeks';

    protected $guarded = ['id'];

    protected $casts = [
        'year' => 'integer',
        'week' => 'integer',
        'period_number' => 'integer',
        'last_serial_number' => 'integer',
        'opening_serial_number' => 'integer',
    ];

    public function ranges(): HasMany
    {
        return $this->hasMany(SerialRange::class, 'serial_week_id');
    }

    public function scopeWithRecordedFolios(Builder $query): void
    {
        $query->withMax('ranges as last_range_end', 'range_end')
            ->addSelect(['last_unit_number' => DB::table('serial_units')->selectRaw('max(serial_number)')
                ->whereColumn('serial_week_id', 'serial_weeks.id')]);
    }

    public function getLastRecordedFolioAttribute(): int
    {
        return max((int) $this->last_serial_number, (int) $this->last_range_end, (int) $this->last_unit_number);
    }

    public function getPeriodLabelAttribute(): string
    {
        if (! $this->period_type || ! $this->period_number) {
            return 'Control histórico · Semana '.$this->week;
        }

        $label = SerialPeriods::display($this->period_type, $this->period_number);

        return $this->period_type === SerialPeriods::MONTH
            ? $label.' · '.SerialPeriods::describe($this->period_type, $this->period_number)
            : $label;
    }
}
