<?php

namespace App\Models;

use App\Webhooks\Diagnosis;
use App\Webhooks\NoticeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One webhook as it arrived. The original payload is never changed. */
class Notice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => NoticeStatus::class,
            'diagnosis' => Diagnosis::class,
            'details' => 'array',
            'reply_approved_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class)->orderBy('id');
    }

    public function aiRuns(): HasMany
    {
        return $this->hasMany(AiRun::class)->orderBy('id');
    }

    public function latestRun(string $task): ?AiRun
    {
        return $this->aiRuns->where('task', $task)->last();
    }

    public function aiIsWorking(): bool
    {
        return $this->aiRuns->contains(fn (AiRun $run) => $run->isRunning());
    }

    public function aiIsStuck(): bool
    {
        return $this->aiRuns->contains(fn (AiRun $run) => $run->isStuck());
    }

    /** A notice with a bad signature is not proven to come from the sender, so nobody can push it through. */
    public function canResend(): bool
    {
        return $this->status === NoticeStatus::Failed && $this->diagnosis !== Diagnosis::BadSignature;
    }

    /** The payload to show in the editor: the last one tried, or the original. */
    public function latestPayload(): string
    {
        return $this->attempts->last()?->payload ?? $this->payload;
    }
}
