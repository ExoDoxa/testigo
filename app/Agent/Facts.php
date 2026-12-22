<?php

namespace App\Agent;

use App\Explain\Redactor;
use App\Explain\RuleExplainer;
use App\Models\Attempt;
use App\Models\Notice;
use App\Webhooks\Destinations\SimulatedStore;
use App\Webhooks\Diagnosis;
use App\Webhooks\FieldFix;
use App\Webhooks\NoticeStatus;
use App\Webhooks\PayloadChecker;

/**
 * All that the agent can find out about a notice. This is the privacy border:
 * it has field names, types and counts, not the payment's values. The store's reply is the one free text,
 * and it goes through Redactor first.
 */
readonly class Facts
{
    /**
     * @param  list<array{field: string, expected: string, state: string, note?: string}>  $fields
     * @param  array{answering_now: ?bool, last_deliveries: list<array>}  $store
     * @param  array{fixed_before: int, by_correcting: int, by_resending_unchanged: int}  $similar
     */
    public function __construct(
        public Diagnosis $diagnosis,
        public bool $canResend,
        public ?string $storeSaid,
        public array $fields,
        public array $store,
        public array $similar,
    ) {}

    public static function of(Notice $notice): self
    {
        $body = $notice->latestPayload();
        $response = $notice->details['response'] ?? null;

        return new self(
            $notice->diagnosis,
            $notice->canResend(),
            $response === null ? null : app(Redactor::class)->text(RuleExplainer::readable($response)),
            array_map(fn (string $field, string $type) => self::field($body, $field, $type), array_keys($notice->source->rules), $notice->source->rules),
            self::store($notice),
            self::similar($notice),
        );
    }

    /** @return array{field: string, expected: string, state: string, note?: string}|null */
    public function fieldNamed(?string $name): ?array
    {
        return collect($this->fields)->firstWhere('field', $name);
    }

    private static function field(string $body, string $field, string $type): array
    {
        [$problem, $details] = app(PayloadChecker::class)->check($body, [$field => $type]) ?? [null, []];

        $found = ['field' => $field, 'expected' => $type, 'state' => match ($problem) {
            null => 'ok',
            Diagnosis::MissingField => 'missing',
            Diagnosis::BrokenJson => 'unreadable',
            default => "wrong type: {$details['received']}",
        }];

        if ($problem === Diagnosis::WrongType && $type === 'number') {
            $clear = (app(FieldFix::class)->for($body, [$field => $type])['suggestion'] ?? '') !== '';
            $found['note'] = $clear ? 'It is a number written as text. It can be converted without guessing.' : 'It cannot be read as a number.';
        }

        return $found;
    }

    private static function store(Notice $notice): array
    {
        $attempts = Attempt::whereHas('notice', fn ($query) => $query->where('source_id', $notice->source_id))->latest('id')->limit(5)->get();

        return [
            // A real destination has no "are you there?" button, so only the simulated store can answer this.
            'answering_now' => $notice->source->destination_url === null ? SimulatedStore::isOn() : null,
            'last_deliveries' => $attempts->map(fn (Attempt $attempt) => [
                'status_code' => $attempt->status_code,
                'minutes_ago' => (int) $attempt->created_at->diffInMinutes(now()),
            ])->all(),
        ];
    }

    private static function similar(Notice $notice): array
    {
        $fixed = Notice::with('attempts')->where('source_id', $notice->source_id)->where('diagnosis', $notice->diagnosis)
            ->where('status', NoticeStatus::Delivered)->latest('id')->limit(50)->get()
            ->filter(fn (Notice $other) => ($other->details['field'] ?? null) === ($notice->details['field'] ?? null));
        $corrected = $fixed->filter(fn (Notice $other) => (bool) $other->attempts->last()?->corrected)->count();

        return ['fixed_before' => $fixed->count(), 'by_correcting' => $corrected, 'by_resending_unchanged' => $fixed->count() - $corrected];
    }
}
