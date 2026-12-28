<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Storage;

use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;

/**
 * Turns links and pictures into JSON and back, for storages that only keep text.
 *
 * Addresses are checked again when they are read, and unsafe or unknown ones are left out.
 */
final readonly class LinkJson
{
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
            [$service, $url, $source] = [Service::tryFrom($item->get('service')->text() ?? ''), $item->get('url')->url(), $item->get('source')->text()];

            return $service === null || $url === null ? null : new ServiceLink($service, $url, $source ?? '');
        });
    }

    /**
     * @return list<ArtworkLink>
     */
    public static function artwork(string $json): array
    {
        return self::decode($json)->map(static function (JsonData $item): ?ArtworkLink {
            $url = $item->get('url')->url();

            return $url === null ? null : new ArtworkLink($url, $item->get('size')->integer(), $item->get('source')->text() ?? '');
        });
    }

    /**
     * @return list<ArtistImage>
     */
    public static function artistImages(string $json): array
    {
        return self::decode($json)->map(static function (JsonData $item): ?ArtistImage {
            [$type, $url] = [ArtistImageType::tryFrom($item->get('type')->text() ?? ''), $item->get('url')->url()];

            return $type === null || $url === null ? null : new ArtistImage($type, $url, $item->get('source')->text() ?? '');
        });
    }

    private static function decode(string $json): JsonData
    {
        return new JsonData(json_decode($json, associative: true));
    }
}
