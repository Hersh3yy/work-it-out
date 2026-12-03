<?php

declare(strict_types=1);

namespace App\Models;

use App\Fitness\Energy;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which energy one week leans on (the weekly talent point, game direction
 * decision 6): a choice, not a currency, and it does not save up.
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $week_of the Monday of the week
 * @property Energy $energy
 */
#[Fillable(['user_id', 'week_of', 'energy'])]
final class WeekFocus extends Model
{
    protected $table = 'week_focuses';

    protected function casts(): array
    {
        return ['week_of' => 'date', 'energy' => Energy::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
