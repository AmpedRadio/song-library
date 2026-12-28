<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Storage;

use AmpedRadio\SongLibrary\Storage\LinkJson;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LinkJsonTest extends TestCase
{
    #[Test]
    public function it_leaves_out_unsafe_addresses(): void
    {
        $json = '[{"service":"spotify","url":"javascript:alert(1)","source":"x","type":"logo"},{"service":"spotify","url":"https://example.com/1","source":"x","type":"logo"}]';

        self::assertSame([], LinkJson::serviceLinks($json));
        self::assertSame(['https://example.com/1'], array_column(LinkJson::artwork($json), 'url'));
        self::assertSame(['https://example.com/1'], array_column(LinkJson::artistImages($json), 'url'));
    }

    #[Test]
    public function it_only_keeps_links_that_go_to_their_service(): void
    {
        $spotify = new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', "music\nbrainz\u{202E}");
        $links = LinkJson::safeLinks([$spotify, 'text', new ServiceLink(Service::AppleMusic, 'https://example.com/login', 'x'), new ArtworkLink('https://example.com/1.jpg', 1, 'x')]);

        self::assertEquals([new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', 'music brainz')], $links);
    }

    #[Test]
    public function it_keeps_no_more_than_fifty(): void
    {
        self::assertCount(50, LinkJson::safeArtwork(array_fill(0, 60, new ArtworkLink('https://example.com/1.jpg', 1, 'x'))));
        self::assertCount(50, LinkJson::safeArtistImages(array_fill(0, 60, new ArtistImage(ArtistImageType::Logo, 'https://example.com/1.jpg', 'x'))));
    }

    #[Test]
    public function it_leaves_out_what_it_does_not_know(): void
    {
        self::assertSame([], LinkJson::serviceLinks('[{"service":"unknown","url":"https://example.com/1"}, 5, null]'));
        self::assertSame([], LinkJson::artistImages('[{"type":"unknown","url":"https://example.com/1"}]'));
        self::assertSame([], LinkJson::artwork('damaged'));
    }
}
