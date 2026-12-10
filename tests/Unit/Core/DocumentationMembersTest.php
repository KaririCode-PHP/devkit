<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationMembers;
use KaririCode\Devkit\Core\DocumentationSymbols;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationMembers::class)]
final class DocumentationMembersTest extends DocumentationProjectTestCase
{
    #[Test]
    public function readsTheTypeModifiersAttributesAndPhpDocBeforeEachMember(): void
    {
        $this->write('src/Members.php', <<<'PHP'
            <?php
            namespace Demo;

            class Members
            {
                /** First. */
                /** @internal Second. */
                #[Example([1, 2])] #[Other]
                public private(set) string $label = 'a';
                var $legacy;
                final public const int|string ONE = 1;
                public readonly \Demo\Type&\Countable $both;
                static protected ?array $first = [1, 2], $second = null;
                /** @INTERNAL */
                private const RAW = [1, 2];
                public string $display {
                    get => $this->label;
                }
            }
            enum State: string
            {
                /** Ready. @internal */
                #[Example]
                case Ready = 'ready';
                const DEFAULT = self::Ready;
            }

            PHP);
        $prefixes = [];
        foreach (new DocumentationSymbols()->extract($this->root)['symbols'] as $symbol) {
            foreach ($symbol['members'] as $member) {
                $prefixes[] = [$member['kind'], $member['name'], $member['type'], $member['modifiers'], $member['attributes'], $member['phpDoc'], $member['internal']];
            }
        }

        $this->assertSame([
            ['property', 'label', 'string', ['public', 'private(set)'], ['#[Example([1, 2])]', '#[Other]'], '/** @internal Second. */', true],
            ['property', 'legacy', null, ['var'], [], null, false],
            ['constant', 'ONE', 'int|string', ['final', 'public'], [], null, false],
            ['property', 'both', '\\Demo\\Type&\\Countable', ['public', 'readonly'], [], null, false],
            ['property', 'first', '?array', ['static', 'protected'], [], null, false],
            ['property', 'second', '?array', ['static', 'protected'], [], null, false],
            ['constant', 'RAW', null, ['private'], [], '/** @INTERNAL */', true],
            ['property', 'display', 'string', ['public'], [], null, false],
            ['enum-case', 'Ready', null, [], ['#[Example]'], '/** Ready. @internal */', true],
            ['constant', 'DEFAULT', null, [], [], null, false],
        ], $prefixes);
    }
}
