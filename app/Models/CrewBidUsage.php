<?php

namespace App\Models;

use App\Enums\CrewBidActivity;
use Database\Factories\CrewBidUsageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Daily K4 Bids usage per user. It must not hold line choices or preferences, which stay encrypted in the workspace. */
#[Fillable(['user_id', 'used_on', 'activity', 'uses'])]
class CrewBidUsage extends Model
{
    /** @use HasFactory<CrewBidUsageFactory> */
    use HasFactory;

    /** @return array{used_on: 'immutable_date:Y-m-d', activity: 'App\Enums\CrewBidActivity', uses: 'integer'} */
    protected function casts(): array
    {
        return ['used_on' => 'immutable_date:Y-m-d', 'activity' => CrewBidActivity::class, 'uses' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
