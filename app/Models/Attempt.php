<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One try at handing a notice to its destination. */
class Attempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['corrected' => 'boolean'];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(Notice::class);
    }
}
