<?php

namespace App\Tags;

use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Tags\Tags;

/**
 * Henter billederne til en gallerisektion – enten alle billeder i en mappe eller de valgte billeder.
 *
 * {{ gallery_images :source="source" :folder="folder" :images="images" :sort="sort" }}
 *     {{ items }} … {{ /items }}  {{ total }}
 * {{ /gallery_images }}
 */
class GalleryImages extends Tags
{
    protected static $handle = 'gallery_images';

    private const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];

    public function index()
    {
        $source = (string) $this->raw('source', 'select');
        $sort = (string) $this->raw('sort', 'default');

        $items = $source === 'folder'
            ? $this->fromFolder((string) $this->raw('folder', ''))
            : $this->fromSelection($this->params->get('images'));

        $items = $items->filter(fn ($a) => $a && in_array(strtolower($a->extension()), self::IMAGE_EXT))->values();

        $items = match ($sort) {
            'name' => $items->sortBy(fn ($a) => $a->basename(), SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'newest' => $items->sortByDesc(fn ($a) => $a->lastModified()?->timestamp ?? 0)->values(),
            'oldest' => $items->sortBy(fn ($a) => $a->lastModified()?->timestamp ?? 0)->values(),
            'random' => $items->shuffle()->values(),
            default => $source === 'folder'
                ? $items->sortBy(fn ($a) => $a->basename(), SORT_NATURAL | SORT_FLAG_CASE)->values()
                : $items,
        };

        return $this->parse(['items' => $items, 'total' => $items->count()]);
    }

    private function raw(string $key, $default)
    {
        $value = $this->params->get($key, $default);
        if ($value instanceof \Statamic\Fields\Value) {
            $value = $value->raw();
        }
        if (is_array($value)) {
            $value = $value['value'] ?? ($value[0] ?? $default);
        }

        return $value ?? $default;
    }

    private function fromFolder(string $folder)
    {
        $folder = trim($folder, '/');
        $container = AssetContainer::find('assets');
        if (! $container || $folder === '') {
            return collect();
        }

        return collect($container->assets($folder, false)->all());
    }

    private function fromSelection($value)
    {
        if ($value instanceof \Statamic\Fields\Value) {
            $value = $value->value();
        }
        if ($value instanceof \Statamic\Contracts\Query\Builder) {
            $value = $value->get();
        }

        return collect(is_iterable($value) ? $value : [$value])
            ->map(function ($a) {
                if (is_string($a)) {
                    return Asset::find(str_contains($a, '::') ? $a : 'assets::'.$a);
                }

                return is_object($a) && method_exists($a, 'extension') ? $a : null;
            })
            ->filter()
            ->values();
    }
}
