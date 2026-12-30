<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\LoopbackTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(LoopbackTarget::class)]
final class LoopbackTargetTest extends TestCase
{
    #[Test]
    #[DataProvider('origins')]
    public function selectsAnOriginOfTheLoopbackInterface(string $origin, int $port): void
    {
        $target = LoopbackTarget::fromOrigin($origin);

        $this->assertNotNull($target);
        $this->assertSame($origin, $target->origin);
        $this->assertSame($port, $target->port);
        $this->assertSame(hash('sha256', $origin), $target->sha256->digits);
    }

    /** @return iterable<string, array{string, int}> */
    public static function origins(): iterable
    {
        yield 'usual development port' => ['http://127.0.0.1:8080', 8080];
        yield 'first unprivileged port' => ['http://127.0.0.1:1024', 1024];
        yield 'last port' => ['http://127.0.0.1:65535', 65_535];
        yield 'another loopback address' => ['http://127.255.0.254:3000', 3000];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('otherValues')]
    public function refusesWhateverIsNotALoopbackOriginWithAnUnprivilegedPort(string $value): void
    {
        $this->assertNull(LoopbackTarget::fromOrigin($value));
    }

    /** @return iterable<string, array{string}> */
    public static function otherValues(): iterable
    {
        yield 'empty' => [''];
        yield 'another machine' => ['http://192.168.0.10:8080'];
        yield 'public address' => ['http://93.184.216.34:8080'];
        yield 'every interface' => ['http://0.0.0.0:8080'];
        yield 'first octet next to the loopback network' => ['http://128.0.0.1:8080'];
        yield 'a name, which a resolver decides' => ['http://localhost:8080'];
        yield 'a name that starts like the address' => ['http://127.0.0.1.example.com:8080'];
        yield 'IPv6 loopback' => ['http://[::1]:8080'];
        yield 'octet over 255' => ['http://127.0.0.256:8080'];
        yield 'octet with a leading zero' => ['http://127.0.0.01:8080'];
        yield 'three octets' => ['http://127.0.1:8080'];
        yield 'five octets' => ['http://127.0.0.0.1:8080'];
        yield 'decimal address' => ['http://2130706433:8080'];
        yield 'no port' => ['http://127.0.0.1'];
        yield 'default port' => ['http://127.0.0.1:80'];
        yield 'privileged port' => ['http://127.0.0.1:1023'];
        yield 'port over 65535' => ['http://127.0.0.1:65536'];
        yield 'port with a leading zero' => ['http://127.0.0.1:08080'];
        yield 'six digits' => ['http://127.0.0.1:808080'];
        yield 'TLS' => ['https://127.0.0.1:8443'];
        yield 'upper case scheme' => ['HTTP://127.0.0.1:8080'];
        yield 'no scheme' => ['127.0.0.1:8080'];
        yield 'final slash' => ['http://127.0.0.1:8080/'];
        yield 'path' => ['http://127.0.0.1:8080/admin'];
        yield 'query' => ['http://127.0.0.1:8080?debug=1'];
        yield 'user' => ['http://user@127.0.0.1:8080'];
        yield 'address as a user of another host' => ['http://127.0.0.1:8080@example.com'];
        yield 'space before' => [' http://127.0.0.1:8080'];
        yield 'line break after' => ["http://127.0.0.1:8080\n"];
        yield 'second origin on another line' => ["http://127.0.0.1:8080\nhttp://example.com:8080"];
    }

    #[Test]
    public function holdsItsOwnUrlsOnly(): void
    {
        $target = LoopbackTarget::fromOrigin('http://127.0.0.1:8080');
        $this->assertNotNull($target);

        foreach (['http://127.0.0.1:8080', 'http://127.0.0.1:8080/', 'http://127.0.0.1:8080/item?id=1', 'http://127.0.0.1:8080?debug=1'] as $own) {
            $this->assertTrue($target->holds($own), $own);
        }
        $others = [
            'http://127.0.0.1:80801', 'http://127.0.0.1:80801/item', 'http://127.0.0.1:808', 'http://127.0.0.1:8080.example.com/',
            'http://127.0.0.1:8080@example.com/', 'https://127.0.0.1:8080/', 'http://127.0.0.2:8080/', 'http://localhost:8080/',
            ' http://127.0.0.1:8080/', 'http://example.com/?next=http://127.0.0.1:8080/', '',
        ];
        foreach ($others as $other) {
            $this->assertFalse($target->holds($other), $other);
            $this->assertNull($target->path($other), $other);
        }
    }

    #[Test]
    public function givesThePathOfAUrlWithoutItsQuery(): void
    {
        $target = LoopbackTarget::fromOrigin('http://127.0.0.1:8080');
        $this->assertNotNull($target);

        $this->assertSame('/', $target->path('http://127.0.0.1:8080'));
        $this->assertSame('/', $target->path('http://127.0.0.1:8080/'));
        $this->assertSame('/', $target->path('http://127.0.0.1:8080?debug=1'));
        $this->assertSame('/item', $target->path('http://127.0.0.1:8080/item?id=1%27+OR+1%3D1&token=secret'));
        $this->assertSame('/api/items/', $target->path('http://127.0.0.1:8080/api/items/#section'));
        $this->assertSame('/a%20b/c', $target->path('http://127.0.0.1:8080/a%20b/c'));
    }
}
