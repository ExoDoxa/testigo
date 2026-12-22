<?php

namespace App\Http\Controllers;

use App\Agent\Action;
use App\Agent\Exam;
use App\Agent\Investigator;
use App\Ai\Models;
use App\Jobs\RunAi;
use App\Models\AiRun;
use App\Models\Notice;
use App\Webhooks\FieldFix;
use App\Webhooks\NoticeStatus;
use App\Webhooks\ResendNotice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AiController extends Controller
{
    public function index(Models $models): View
    {
        $order = config('testigo.ai.enabled') ? $models->order() : [];
        // The latest answer of each model to each question, only for the current version of the agent.
        $exams = AiRun::where('task', 'exam')->where('version', Investigator::VERSION)->orderBy('id')->get()
            ->groupBy('provider')->map(fn ($runs) => $runs->keyBy('exam_case'));
        $real = AiRun::where('task', 'investigate')
            ->selectRaw('model, count(*) as total, sum(case when accepted then 1 else 0 end) as accepted, count(accepted) as decided')->groupBy('model')->get();

        return view('ai', [
            'order' => $order,
            'models' => $models,
            'cases' => array_keys(Exam::cases()),
            'exams' => $exams,
            'real' => $real,
            'runs' => AiRun::with('notice')->where('task', '!=', 'exam')->latest('id')->limit(10)->get(),
        ]);
    }

    public function choose(Request $request, Models $models): RedirectResponse
    {
        $data = $request->validate(['provider' => ['required', Rule::in(config('testigo.ai.providers'))]]);
        $models->putFirst($data['provider']);

        return to_route('ai')->with('message', __('testigo.ai.chosen', ['name' => $data['provider']]));
    }

    public function start(Request $request, Notice $notice): RedirectResponse
    {
        abort_unless(config('testigo.ai.enabled') && $notice->diagnosis, 404);
        $data = $request->validate(['task' => ['required', Rule::in(['investigate', 'explain'])]]);
        abort_if($data['task'] === 'investigate' && $notice->status !== NoticeStatus::Failed, 404);

        // A second click must not start (and pay for) a second run.
        if (! $notice->latestRun($data['task'])?->isRunning()) {
            RunAi::start($notice, $data['task'], app()->getLocale());
        }

        return to_route('notices.show', $notice);
    }

    /** Tells the open page whether to keep waiting. */
    public function state(Notice $notice): JsonResponse
    {
        return response()->json(['running' => $notice->aiIsWorking(), 'stuck' => $notice->aiIsStuck()]);
    }

    /** A person has the last word. Only an accepted proposal moves anything, and it goes through the same checks as a manual resend. */
    public function decide(Request $request, AiRun $run, ResendNotice $resend, FieldFix $fixes): RedirectResponse
    {
        $accepted = $request->validate(['accepted' => ['required', 'boolean']])['accepted'];
        abort_unless($run->task === 'investigate' && $run->status === 'done' && $run->notice, 404);
        $back = to_route('notices.show', $run->notice);

        if ($run->accepted !== null) {
            return $back;
        }

        $sent = null;

        if ($accepted && $run->action()->runsHere()) {
            $body = $run->notice->latestPayload();

            if ($run->action() === Action::ConvertToNumber) {
                $fix = $fixes->for($body, $run->notice->source->rules);
                // The person agreed to one exact value. If the notice changed since then, the proposal no longer applies.
                $value = $fix && $fix['field'] === $run->result['field'] ? $fix['suggestion'] : '';
                $body = $value !== '' && $value === $request->input('value') ? $fixes->apply($body, $fix, $value) : null;
            }

            if ($body === null) {
                return $back->with('message', __('testigo.agent.outdated'))->with('sent', 'failed');
            }

            try {
                $sent = $resend($run->notice, $body)->status->value;
            } catch (ValidationException $problem) {
                return $back->withInput(['payload' => $body])->withErrors($problem->errors());
            }
        }

        $run->update(['accepted' => $accepted, 'decided_at' => now()]);

        return $sent
            ? $back->with('message', __("testigo.resend.{$sent}"))->with('sent', $sent)
            : $back->with('message', __('testigo.agent.saved'));
    }
}
