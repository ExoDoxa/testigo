<?php

namespace App\Http\Controllers;

use App\Explain\RuleExplainer;
use App\Models\Source;
use App\Webhooks\ReceiveNotice;
use App\Webhooks\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(Request $request, Source $source, ReceiveNotice $receive, RuleExplainer $rules): JsonResponse
    {
        $body = $request->getContent();

        abort_if(strlen($body) > config('testigo.max_payload_bytes'), 413, 'Payload too large.');

        $notice = $receive($source, $body, $request->header(Signature::HEADER));

        return response()->json([
            'notice' => $notice->id,
            'status' => $notice->status,
            'diagnosis' => $notice->diagnosis,
            'hint' => $notice->diagnosis ? $rules->explain($notice, 'en')->developer : null,
        ], $notice->diagnosis?->httpStatus() ?? 202);
    }
}
