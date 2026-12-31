<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Conformance;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/** Keep the evidence cited in the level 1 map resolvable when a test or a workflow step moves. */
#[CoversNothing]
final class AssuranceReferencesTest extends TestCase
{
    private const array CLAIMS = [
        '1.2.1', '1.2.2', '1.2.3', '1.2.5', '1.3.2', '1.5.1', '2.1.1', '2.2.1', '2.2.2', '5.2.1',
        '5.3.2', '8.1.1', '8.2.1', '8.2.2', '8.3.1', '11.4.1', '13.4.1', '15.1.1', '15.2.1', '15.3.1',
    ];

    #[Test]
    public function eachExcludedRequirementOrChapterKeepsItsReason(): void
    {
        $expected = [
            '1.2.4', '1.3.1', '2.3.1', '4.1.1', '4.4.1', '5.2.2', '5.3.1', '11.3.1', '11.3.2',
            '12.1.1', '12.2.1', '12.2.2', '14.2.1', '14.3.1', 'V3', 'V6', 'V7', 'V9', 'V10', 'V16', 'V17',
        ];
        $policy = file_get_contents(\dirname(__DIR__, 2) . '/SECURITY.md');
        $sections = explode('### Level 1, not applicable', $policy);
        self::assertCount(2, $sections);
        $excluded = [];
        foreach (explode("\n", explode('### Toward level 2', $sections[1])[0]) as $row) {
            if (1 !== preg_match('/^\| (?:V)?\d/', $row)) {
                continue;
            }
            $cells = explode('|', $row);
            self::assertCount(4, $cells, $row);
            self::assertNotSame('', trim($cells[2]), $row);
            preg_match_all('/\b(?:V\d+|\d+\.\d+\.\d+)\b/', $cells[1], $ids);
            self::assertNotEmpty($ids[0], $row);
            array_push($excluded, ...$ids[0]);
        }
        sort($excluded);
        sort($expected);
        self::assertSame($expected, $excluded);
        self::assertSame([], array_intersect(self::CLAIMS, $excluded));
    }

    #[Test]
    public function eachClaimKeepsItsEvidence(): void
    {
        $root = \dirname(__DIR__, 2);
        $policy = file_get_contents($root . '/SECURITY.md');
        $workflow = file_get_contents($root . '/.github/workflows/ci.yml');
        $index = $this->testClasses();
        $claims = [];
        $sections = explode('### Level 1, claimed', $policy);
        self::assertCount(2, $sections);
        $map = explode('### Level 1, not applicable', $sections[1]);
        self::assertCount(2, $map);
        foreach (explode("\n", $map[0]) as $row) {
            if (1 !== preg_match('/^\| (\d+\.\d+\.\d+) /', $row, $match)) {
                continue;
            }
            $id = $match[1];
            $claims[] = $id;
            $cells = explode('|', $row);
            self::assertCount(5, $cells, $row);
            $proof = trim($cells[3]);
            if ('15.1.1' === $id) {
                self::assertSame('This document', $proof);
                self::assertStringContainsString('## Remediation time frames', $policy);
            } elseif ('8.1.1' === $id) {
                self::assertSame('The tests of 8.2.1 and 8.2.2', $proof);
            } else {
                $this->checkReferences($proof, $index, $workflow);
            }
        }
        sort($claims);
        $expected = self::CLAIMS;
        sort($expected);
        self::assertSame($expected, $claims);
    }

    /** @return array<string, list<string>> */
    private function testClasses(): array
    {
        $index = [];
        $root = \dirname(__DIR__);
        foreach (['Unit', 'Integration'] as $suite) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $suite)) as $file) {
                if (str_ends_with($file->getFilename(), 'Test.php')) {
                    $name = substr($file->getPathname(), \strlen($root) + 1, -4);
                    $index[$file->getBasename('.php')][] = 'KaririCode\\Devkit\\Tests\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $name);
                }
            }
        }

        return $index;
    }

    /** @param array<string, list<string>> $index */
    private function checkReferences(string $proof, array $index, string $workflow): void
    {
        preg_match_all('/`([A-Za-z][A-Za-z0-9_]*Test)(?:::(\w+))?`/', $proof, $tests, PREG_SET_ORDER);
        preg_match_all('/CI `([^`]+)`/', $proof, $steps);
        self::assertNotEmpty([...$tests, ...$steps[1]], $proof);
        foreach ($steps[1] as $step) {
            self::assertContains('- name: ' . $step, array_map(trim(...), explode("\n", $workflow)));
        }
        self::assertStringNotContainsString('`::', $proof);
        foreach ($tests as $test) {
            $matching = [];
            foreach ($index[$test[1]] ?? [] as $class) {
                $type = new ReflectionClass($class);
                foreach ($type->getMethods() as $method) {
                    if ((! isset($test[2]) || $test[2] === $method->name) && $method->isPublic() && [] !== $method->getAttributes(Test::class)) {
                        $matching[] = $class;

                        break;
                    }
                }
            }
            self::assertCount(1, $matching, $test[0]);
        }
    }
}
