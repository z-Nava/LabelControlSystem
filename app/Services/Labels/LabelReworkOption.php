<?php

namespace App\Services\Labels;

use App\Models\LabelWorkTask;
use Illuminate\Support\Collection;

final readonly class LabelReworkOption
{
    private function __construct(
        public LabelWorkTask $task,
        public ?LabelWorkTask $serial = null,
        public ?string $unavailable = null,
    ) {}

    public function key(): string
    {
        return $this->serial ? 'set-'.$this->serial->id : (string) $this->task->id;
    }

    public function quantity(): int
    {
        return min($this->task->quantity, $this->serial?->quantity ?? $this->task->quantity);
    }

    /** Use the full original release, including tasks still awaiting printing. */
    public static function fromTasks(Collection $tasks): Collection
    {
        $options = collect();
        foreach ($tasks->groupBy(self::originalGroup(...)) as $group) {
            if (! $group->contains('status', 'completed')) {
                continue;
            }
            $serials = $group->where('label_type', 'serial');
            if ($serials->isEmpty()) {
                foreach ($group->where('status', 'completed') as $task) {
                    $options->push(new self($task));
                }
                continue;
            }
            $ratings = $group->where('label_type', 'rating');
            foreach ($serials as $serial) {
                if ($ratings->count() !== 1) {
                    $options->push(new self($serial, unavailable: 'La requisición de origen no identifica una Rating única para esta Serial.'));
                    continue;
                }
                $rating = $ratings->first();
                $reason = $rating->status === 'completed' && $serial->status === 'completed'
                    ? null : 'Disponible cuando se complete la impresión de ambas etiquetas.';
                $options->push(new self($rating, $serial, $reason));
            }
        }

        return $options->keyBy(fn (self $option) => $option->key());
    }

    private static function originalGroup(LabelWorkTask $task): string
    {
        if (! in_array($task->label_type, ['serial', 'rating'], true)) {
            return 'task-'.$task->id;
        }
        if ($task->serial_range_id !== null) {
            return 'range-'.$task->serial_range_id;
        }

        // Historical tasks without a range use the original release's control identity.
        return json_encode([
            $task->jobs[0]['job_number'] ?? $task->job_number,
            $task->jobs[0]['model'] ?? $task->model,
            $task->label_type === 'rating' ? $task->part_number : $task->rating_part_number,
        ], JSON_THROW_ON_ERROR);
    }
}
