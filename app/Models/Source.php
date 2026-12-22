<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An application that sends notices, with its signing secret and field rules. */
class Source extends Model
{
    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'rules' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }
}
