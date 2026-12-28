<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Storage;

use AmpedRadio\SongLibrary\Song\CleanText;
use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;

/**
 * Turns links and pictures into JSON and back, for storages that only keep text.
 *
 * Addresses are checked again when they are read, and unsafe or unknown ones are left out,
 * and so are those that do not go to the service they name.
 */
final readonly class LinkJson
{
    /** Far more than there are services, or sizes of a picture. */
    private const int MOST = 50;

    /**
     * Only the links that are safe to save. A finder can give anything, whatever its types say.
     *
     * @param array<mixed> $links
     *
     * @return list<ServiceLink>
     */
    public static function safeLinks(array $links): array
    {
        return self::serviceLinks(self::encode(self::those($links, ServiceLink::class)));
    }

    /**
     * @param array<mixed> $links
     *
     * @return list<ArtworkLink>
     */
    public static function safeArtwork(array $links): array
    {
        return self::artwork(self::encode(self::those($links, ArtworkLink::class)));
    }

    /**
     * @param array<mixed> $images
     *
     * @return list<ArtistImage>
     */
    public static function safeArtistImages(array $images): array
    {
        return self::artistImages(self::encode(self::those($images, ArtistImage::class)));
    }

    /**
     * @param list<ServiceLink|ArtworkLink|ArtistImage> $links
     */
    public static function encode(array $links): string
    {
        return json_encode($links, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @return list<ServiceLink>
     */
    public static function serviceLinks(string $json): array
    {
        return self::decode($json)->map(static function (JsonData $item): ?ServiceLink {
            [$service, $url, $source] = [Service::tryFrom($item->get('service')->text() ?? ''), $item->get('url')->url(), self::source($item)];

            // The app shows the name of the service with it.
            return $service === null || $url === null || Service::fromUrl($url) !== $service ? null : new ServiceLink($service, $url, $source);
        });
    }

    /**
     * @return list<ArtworkLink>
     */
    public static function artwork(string $json): array
    {
        return self::decode($json)->map(static function (JsonData $item): ?ArtworkLink {
            $url = $item->get('url')->url();

            return $url === null ? null : new ArtworkLink($url, $item->get('size')->integer(), self::source($item));
        });
    }

    /**
     * @return list<ArtistImage>
     */
    public static function artistImages(string $json): array
    {
        return self::decode($json)->map(static function (JsonData $item): ?ArtistImage {
            [$type, $url] = [ArtistImageType::tryFrom($item->get('type')->text() ?? ''), $item->get('url')->url()];

            return $type === null || $url === null ? null : new ArtistImage($type, $url, self::source($item));
        });
    }

    /**
     * @template TLink of object
     *
     * @param array<mixed> $links
     * @param class-string<TLink> $class
     *
     * @return list<TLink>
     */
    private static function those(array $links, string $class): array
    {
        return array_values(array_filter(array_slice($links, 0, self::MOST), static fn(mixed $link): bool => $link instanceof $class));
    }

    private static function source(JsonData $item): string
    {
        return CleanText::from($item->get('source')->text()) ?? '';
    }

    private static function decode(string $json): JsonData
    {
        return new JsonData(json_decode($json, associative: true));
    }
}
