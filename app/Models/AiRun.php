<?php

namespace App\Models;

use App\Agent\Action;
use App\Ai\Turn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One job done by one model: what it was asked, what it looked at, what it answered, what it cost
 * and what a person decided. It is stored in our own format, so it outlives any provider.
 */
class AiRun extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'queued', 'tokens_in' => 0, 'tokens_out' => 0];

    protected function casts(): array
    {
        return ['steps' => 'array', 'result' => 'array', 'cost_usd' => 'float', 'accepted' => 'boolean', 'passed' => 'boolean', 'decided_at' => 'datetime'];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(Notice::class);
    }

    public function count(Turn $turn): void
    {
        $this->model = $turn->model;
        $this->tokens_in += $turn->tokensIn;
        $this->tokens_out += $turn->tokensOut;
    }

    /** A run whose worker died would never finish, so after ten minutes without news it counts as failed. */
    public function isRunning(): bool
    {
        return in_array($this->status, ['queued', 'running'], true) && $this->updated_at->gt(now()->subMinutes(10));
    }

    /** Nobody has picked it up. Most likely the queue worker is off. */
    public function isStuck(): bool
    {
        return $this->isRunning() && $this->status === 'queued' && $this->updated_at->lt(now()->subSeconds(8));
    }

    public function action(): ?Action
    {
        return Action::tryFrom($this->result['action'] ?? '');
    }
}
