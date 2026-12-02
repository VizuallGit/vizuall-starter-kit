<?php

namespace App\Tags;

use Carbon\Carbon;
use Illuminate\Support\Collection as IlluminateCollection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Tags\Tags;

/**
 * Henter, sorterer og grupperer entries til oversigtssektionen (collection_list).
 *
 * {{ entry_list :collection="list_collection" :source="list_source" :entries="list_entries"
 *      :limit="list_limit" :sort="list_sort" :exclude="page:id" :when="time_filter"
 *      :group_by="group_by" :filter_by="filter_by" other_label="Øvrige" }}
 *     {{ total }}                         antal entries i alt
 *     {{ filter_terms }} {{ slug }} {{ title }} {{ count }} {{ /filter_terms }}
 *     {{ groups }}
 *         {{ group_title }} {{ group_slug }}
 *         {{ items }} …entryens felter… {{ _filter }} {{ _search }} {{ /items }}
 *     {{ /groups }}
 * {{ /entry_list }}
 *
 * Uden group_by er der én gruppe uden titel. _filter er slugs fra filter_by-
 * taksonomien (mellemrumsadskilt), _search er en lille tekst til fritekstsøgning
 * — begge bruges af sektionens JavaScript (filter og søgning i browseren).
 *
 * sort: "order:asc" (samlingens manuelle rækkefølge), "title:asc", "date:desc",
 * "random" eller "<felt>:asc|desc" (fx "last_name:asc", "start_date:asc").
 * when (events): "upcoming" | "past" | "all" — læser start_date/end_date.
 */
class EntryList extends Tags
{
    protected static $handle = 'entry_list';

    public function index()
    {
        $entries = $this->fetch();

        // Modo Samlinger: en tom samling viser eksempelindhold, til den første rigtige post er udgivet.
        if ($entries->isEmpty() && $this->str('source', 'collection') !== 'picked'
            && class_exists(\Vizuall\Modo\Collections\Examples::class)) {
            $entries = \Vizuall\Modo\Collections\Examples::entries($this->collectionHandle());
        }
        $entries = $this->applyOnly($entries, $this->str('only', ''));
        $entries = $this->applyWhen($entries, $this->str('when', 'all'));
        $entries = $this->applySort($entries, $this->str('sort', ''));

        $limit = (int) $this->str('limit', '0');
        if ($limit > 0) {
            $entries = $entries->take($limit)->values();
        }

        // filter_by: én eller flere taksonomier (fx "afdelinger,funktioner"). Hver bliver sin egen filtergruppe.
        $filterTaxes = $this->handleList('filter_by');
        $filterBy = $filterTaxes[0] ?? '';
        $groupBy = (string) $this->handleParam('group_by');

        $items = $entries->map(fn ($e) => $this->item($e, $filterTaxes))->values();
        $filterGroups = collect($filterTaxes)->map(fn ($tax) => [
            'tax' => $tax,
            'tax_title' => Taxonomy::findByHandle($tax)?->title() ?? $tax,
            'terms' => $this->termsFor($tax, $entries),
        ])->filter(fn ($g) => count($g['terms']) > 0)->values()->all();

        return $this->parse([
            'total' => $items->count(),
            'filter_terms' => $filterBy ? $this->termsFor($filterBy, $entries) : [],
            'filter_groups' => $filterGroups,
            'filter_multi' => count($filterGroups) > 1,
            'groups' => str_starts_with($groupBy, '_month:')
                ? $this->groupedByMonth($entries, $items, substr($groupBy, 7))
                : ($groupBy ? $this->grouped($entries, $items, $groupBy) : [[
                'group_title' => null,
                'group_slug' => 'all',
                'items' => $items->all(),
            ]]),
        ]);
    }

    /* ---------------------------------------------------------------- data */

    private function fetch(): IlluminateCollection
    {
        if ($this->str('source', 'collection') === 'picked') {
            $picked = $this->params->get('entries');
            if ($picked instanceof \Statamic\Fields\Value) {
                $picked = $picked->value();
            }
            if ($picked instanceof \Statamic\Contracts\Query\Builder) {
                $picked = $picked->get();
            }

            return collect(is_iterable($picked) ? $picked : [])
                ->map(fn ($e) => is_string($e) ? Entry::find($e) : $e)
                ->filter(fn ($e) => $e && method_exists($e, 'published') && $e->published())
                ->values();
        }

        $handle = $this->collectionHandle();
        if (! $handle) {
            return collect();
        }

        $query = Entry::query()
            ->where('collection', $handle)
            ->where('site', Site::current()->handle())
            ->whereStatus('published');

        $exclude = $this->str('exclude', '');
        if ($exclude !== '') {
            $query->where('id', '!=', $exclude);
        }

        return $query->get()->reject(fn ($e) => (bool) $e->get('hide_in_lists'))->values();
    }

    private function collectionHandle(): ?string
    {
        return $this->handleParam('collection');
    }

    /** Alle handles fra et felt med flere valg (Value, array, Collection, objekter eller "a,b"). */
    private function handleList(string $key): array
    {
        $value = $this->params->get($key);
        if ($value instanceof \Statamic\Fields\Value) {
            $value = $value->raw();
        }
        if ($value instanceof IlluminateCollection) {
            $value = $value->all();
        }
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (! is_array($value)) {
            $value = $value ? [$value] : [];
        }

        return collect($value)
            ->map(fn ($v) => is_object($v) && method_exists($v, 'handle') ? $v->handle() : (string) $v)
            ->map(fn ($v) => trim($v))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** Handle fra et collections-/taxonomies-felt (Value, array, objekt eller streng). */
    private function handleParam(string $key): ?string
    {
        $value = $this->params->get($key);
        if ($value instanceof \Statamic\Fields\Value) {
            $value = $value->raw();
        }
        if ($value instanceof IlluminateCollection) {
            $value = $value->first();
        }
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }
        if (is_object($value) && method_exists($value, 'handle')) {
            $value = $value->handle();
        }

        return $value ? (string) $value : null;
    }

    private function applyWhen(IlluminateCollection $entries, string $when): IlluminateCollection
    {
        if (! in_array($when, ['upcoming', 'past'])) {
            return $entries;
        }
        $now = Carbon::now();

        return $entries->filter(function ($e) use ($when, $now) {
            $start = $this->date($e, 'start_date');
            $end = $this->date($e, 'end_date') ?? $start;
            if (! $start) {
                return $when === 'upcoming';
            }

            return $when === 'upcoming' ? $end->gte($now) : $end->lt($now);
        })->values();
    }

    private function applySort(IlluminateCollection $entries, string $sort): IlluminateCollection
    {
        if ($sort === '' ) {
            return $entries;
        }
        if ($sort === 'random') {
            return $entries->shuffle()->values();
        }

        [$field, $dir] = array_pad(explode(':', $sort, 2), 2, 'asc');
        $desc = strtolower($dir) === 'desc';

        if ($field === 'order') {
            $map = $this->structureOrder();
            $sorted = $entries->sortBy(fn ($e) => $map[$e->id()] ?? PHP_INT_MAX);

            return ($desc ? $sorted->reverse() : $sorted)->values();
        }

        $sorted = $entries->sortBy(function ($e) use ($field) {
            if ($field === 'title') {
                return mb_strtolower((string) $e->get('title'));
            }
            if ($field === 'date') {
                return $e->date()?->timestamp ?? 0;
            }
            $raw = $e->get($field);
            if ($d = $this->date($e, $field)) {
                return $d->timestamp;
            }

            return is_scalar($raw) ? mb_strtolower((string) $raw) : '';
        }, SORT_NATURAL);

        return ($desc ? $sorted->reverse() : $sorted)->values();
    }

    private function structureOrder(): array
    {
        $handle = $this->collectionHandle();
        $collection = $handle ? CollectionFacade::find($handle) : null;
        $structure = $collection?->structure();
        if (! $structure) {
            return [];
        }
        $tree = $structure->in(Site::current()->handle());
        if (! $tree) {
            return [];
        }

        return $tree->flattenedPages()
            ->map(fn ($page) => $page->reference())
            ->filter()
            ->values()
            ->flip()
            ->all();
    }

    /* --------------------------------------------------------------- items */

    private function item($entry, array $filterTaxes): array
    {
        $data = $entry->toAugmentedArray();
        // "taksonomi:slug" for hver filtertaksonomi, mellemrumsadskilt (læses af sektionens JS).
        $data['_filter'] = collect($filterTaxes)
            ->flatMap(fn ($tax) => collect($this->slugs($entry, $tax))->map(fn ($slug) => $tax.':'.$slug))
            ->implode(' ');
        $data['_search'] = $this->searchText($entry);
        $data['_collection'] = $entry->collectionHandle();
        // Entryens dato (dated collections) – "date" alene er ikke altid tilgængelig i kortets scope.
        $data['_date'] = (method_exists($entry, 'hasDate') && $entry->hasDate() && $entry->date()) ? $entry->date()->toIso8601String() : null;

        // Eksempler (Modo Samlinger) er ikke gemt og har ingen side at linke til.
        if ($entry->get('_example')) {
            $data['url'] = '#';
            $data['permalink'] = '#';
            $data['_example'] = true;
        }

        return $data;
    }

    private function slugs($entry, string $taxonomy): array
    {
        $raw = $entry->get($taxonomy);
        if (is_string($raw)) {
            $raw = [$raw];
        }

        return collect(is_array($raw) ? $raw : [])
            ->map(fn ($s) => str_contains((string) $s, '::') ? explode('::', $s, 2)[1] : (string) $s)
            ->filter()
            ->values()
            ->all();
    }

    private function searchText($entry): string
    {
        $parts = [];
        foreach ($entry->data()->all() as $key => $value) {
            if (str_starts_with((string) $key, '_') || in_array($key, ['blueprint', 'page_sections', 'updated_by', 'updated_at'])) {
                continue;
            }
            if (is_string($value)) {
                $parts[] = $value;
            } elseif (is_array($value)) {
                array_walk_recursive($value, function ($v, $k) use (&$parts) {
                    if (is_string($v) && $k !== 'type' && ! str_starts_with($v, 'http') && strlen($v) < 400) {
                        $parts[] = $v;
                    }
                });
            }
        }

        $text = mb_strtolower(strip_tags(implode(' ', $parts)));

        return mb_substr(preg_replace('/\s+/', ' ', $text), 0, 1200);
    }

    /* ------------------------------------------------------- terms/groups */

    private function terms(string $taxonomy): IlluminateCollection
    {
        return Term::query()
            ->where('taxonomy', $taxonomy)
            ->get()
            ->sortBy(fn ($t) => [(int) ($t->get('sort_order') ?? 999), mb_strtolower((string) $t->title())])
            ->values();
    }

    private function termsFor(string $taxonomy, IlluminateCollection $entries): array
    {
        $counts = [];
        foreach ($entries as $e) {
            foreach ($this->slugs($e, $taxonomy) as $slug) {
                $counts[$slug] = ($counts[$slug] ?? 0) + 1;
            }
        }

        return $this->terms($taxonomy)
            ->filter(fn ($t) => isset($counts[$t->slug()]))
            ->map(fn ($t) => ['slug' => $t->slug(), 'title' => $t->title(), 'count' => $counts[$t->slug()]])
            ->values()
            ->all();
    }

    /** only="featured": kun entries, hvor feltet er sandt (fx fremhævede nyheder). */
    private function applyOnly(IlluminateCollection $entries, string $field): IlluminateCollection
    {
        if ($field === '') {
            return $entries;
        }

        return $entries->filter(fn ($e) => (bool) $e->get($field))->values();
    }

    /**
     * group_by="_month:start_date": én gruppe pr. måned (fx "November 2026") i
     * den rækkefølge, entries allerede er sorteret. Entries uden dato samles sidst.
     */
    private function groupedByMonth(IlluminateCollection $entries, IlluminateCollection $items, string $field): array
    {
        $locale = str_replace('_', '-', (string) (Site::current()->locale() ?: 'da'));
        $groups = [];
        $rest = [];
        foreach ($entries as $i => $e) {
            $d = $this->date($e, $field ?: 'date');
            if (! $d) {
                $rest[] = $items[$i];
                continue;
            }
            $key = $d->format('Y-m');
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'group_title' => ucfirst($d->copy()->locale($locale)->isoFormat('MMMM YYYY')),
                    'group_slug' => $key,
                    'group_text' => null,
                    'items' => [],
                ];
            }
            $groups[$key]['items'][] = $items[$i];
        }
        $groups = array_values($groups);
        if ($rest) {
            $groups[] = [
                'group_title' => $this->str('other_label', 'Øvrige'),
                'group_slug' => 'other',
                'group_text' => null,
                'items' => $rest,
            ];
        }

        return $groups;
    }

    private function grouped(IlluminateCollection $entries, IlluminateCollection $items, string $taxonomy): array
    {
        $groups = [];
        $used = [];
        foreach ($this->terms($taxonomy) as $term) {
            $slug = $term->slug();
            $groupItems = [];
            foreach ($entries as $i => $e) {
                if (in_array($slug, $this->slugs($e, $taxonomy))) {
                    $groupItems[] = $items[$i];
                    $used[$i] = true;
                }
            }
            if ($groupItems) {
                $groups[] = [
                    'group_title' => $term->title(),
                    'group_slug' => $slug,
                    'group_text' => $term->get('description'),
                    'items' => $groupItems,
                ];
            }
        }

        $rest = $items->filter(fn ($item, $i) => ! isset($used[$i]))->values()->all();
        if ($rest) {
            $groups[] = [
                'group_title' => $this->str('other_label', 'Øvrige'),
                'group_slug' => 'other',
                'group_text' => null,
                'items' => $rest,
            ];
        }

        return $groups;
    }

    /* ------------------------------------------------------------- helpers */

    private function date($entry, string $field): ?Carbon
    {
        $raw = $entry->get($field);
        if (! $raw) {
            return null;
        }
        if (is_array($raw)) {
            $raw = $raw['date'] ?? $raw['start'] ?? null;
            if (! $raw) {
                return null;
            }
        }
        try {
            return $raw instanceof Carbon ? $raw : Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function str(string $key, string $default): string
    {
        $value = $this->params->get($key, $default);
        if ($value instanceof \Statamic\Fields\Value) {
            $value = $value->raw();
        }
        if (is_array($value)) {
            $value = $value['value'] ?? ($value[0] ?? $default);
        }
        if (is_object($value) && method_exists($value, 'value')) {
            $value = $value->value();
        }

        return $value === null ? $default : (string) $value;
    }
}
