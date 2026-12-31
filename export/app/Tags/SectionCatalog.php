<?php

namespace App\Tags;

use Statamic\Facades\Fieldset;
use Statamic\Fields\Fields;
use Statamic\Tags\Tags;
use Statamic\View\Antlers\Language\Runtime\GlobalRuntimeState;

/**
 * Sektionskatalog og sektionsnavne – læser sektionsregistret (fieldsets/page_sections.yaml).
 *
 * {{ section_catalog:label :type="type" }}   → visningsnavnet, fx "Citat"
 *
 * {{ section_catalog mode="all|groups|types" :groups="…" :types="…" }}
 *     {{ type }} {{ section_display }} {{ section_group }} {{ section_html }}
 *     section_html = sektionen renderet med fieldsettets standardværdier.
 *     Sektioner der fejler (fx manglende samling) udelades.
 * {{ /section_catalog }}
 *
 * Bruges af Sektionskatalog og af sektionsnavne-stickeren (page: show_section_labels).
 */
class SectionCatalog extends Tags
{
    protected static $handle = 'section_catalog';

    /** Typer der aldrig vises i kataloget. */
    protected const SKIP = ['section_catalog', 'global_section'];

    protected static ?array $registry = null;

    /** @return array<string, array{type:string, display:string, group:string, group_display:string, hidden:bool, set:array}> */
    public static function registry(): array
    {
        if (static::$registry !== null) {
            return static::$registry;
        }

        $out = [];
        $contents = Fieldset::find('page_sections')?->contents() ?? [];
        foreach ($contents['fields'] ?? [] as $field) {
            if (($field['handle'] ?? null) !== 'page_sections') {
                continue;
            }
            foreach ($field['field']['sets'] ?? [] as $groupKey => $group) {
                foreach ($group['sets'] ?? [] as $type => $set) {
                    $out[$type] = [
                        'type' => $type,
                        'display' => $set['display'] ?? $type,
                        'group' => $groupKey,
                        'group_display' => $group['display'] ?? $groupKey,
                        'hidden' => ! empty($set['hide']),
                        'set' => $set,
                    ];
                }
            }
        }

        return static::$registry = $out;
    }

    public static function displayName(?string $type): string
    {
        $type = (string) $type;

        return static::registry()[$type]['display'] ?? $type;
    }

    /** {{ section_catalog:label :type="type" }} */
    public function label(): string
    {
        return static::displayName($this->params->get('type', $this->context->get('type')));
    }

    /** {{ section_catalog }} … {{ /section_catalog }} */
    public function index(): array
    {
        $mode = (string) ($this->params->get('mode') ?: 'all');
        $groups = $this->keys($this->params->get('groups'));
        $types = $this->keys($this->params->get('types'));

        $items = [];
        foreach (static::registry() as $type => $r) {
            if ($r['hidden'] || in_array($type, static::SKIP, true) || str_starts_with($type, 'static_section/')) {
                continue;
            }
            if ($mode === 'groups' && ! in_array($r['group'], $groups, true)) {
                continue;
            }
            if ($mode === 'types' && ! in_array($type, $types, true)) {
                continue;
            }

            try {
                $fields = new Fields($r['set']['fields'] ?? []);
                // Alle felter med (null for dem uden standard), så intet "lækker"
                // ind fra katalog-sektionens egne felter via Antlers' scope.
                $defaults = $fields->all()->map(fn ($f) => static::withSetIds(static::startValue($f), $type))->all();
                $values = $fields->addValues($defaults)->augment()->values()->all();
            } catch (\Throwable $e) {
                continue;
            }

            $item = array_merge($values, [
                'type' => $type,
                'id' => 'catalog-' . substr(md5($type), 0, 10),
                '_class' => str_replace(['/', '_'], '-', $type),
                'section_display' => $r['display'],
                'section_group' => $r['group_display'],
            ]);

            // Hver sektion renderes for sig: en sektion der fejler (fx fordi den
            // peger på en samling, sitet ikke har) springes over i stedet for at
            // vælte hele siden.
            // Antlers-variabler sat med {{ x = … }} (fx _class i default.antlers.html)
            // gælder globalt i hele renderingen og ville ellers vinde over sektionens
            // egne værdier – derfor nulstilles de under renderingen og sættes tilbage bagefter.
            $state = GlobalRuntimeState::captureRuntimeState();
            try {
                GlobalRuntimeState::$tracedRuntimeAssignments = ['_class' => $item['_class']];
                $view = 'partials.page_sections.' . str_replace('/', '.', $type);
                $item['section_html'] = view($view, $item)->render(); // kun sektionens egne data (+ Statamics cascade), intet fra kataloget
            } catch (\Throwable $e) {
                report($e);
                continue;
            } finally {
                GlobalRuntimeState::restoreState($state);
            }

            $items[] = $item;
        }

        if ($mode === 'types' && $types) {
            usort($items, fn ($a, $b) => array_search($a['type'], $types) <=> array_search($b['type'], $types));
        }

        return $items;
    }

    /**
     * Det en ny sektion starter med: feltets eksempelindhold (sve_dummy, se Visual
     * Editors StartValues), ellers standardværdien – også for rækkerne inde i feltet.
     */
    protected static function startValue($field)
    {
        $config = $field->config();
        // En tom `default` på det sted, hvor feltet genbruges, betyder «start tomt her».
        $starterTomt = array_key_exists('default', $config) && in_array($config['default'], [null, '', []], true);
        $start = array_key_exists('sve_dummy', $config) && ! $starterTomt ? $config['sve_dummy'] : $field->defaultValue();

        return static::fillRows($config, $start);
    }

    /** Lægger eksempelindhold i de rækker, hvor det mangler. Resten udfylder Statamic selv. */
    protected static function fillRows(array $config, $value)
    {
        $type = $config['type'] ?? null;
        if (! is_array($value) || ! in_array($type, ['replicator', 'grid'], true)) {
            return $value;
        }
        $sets = [];
        foreach ($config['sets'] ?? [] as $key => $group) {
            $sets += isset($group['sets']) ? $group['sets'] : [$key => $group];
        }
        foreach ($value as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $items = $type === 'grid' ? ($config['fields'] ?? []) : ($sets[$row['type'] ?? '']['fields'] ?? []);
            foreach ((new Fields($items))->all() as $handle => $field) {
                if (array_key_exists($handle, $row)) {
                    $row[$handle] = static::fillRows($field->config(), $row[$handle]);
                } elseif (($start = static::startValue($field)) !== $field->defaultValue()) {
                    $row[$handle] = $start;
                }
            }
            $value[$i] = $row;
        }

        return $value;
    }

    /**
     * Sæt i replicatorer/bard får et id (som når de oprettes i CP). Uden id arver
     * fx knappernes CSS (#id-…) sektionens id og farver hele sektionen.
     */
    protected static function withSetIds($value, string $seed, string $path = '')
    {
        if (! is_array($value)) {
            return $value;
        }
        foreach ($value as $k => $v) {
            $p = $path . '.' . $k;
            if (is_array($v) && isset($v['type']) && ! isset($v['id']) && ! array_is_list($v)) {
                $v['id'] = 'c' . substr(md5($seed . $p), 0, 11);
            }
            $value[$k] = static::withSetIds($v, $seed, $p);
        }

        return $value;
    }

    /** Dictionary-/checkbox-værdier → liste af nøgler. */
    protected function keys($value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            return array_filter(array_map('trim', explode('|', str_replace(',', '|', $value))));
        }
        $value = is_object($value) && method_exists($value, 'all') ? $value->all() : (array) $value;

        return array_values(array_filter(array_map(function ($v) {
            if (is_array($v)) {
                return $v['value'] ?? $v['key'] ?? null;
            }
            if (is_object($v)) {
                if (method_exists($v, 'value')) {
                    return (string) $v->value();
                }
                if (method_exists($v, 'toArray')) {
                    $a = $v->toArray();

                    return $a['value'] ?? $a['key'] ?? null;
                }
            }

            return (string) $v;
        }, $value)));
    }
}
