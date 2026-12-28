<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Storage;

use AmpedRadio\SongLibrary\Storage\MemorySongStorage;
use AmpedRadio\SongLibrary\Storage\SongStorageInterface;
use AmpedRadio\SongLibrary\Testing\SongStorageTestCase;
use Override;

final class MemorySongStorageTest extends SongStorageTestCase
{
    #[Override]
    protected function createStorage(): SongStorageInterface
    {
        return new MemorySongStorage();
    }
}
