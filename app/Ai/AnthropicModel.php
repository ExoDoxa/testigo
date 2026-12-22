<?php

namespace App\Ai;

use Anthropic\Client;

class AnthropicModel implements AiModel
{
    public function __construct(private Client $client, private string $model) {}

    public function next(string $system, array $history, array $tools = [], ?array $answer = null): Turn
    {
        $output = ['effort' => 'medium'];

        if ($answer !== null) {
            $output['format'] = ['type' => 'json_schema', 'schema' => $answer];
        }

        $message = $this->client->beta->messages->create(
            model: $this->model,
            maxTokens: 16000,
            system: $system,
            messages: array_map($this->toMessage(...), $history),
            tools: $tools === [] ? null : array_map(fn (array $tool) => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['schema'],
                'strict' => true,
            ], $tools),
            outputConfig: $output,
            // If a safety filter declines by mistake, the API retries with another Claude model.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if (! in_array($message->stopReason, ['end_turn', 'tool_use'], true)) {
            throw new AiFailed("Claude stopped early: {$message->stopReason}");
        }

        $text = '';
        $calls = [];

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif ($block->type === 'tool_use') {
                $calls[] = ['id' => $block->id, 'name' => $block->name, 'input' => (array) $block->input];
            }
        }

        return new Turn($text, $calls, $message->content, $message->model, $message->usage->inputTokens, $message->usage->outputTokens);
    }

    private function toMessage(array $entry): array
    {
        return match (array_key_first($entry)) {
            'user' => ['role' => 'user', 'content' => $entry['user']],
            'turn' => ['role' => 'assistant', 'content' => $entry['turn']->raw],
            'results' => ['role' => 'user', 'content' => array_map(
                fn (string $id, string $result) => ['type' => 'tool_result', 'toolUseID' => $id, 'content' => $result],
                array_keys($entry['results']),
                $entry['results'],
            )],
        };
    }
}
