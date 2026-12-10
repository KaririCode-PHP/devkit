<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationJsonFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationJsonFields::class)]
final class DocumentationJsonFieldsTest extends TestCase
{
    #[Test]
    public function readsTheFieldsOfAnObjectOrAListOnly(): void
    {
        $this->assertSame('library', DocumentationJsonFields::of(['name' => 'library'])?->string('name'));
        $this->assertSame('first', DocumentationJsonFields::of(['first', 'second'])?->value('0'));

        foreach (['text', 7, 1.5, true, null] as $value) {
            $this->assertNull(DocumentationJsonFields::of($value));
        }
    }

    #[Test]
    public function readsAFieldOfTheExpectedType(): void
    {
        $fields = new DocumentationJsonFields([
            'name' => 'example/library',
            'line' => 12,
            'tags' => ['stable', 'api'],
            'sections' => ['inventory' => []],
            'nothing' => null,
        ]);

        $this->assertSame('example/library', $fields->value('name'));
        $this->assertSame('example/library', $fields->string('name'));
        $this->assertSame(12, $fields->int('line'));
        $this->assertSame(['inventory' => []], $fields->array('sections'));
        $this->assertSame(['stable', 'api'], $fields->array('tags'));
        $this->assertSame(['stable', 'api'], $fields->list('tags'));
        $this->assertNull($fields->value('nothing'));
    }

    #[Test]
    public function readsAMissingFieldOrOneOfAnotherTypeAsNull(): void
    {
        $fields = new DocumentationJsonFields(['name' => 'example/library', 'line' => '12', 'size' => 1.5, 'sections' => ['inventory' => []]]);

        $this->assertNull($fields->value('missing'));
        $this->assertNull($fields->string('missing'));
        $this->assertNull($fields->string('size'));
        $this->assertNull($fields->int('line'));
        $this->assertNull($fields->int('size'));
        $this->assertNull($fields->array('name'));
        $this->assertNull($fields->list('name'));
        $this->assertNull($fields->list('missing'));
        $this->assertNull($fields->list('sections'), 'An object is not a list.');
    }
}
