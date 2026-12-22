<?php

namespace App\Console\Commands;

use App\Agent\Exam;
use App\Agent\Investigator;
use App\Ai\Models;
use App\Models\AiRun;
use Illuminate\Console\Command;
use Throwable;

class CompareAi extends Command
{
    protected $signature = 'ai:compare
        {providers?* : Names such as openai or ollama:qwen3:4b. By default, the ones in TESTIGO_AI_PROVIDERS}
        {--times=1 : Rounds of the exam. Models do not always answer the same, so one round proves little}
        {--min=0 : Exit with an error if a model gets fewer right answers than this percentage}';

    protected $description = 'Give every AI model the same exam and compare right answers, time and cost';

    public function handle(Models $models, Investigator $investigator): int
    {
        $names = $this->argument('providers') ?: $models->order();
        $rows = [];
        $good = true;

        foreach ($names as $name) {
            $runs = collect(range(1, max(1, (int) $this->option('times'))))->flatMap(fn () => collect(Exam::cases())
                ->map(fn (array $case, string $key) => $this->examine($models, $investigator, $name, $key, $case))->values());
            $right = $runs->where('passed', true)->count();
            $good = $good && $right * 100 >= $this->option('min') * $runs->count();
            $rows[] = [
                $name, $models->modelOf($name), "{$right}/{$runs->count()}", round($runs->avg('duration_ms') / 1000, 1).' s',
                $runs->contains(fn (AiRun $run) => $run->cost_usd === null) ? 'no price' : '$'.number_format($runs->sum('cost_usd'), 4),
            ];
        }

        $this->table(['Provider', 'Model', 'Right', 'Average time', 'Exam cost'], $rows);

        return $good ? self::SUCCESS : self::FAILURE;
    }

    private function examine(Models $models, Investigator $investigator, string $name, string $key, array $case): AiRun
    {
        $run = new AiRun(['task' => 'exam', 'exam_case' => $key, 'provider' => $name, 'model' => $models->modelOf($name), 'version' => Investigator::VERSION, 'locale' => 'es', 'passed' => false]);
        $start = hrtime(true);

        try {
            $investigator->work($run, $case['facts'], $models->get($name), 'es');
            $run->fill(['status' => 'done', 'passed' => $run->action() === $case['action'] && $run->result['field'] === $case['field']]);
        } catch (Throwable $error) {
            $run->fill(['status' => 'failed', 'error' => mb_substr($error->getMessage(), 0, 500)]);
        }

        $run->duration_ms = intdiv(hrtime(true) - $start, 1_000_000);
        $run->cost_usd = $models->cost($name, $run->model, $run->tokens_in, $run->tokens_out);
        $run->save();

        $answer = trim(($run->result['action'] ?? $run->error).' '.($run->result['field'] ?? ''));
        $this->line(($run->passed ? '<info>right</info>' : '<error>wrong</error>')." {$name} {$key}: {$answer}");

        return $run;
    }
}
