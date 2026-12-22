<?php

namespace App\Http\Controllers;

use App\Demo\DemoCases;
use App\Explain\Explanation;
use App\Explain\RuleExplainer;
use App\Models\Notice;
use App\Webhooks\Destinations\SimulatedStore;
use App\Webhooks\Diagnosis;
use App\Webhooks\FieldFix;
use App\Webhooks\NoticeStatus;
use App\Webhooks\ResendNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PanelController extends Controller
{
    public function __construct(private RuleExplainer $rules) {}

    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), ['pending', 'delivered'], true) ? $request->query('view') : 'all';
        $leg = in_array($request->query('leg'), ['sender', 'destination'], true) ? $request->query('leg') : null;
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';

        return view('index', [
            'notices' => Notice::with('source')
                ->when($view === 'pending', fn ($query) => $query->where('status', NoticeStatus::Failed))
                ->when($view === 'delivered', fn ($query) => $query->whereIn('status', [NoticeStatus::Delivered, NoticeStatus::Resolved]))
                ->when($leg, fn ($query) => $query->where('status', NoticeStatus::Failed)->whereIn('diagnosis', Diagnosis::onLeg($leg)))
                ->when($search !== '', fn ($query) => $query->whereLike('payload', '%'.addcslashes($search, '%_\\').'%'))
                ->latest('id')->simplePaginate(12)->withQueryString(),
            'titles' => fn (Notice $notice) => $this->titleFor($notice),
            'counts' => [
                'pending' => $this->pending()->count(),
                'sender' => $this->pending()->whereIn('diagnosis', Diagnosis::onLeg('sender'))->count(),
                'destination' => $this->pending()->whereIn('diagnosis', Diagnosis::onLeg('destination'))->count(),
            ],
            'view' => $view,
            'leg' => $leg,
            'search' => $search,
            'latest' => (int) Notice::max('id'),
            'storeOn' => SimulatedStore::isOn(),
        ]);
    }

    /** Lets the open list know that something new arrived. */
    public function pulse(): JsonResponse
    {
        return response()->json(['latest' => (int) Notice::max('id'), 'pending' => $this->pending()->count()]);
    }

    public function show(Notice $notice, FieldFix $fixes): View
    {
        $draft = old('payload', $notice->latestPayload());

        return view('show', [
            'notice' => $notice->load('attempts', 'source', 'aiRuns'),
            'title' => $this->titleFor($notice),
            'explanation' => $this->explanationFor($notice),
            'investigation' => $notice->latestRun('investigate'),
            'writing' => $notice->latestRun('explain'),
            'draft' => $draft,
            'fix' => $notice->canResend() ? $fixes->for($draft, $notice->source->rules) : null,
            'next' => $this->pending()->whereKeyNot($notice->id)->orderByRaw('id > ?', [$notice->id])->latest('id')->first(),
            'storeOn' => SimulatedStore::isOn(),
        ]);
    }

    public function resend(Request $request, Notice $notice, ResendNotice $resend, FieldFix $fixes): RedirectResponse
    {
        $request->validate([
            'payload' => ['required', 'string', 'max:'.config('testigo.max_payload_bytes')],
            'value' => ['nullable', 'string', 'max:500'],
        ]);

        // Browsers send line breaks as CRLF and Laravel trims fields. Undo that, so an unedited payload is resent byte for byte.
        $body = str_replace("\r\n", "\n", $request->input('payload'));
        $before = $notice->latestPayload();
        $body = $body === trim(str_replace("\r\n", "\n", $before)) ? $before : $body;

        if ($request->has('value') && $fix = $fixes->for($body, $notice->source->rules)) {
            $fixed = $fixes->apply($body, $fix, (string) $request->input('value'));

            if ($fixed === null) {
                return to_route('notices.show', $notice)->withInput(['payload' => $body, 'value' => $request->input('value')])
                    ->withErrors(['value' => __("testigo.fix.invalid_{$fix['type']}")]);
            }

            $body = $fixed;
        }

        try {
            $result = $resend($notice, $body);
        } catch (ValidationException $problem) {
            // Keep what was already corrected, so the person can go on to the next value.
            return to_route('notices.show', $notice)->withInput(['payload' => $body])->withErrors($problem->errors());
        }

        return to_route('notices.show', $notice)
            ->with('message', __("testigo.resend.{$result->status->value}"))
            ->with('sent', $result->status->value);
    }

    public function approveReply(Request $request, Notice $notice): RedirectResponse
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:2000']]);
        $notice->update($data + ['reply_approved_at' => now()]);

        return to_route('notices.show', $notice)->with('message', __('testigo.show.reply_saved'));
    }

    public function sendDemo(Request $request, DemoCases $cases): RedirectResponse
    {
        $data = $request->validate(['case' => ['required', Rule::in(DemoCases::NAMES)]]);

        return to_route('notices.show', $cases->send($data['case']));
    }

    public function switchStore(Request $request): RedirectResponse
    {
        SimulatedStore::turn($request->boolean('on'));

        return back();
    }

    public function language(string $locale): RedirectResponse
    {
        session(['locale' => $locale]);

        return back();
    }

    private function titleFor(Notice $notice): string
    {
        return match (true) {
            $notice->status === NoticeStatus::Delivered => __($notice->diagnosis ? 'testigo.show.fixed_title' : 'testigo.show.delivered_title'),
            $notice->status === NoticeStatus::Resolved => __('testigo.show.resolved_title'),
            $notice->diagnosis === null => __('testigo.show.unknown_title'),
            default => $this->rules->explain($notice, app()->getLocale())->title,
        };
    }

    private function pending(): Builder
    {
        return Notice::query()->where('status', NoticeStatus::Failed);
    }

    private function explanationFor(Notice $notice): ?Explanation
    {
        if ($notice->diagnosis === null) {
            return null;
        }

        $written = $notice->aiRuns->where('task', 'explain')->where('status', 'done')->where('locale', app()->getLocale())->last();

        if ($written) {
            return new Explanation(...$written->result, byAi: $written->model);
        }

        return $this->rules->explain($notice, app()->getLocale());
    }
}
