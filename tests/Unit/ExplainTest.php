<?php

namespace Tests\Unit;

use App\Explain\PayloadLines;
use App\Explain\Redactor;
use PHPUnit\Framework\TestCase;

class ExplainTest extends TestCase
{
    public function test_the_shape_has_types_and_no_values(): void
    {
        $this->assertSame(['id' => 'string', 'data' => ['amount' => 'int']], (new Redactor)->shape('{"id":"a","data":{"amount":5}}'));
        $this->assertSame('unreadable', (new Redactor)->shape('{"id":'));
    }

    public function test_free_text_loses_emails_and_long_numbers(): void
    {
        $this->assertSame(
            'Write to [email] or [number]. Error 422.',
            (new Redactor)->text('Write to ana@example.com or 300 123 4567. Error 422.'),
        );
    }

    public function test_the_line_with_the_problem_is_marked(): void
    {
        $marked = fn (string $body, ?string $field) => array_column(array_filter(PayloadLines::of($body, $field), fn ($l) => $l['marked']), 'text');

        $this->assertSame(['        "amount": "5"'], $marked('{"amount":1,"data":{"amount":"5"}}', 'data.amount'));
        $this->assertSame(['    "data": {'], $marked('{"id":"a","data":{"x":1}}', 'data.amount'));
        $this->assertSame([], $marked('{"id":', 'id'));
        $this->assertSame([], $marked('{"id":"a"}', null));
    }
}
