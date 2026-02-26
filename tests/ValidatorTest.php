<?php

declare(strict_types=1);

namespace App\Tests;

use App\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the Validator class.
 */
final class ValidatorTest extends TestCase
{
    public function test_passes_with_valid_input(): void
    {
        $v = Validator::make(['name' => 'Hello'])->required('name')->maxLength('name', 200);
        $this->assertFalse($v->fails());
        $this->assertSame([], $v->errors());
    }

    public function test_required_fails_on_empty_string(): void
    {
        $v = Validator::make(['name' => ''])->required('name');
        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('name', $v->errors());
    }

    public function test_required_fails_on_whitespace_only(): void
    {
        $v = Validator::make(['name' => '   '])->required('name');
        $this->assertTrue($v->fails());
    }

    public function test_required_fails_on_missing_key(): void
    {
        $v = Validator::make([])->required('name');
        $this->assertTrue($v->fails());
    }

    public function test_max_length_fails_when_exceeded(): void
    {
        $v = Validator::make(['body' => str_repeat('a', 201)])->maxLength('body', 200);
        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('body', $v->errors());
    }

    public function test_max_length_passes_at_exact_limit(): void
    {
        $v = Validator::make(['body' => str_repeat('a', 200)])->maxLength('body', 200);
        $this->assertFalse($v->fails());
    }

    public function test_min_length_fails_when_too_short(): void
    {
        $v = Validator::make(['name' => 'ab'])->minLength('name', 3);
        $this->assertTrue($v->fails());
    }

    public function test_multiple_rules_collect_all_errors(): void
    {
        $v = Validator::make(['name' => '', 'body' => str_repeat('x', 5000)])
            ->required('name')
            ->maxLength('body', 4000);
        $this->assertTrue($v->fails());
        $this->assertCount(2, $v->errors());
    }

    public function test_first_message_returns_first_error(): void
    {
        $v = Validator::make([])->required('name');
        $this->assertNotEmpty($v->firstMessage());
        $this->assertStringContainsString('name', $v->firstMessage());
    }

    public function test_chaining_returns_same_instance(): void
    {
        $v = Validator::make(['name' => 'ok']);
        $this->assertSame($v, $v->required('name')->maxLength('name', 100));
    }
}
