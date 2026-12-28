<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Storage;

use AmpedRadio\SongLibrary\Storage\LinkJson;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LinkJsonTest extends TestCase
{
    #[Test]
    public function it_leaves_out_unsafe_addresses(): void
    {
        $json = '[{"service":"spotify","url":"javascript:alert(1)","source":"x","type":"logo"},{"service":"spotify","url":"https://example.com/1","source":"x","type":"logo"}]';

        self::assertSame(['https://example.com/1'], array_column(LinkJson::serviceLinks($json), 'url'));
        self::assertSame(['https://example.com/1'], array_column(LinkJson::artwork($json), 'url'));
        self::assertSame(['https://example.com/1'], array_column(LinkJson::artistImages($json), 'url'));
    }

    #[Test]
    public function it_leaves_out_what_it_does_not_know(): void
    {
        self::assertSame([], LinkJson::serviceLinks('[{"service":"unknown","url":"https://example.com/1"}, 5, null]'));
        self::assertSame([], LinkJson::artistImages('[{"type":"unknown","url":"https://example.com/1"}]'));
        self::assertSame([], LinkJson::artwork('damaged'));
    }
}
