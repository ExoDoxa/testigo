<?php

namespace App\Ai;

/**
 * The only door to an AI provider. Nothing outside this folder knows who answers.
 *
 * The history is ours, in our own format, and is sent whole every time. No provider keeps the conversation.
 * Each entry is one of: ['user' => string], ['turn' => Turn], ['results' => [callId => string]].
 */
interface AiModel
{
    /**
     * @param  list<array<string, mixed>>  $history
     * @param  list<array{name: string, description: string, schema: array}>  $tools
     * @param  array|null  $answer  JSON schema for the final answer, when it must be data and not prose
     */
    public function next(string $system, array $history, array $tools = [], ?array $answer = null): Turn;
}
