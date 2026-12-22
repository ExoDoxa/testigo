<?php

namespace App\Webhooks;

use App\Models\Notice;
use App\Webhooks\Destinations\Destination;
use App\Webhooks\Destinations\HttpDestination;
use App\Webhooks\Destinations\SimulatedStore;
use Illuminate\Support\Facades\Cache;

/** Hands a checked notice to its destination, never the same event twice. */
class DeliverNotice
{
    public function __invoke(Notice $notice, string $body, bool $corrected = false): Notice
    {
        // Two copies of an event can arrive at the same moment. The lock makes the second one wait.
        $key = "testigo.deliver.{$notice->source_id}.".sha1($notice->external_id ?? "notice-{$notice->id}");

        return Cache::lock($key, 15)->block(10, fn () => $this->deliver($notice, $body, $corrected));
    }

    private function deliver(Notice $notice, string $body, bool $corrected): Notice
    {
        // Another request may have delivered this same notice while we waited.
        $notice->refresh();

        if ($notice->status === NoticeStatus::Delivered) {
            return $notice;
        }

        $first = $this->sameEvent($notice)?->where('status', NoticeStatus::Delivered)->first();

        if ($first !== null) {
            $notice->update([
                'status' => NoticeStatus::Ignored,
                'diagnosis' => Diagnosis::Duplicate,
                'details' => ['first_notice' => $first->id],
            ]);

            return $notice;
        }

        $start = hrtime(true);
        $result = $this->destinationFor($notice)->send($body);

        $notice->attempts()->create([
            'corrected' => $corrected,
            'payload' => $body,
            'status_code' => $result->statusCode,
            'response' => $result->response,
            'duration_ms' => intdiv(hrtime(true) - $start, 1_000_000),
        ]);
        $notice->unsetRelation('attempts');

        if ($diagnosis = $result->diagnosis()) {
            $notice->update([
                'status' => NoticeStatus::Failed,
                'diagnosis' => $diagnosis,
                'details' => ['status_code' => $result->statusCode, 'response' => $result->response],
            ]);

            return $notice;
        }

        // The diagnosis stays: it is the record of what went wrong before it worked.
        $notice->update(['status' => NoticeStatus::Delivered]);
        $this->sameEvent($notice)?->where('status', NoticeStatus::Failed)
            ->where('diagnosis', '!=', Diagnosis::BadSignature)
            ->update(['status' => NoticeStatus::Resolved]);

        return $notice;
    }

    private function sameEvent(Notice $notice)
    {
        return $notice->external_id === null ? null : Notice::query()
            ->where('source_id', $notice->source_id)
            ->where('external_id', $notice->external_id)
            ->whereKeyNot($notice->id);
    }

    private function destinationFor(Notice $notice): Destination
    {
        $url = $notice->source->destination_url;

        return $url === null ? new SimulatedStore : new HttpDestination($url);
    }
}
