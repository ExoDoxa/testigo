<?php

namespace App\Ai;

use Anthropic\Client;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Turns a name such as "openai" or "ollama:qwen3:4b" into a model.
 * The part after the first colon replaces the model set in config/testigo.php.
 */
class Models
{
    private const CHOSEN = 'ai.first';

    /** Who answers, in order. The first one is asked; the others step in if it fails. @return list<string> */
    public function order(): array
    {
        $names = config('testigo.ai.providers');
        $first = DB::table('settings')->where('key', self::CHOSEN)->value('value');

        return in_array($first, $names, true) ? [$first, ...array_values(array_diff($names, [$first]))] : $names;
    }

    public function putFirst(string $name): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::CHOSEN], ['value' => $name]);
    }

    public function get(string $name): AiModel
    {
        [$connection, $model] = $this->connection($name);

        return match ($connection['driver']) {
            'anthropic' => new AnthropicModel(app(Client::class), $model),
            'openai' => new OpenAiModel(rtrim($connection['url'], '/'), $connection['key'] ?? null, $model, $connection['options'] ?? []),
        };
    }

    public function modelOf(string $name): string
    {
        return $this->connection($name)[1];
    }

    /** Dollars for one run. Null when we have no price for that model, which is not the same as free. */
    public function cost(string $name, string $model, int $tokensIn, int $tokensOut): ?float
    {
        $price = $this->connection($name)[0]['free'] ?? false ? [0, 0] : (config('testigo.ai.prices')[$model] ?? null);

        return $price === null ? null : ($tokensIn * $price[0] + $tokensOut * $price[1]) / 1_000_000;
    }

    /** @return array{array, string} */
    private function connection(string $name): array
    {
        [$key, $model] = array_pad(explode(':', $name, 2), 2, null);
        $connection = config('testigo.ai.connections')[$key] ?? throw new InvalidArgumentException("Unknown AI provider: {$key}");

        return [$connection, $model ?: $connection['model']];
    }
}
