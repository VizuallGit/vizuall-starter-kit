<?php

namespace App\Seo;

use Illuminate\Support\Facades\File;
use Statamic\Facades\Collection;
use Symfony\Component\Yaml\Yaml;

/**
 * Which collections the sitemap speaks for.
 *
 * Not every collection with a route is public in spirit. The old `sections`
 * gallery has an address so a developer can look at it, and a client site has
 * no business telling Google about it. That is a judgement nobody but the site
 * owner can make, so it is a checkbox rather than a list in the code.
 *
 * Only the exclusions are stored. A new collection is therefore in by default,
 * which is the safe way round: a page nobody told Google about is a page
 * nobody finds.
 *
 * The same file holds the whole site's answer to «må søgemaskiner være her».
 *
 * Multisite with several companies (MODO° Core's Firmaer): each company may
 * have its own answer under `firmaer.<company>.search_engines`, so one domain
 * can open to Google before the others. A company without its own answer
 * follows the shared one. A site with one company never writes the key.
 */
class SitemapSettings
{
    /** The three answers to «må søgemaskiner finde sitet». */
    public const SEARCH_AUTO = 'auto';

    public const SEARCH_ON = 'on';

    public const SEARCH_OFF = 'off';

    /** @var list<string>|null */
    protected ?array $excluded = null;

    protected ?array $file = null;

    /** @return list<string> */
    public function excluded(): array
    {
        if ($this->excluded !== null) {
            return $this->excluded;
        }

        $rows = $this->file()['exclude_collections'] ?? [];

        return $this->excluded = is_array($rows)
            ? array_values(array_filter(array_map('strval', $rows)))
            : [];
    }

    /**
     * Må søgemaskiner finde sitet? `auto`, `on` eller `off`.
     *
     * `auto` er standarden og følger miljøet: produktion ja, alt andet nej.
     * Det er den rigtige vej rundt — en kopi af sitet på et testdomæne skal
     * aldrig i Google, og ingen skal huske at slå det til.
     */
    public function searchEngines(?string $firm = null): string
    {
        $own = $this->firmSearchEngines($firm ?? static::firm());
        $value = $own ?? (string) ($this->file()['search_engines'] ?? static::SEARCH_AUTO);

        return in_array($value, [static::SEARCH_AUTO, static::SEARCH_ON, static::SEARCH_OFF], true)
            ? $value
            : static::SEARCH_AUTO;
    }

    /**
     * Afgørelsen, efter `auto` er slået op i miljøet.
     *
     * `$environment` er cascadens miljø, når der er et. Det statiske udtræk
     * tvinger cascaden til `production` (Static Publish' Exporter), fordi
     * kopien ER produktionen uanset hvad serveren der byggede den kører som.
     * Uden den overstyring ville en eksport fra et site i `local` lægge
     * noindex på hver eneste udgivne side.
     *
     * `off` overstyres ikke: har nogen udtrykkeligt sagt «aldrig», gælder det
     * også i kopien.
     */
    public function siteIndexable(?string $environment = null, ?string $firm = null): bool
    {
        return match ($this->searchEngines($firm)) {
            static::SEARCH_ON => true,
            static::SEARCH_OFF => false,
            default => ($environment ?? app()->environment()) === 'production',
        };
    }

    /** The company's own answer, or null when it follows the shared one (always null with one company). */
    public function firmSearchEngines(string $firm): ?string
    {
        if ($firm === '') {
            return null;
        }

        $value = $this->file()['firmaer'][$firm]['search_engines'] ?? null;

        return in_array($value, [static::SEARCH_AUTO, static::SEARCH_ON, static::SEARCH_OFF], true) ? $value : null;
    }

    /**
     * Save each company's own answer; '' (or anything unknown) means «follow
     * the shared one» and removes the company's key.
     *
     * @param  array<string, string>  $values  company => auto|on|off|''
     */
    public function saveFirmSearchEngines(array $values): void
    {
        $firms = is_array($this->file()['firmaer'] ?? null) ? $this->file()['firmaer'] : [];

        foreach ($values as $firm => $value) {
            $firm = (string) $firm;

            if (in_array($value, [static::SEARCH_AUTO, static::SEARCH_ON, static::SEARCH_OFF], true)) {
                $firms[$firm]['search_engines'] = $value;
            } else {
                unset($firms[$firm]['search_engines']);
            }

            if (empty($firms[$firm])) {
                unset($firms[$firm]);
            }
        }

        if ($firms) {
            $this->write(['firmaer' => $firms]);
        } elseif (array_key_exists('firmaer', $this->file())) {
            $data = $this->file();
            unset($data['firmaer']);
            $this->file = $data;
            $this->write([]);
        }
    }

    /**
     * The company of the site this request is on (MODO° Core ≥ 1.23), or ''
     * when the installation is one company — or Core is older.
     */
    public static function firm(?string $site = null): string
    {
        return class_exists(\Vizuall\Modo\Core\Firmaer::class) ? \Vizuall\Modo\Core\Firmaer::of($site) : '';
    }

    /**
     * Every company with its answer, for the screen. Empty with one company.
     *
     * @return array<string, array{name: string, url: string, own: string|null, value: string, indexable: bool}>
     */
    public function firms(): array
    {
        if (! class_exists(\Vizuall\Modo\Core\Firmaer::class) || ! \Vizuall\Modo\Core\Firmaer::enabled()) {
            return [];
        }

        $out = [];

        foreach (\Vizuall\Modo\Core\Firmaer::choices() as $firm => $c) {
            $out[$firm] = [
                'name' => $c['name'],
                'url' => $c['url'],
                'own' => $this->firmSearchEngines($firm),
                'value' => $this->searchEngines($firm),
                'indexable' => $this->siteIndexable(null, $firm),
            ];
        }

        return $out;
    }

    public function saveSearchEngines(string $value): void
    {
        $this->write(['search_engines' => in_array($value, [static::SEARCH_AUTO, static::SEARCH_ON, static::SEARCH_OFF], true)
            ? $value
            : static::SEARCH_AUTO]);
    }

    /** @return array<string, mixed> */
    protected function file(): array
    {
        if ($this->file !== null) {
            return $this->file;
        }

        $path = $this->path();

        if (! File::exists($path)) {
            return $this->file = [];
        }

        $parsed = Yaml::parseFile($path);

        return $this->file = is_array($parsed) ? $parsed : [];
    }

    /**
     * Skriv nogle nøgler og lad resten stå. De to indstillinger deler fil, og
     * den ene må aldrig slette den anden.
     *
     * @param  array<string, mixed>  $values
     */
    protected function write(array $values): void
    {
        $data = array_merge($this->file(), $values);

        $path = $this->path();
        $dir = dirname($path);

        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        File::put($path, Yaml::dump($data, 3, 2));

        $this->file = $data;
        $this->excluded = null;
    }

    public function excludes(string $collection): bool
    {
        return in_array($collection, $this->excluded(), true);
    }

    /** @param  array<mixed>  $handles */
    public function save(array $handles): void
    {
        $clean = array_values(array_intersect(
            array_keys($this->collections()),
            array_map('strval', $handles)
        ));

        $this->write(['exclude_collections' => $clean]);

        $this->excluded = $clean;
    }

    /**
     * Every collection that could be in the sitemap — the ones with a route.
     * A collection without one has no public address to list.
     *
     * @return array<string, string> handle → title
     */
    public function collections(): array
    {
        $out = [];

        foreach (Collection::all() as $collection) {
            if ($collection->routes()->filter()->isEmpty()) {
                continue;
            }

            $out[$collection->handle()] = $collection->title() ?: $collection->handle();
        }

        ksort($out);

        return $out;
    }

    public function path(): string
    {
        return base_path('content/sitemap.yaml');
    }
}
