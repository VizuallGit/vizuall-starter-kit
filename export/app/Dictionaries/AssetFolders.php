<?php

namespace App\Dictionaries;

use Statamic\Dictionaries\BasicDictionary;
use Statamic\Facades\AssetContainer;

/**
 * Mapper i mediearkivet ("assets") – bruges til at vælge en mappe i gallerisektionen.
 * Feltet: type: dictionary, dictionary: asset_folders
 */
class AssetFolders extends BasicDictionary
{
    protected function getItems(): array
    {
        $container = AssetContainer::find('assets');
        if (! $container) {
            return [];
        }

        return collect($container->folders())
            ->map(fn ($f) => trim((string) $f, '/'))
            ->filter(fn ($f) => $f !== '' && ! str_starts_with($f, '.'))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($f) => ['value' => $f, 'label' => $f])
            ->values()
            ->all();
    }
}
