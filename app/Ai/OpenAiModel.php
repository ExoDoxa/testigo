<?php

namespace App\Ai;

use Illuminate\Support\Facades\Http;

/** Speaks the OpenAI Responses format, which Ollama and other servers also understand. */
class OpenAiModel implements AiModel
{
    public function __construct(private string $url, private ?string $key, private string $model, private array $options = []) {}

    public function next(string $system, array $history, array $tools = [], ?array $answer = null): Turn
    {
        $request = $this->options + [
            'model' => $this->model,
            'instructions' => $system,
            'input' => array_merge(...array_map($this->toItems(...), $history)),
            'max_output_tokens' => 16000,
            // Nothing stays on their side: the conversation is stored here.
            'store' => false,
        ];

        if ($tools !== []) {
            $request['tools'] = array_map(fn (array $tool) => [
                'type' => 'function',
                'name' => $tool['name'],
                'description' => $tool['description'],
                'parameters' => $tool['schema'],
                'strict' => true,
            ], $tools);
        }

        if ($answer !== null) {
            $request['text'] = ['format' => ['type' => 'json_schema', 'name' => 'answer', 'schema' => $answer, 'strict' => true]];
        }

        $http = Http::connectTimeout(5)->timeout(120)->acceptJson();
        $reply = ($this->key ? $http->withToken($this->key) : $http)->post("{$this->url}/responses", $request)->throw()->json();

        if (($reply['status'] ?? null) !== 'completed') {
            throw new AiFailed("{$this->model} stopped early: ".($reply['incomplete_details']['reason'] ?? $reply['status'] ?? 'no status'));
        }

        $text = '';
        $calls = [];

        foreach ($reply['output'] as $item) {
            if ($item['type'] === 'function_call') {
                $input = json_decode($item['arguments'], true);
                $calls[] = ['id' => $item['call_id'], 'name' => $item['name'], 'input' => is_array($input) ? $input : []];
            } elseif ($item['type'] === 'message') {
                foreach ($item['content'] as $part) {
                    if ($part['type'] === 'refusal') {
                        throw new AiFailed("{$this->model} declined the request.");
                    }

                    $text .= $part['text'] ?? '';
                }
            }
        }

        return new Turn($text, $calls, $reply['output'], $this->model, $reply['usage']['input_tokens'] ?? 0, $reply['usage']['output_tokens'] ?? 0);
    }

    /** @return list<array> */
    private function toItems(array $entry): array
    {
        return match (array_key_first($entry)) {
            'user' => [['role' => 'user', 'content' => $entry['user']]],
            'turn' => $entry['turn']->raw,
            'results' => array_map(
                fn (string $id, string $result) => ['type' => 'function_call_output', 'call_id' => $id, 'output' => $result],
                array_keys($entry['results']),
                $entry['results'],
            ),
        };
    }
}
