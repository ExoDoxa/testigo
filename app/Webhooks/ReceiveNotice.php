<?php

namespace App\Webhooks;

use App\Models\Notice;
use App\Models\Source;
use Illuminate\Support\Arr;

/** Entry point for every webhook: store it first, then check it, then deliver it. */
class ReceiveNotice
{
    public function __construct(private PayloadChecker $checker, private DeliverNotice $deliver) {}

    public function __invoke(Source $source, string $body, ?string $signature): Notice
    {
        $payload = json_decode($body, true);
        $payload = is_array($payload) ? $payload : [];

        $notice = $source->notices()->make([
            // Broken bytes must not stop us from keeping the evidence.
            'payload' => mb_scrub($body, 'UTF-8'),
            'external_id' => $this->label($payload, 'id'),
            'type' => $this->label($payload, 'type'),
        ]);

        $problem = Signature::matches($body, $source->secret, $signature)
            ? $this->checker->check($body, $source->rules)
            : [Diagnosis::BadSignature, ['signature' => $signature === null ? 'absent' : 'different']];

        if ($problem !== null) {
            [$diagnosis, $details] = $problem;
            $notice->fill(['status' => NoticeStatus::Failed, 'diagnosis' => $diagnosis, 'details' => $details])->save();

            return $notice;
        }

        $notice->fill(['status' => NoticeStatus::Failed])->save();

        return ($this->deliver)($notice, $body);
    }

    private function label(array $payload, string $key): ?string
    {
        $value = Arr::get($payload, $key);

        return is_string($value) || is_int($value) ? mb_substr((string) $value, 0, 190) : null;
    }
}
