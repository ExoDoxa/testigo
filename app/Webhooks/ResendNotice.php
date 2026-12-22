<?php

namespace App\Webhooks;

use App\Models\Notice;
use Illuminate\Validation\ValidationException;

/** Sends a failed notice again, as it was or corrected by a person. */
class ResendNotice
{
    public function __construct(private PayloadChecker $checker, private DeliverNotice $deliver) {}

    public function __invoke(Notice $notice, string $body): Notice
    {
        if (! $notice->canResend()) {
            throw ValidationException::withMessages(['payload' => __('testigo.resend.blocked')]);
        }

        if ($problem = $this->checker->check($body, $notice->source->rules)) {
            [$diagnosis, $details] = $problem;

            throw ValidationException::withMessages([
                'payload' => __("testigo.resend.{$diagnosis->value}", $this->words($details)),
            ]);
        }

        // The ID is what stops a repeated event, so a correction cannot change it.
        $id = (string) json_decode($body, true)['id'];

        if ($notice->external_id !== null && $id !== $notice->external_id) {
            throw ValidationException::withMessages(['payload' => __('testigo.resend.id_changed')]);
        }

        if ($notice->external_id === null) {
            $notice->update(['external_id' => $id]);
        }

        return ($this->deliver)($notice, $body, corrected: $body !== $notice->payload);
    }

    private function words(array $details): array
    {
        foreach (['expected', 'received'] as $key) {
            if (isset($details[$key])) {
                $details[$key] = __("testigo.types.{$details[$key]}");
            }
        }

        return $details;
    }
}
