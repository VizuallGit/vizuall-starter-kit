<?php

namespace App\Dictionaries;

use App\Tags\SectionCatalog;
use Statamic\Dictionaries\BasicDictionary;

/** Alle sektionstyper i registret, fx "Content › Citat". dictionary: section_types */
class SectionTypes extends BasicDictionary
{
    protected function getItems(): array
    {
        return collect(SectionCatalog::registry())
            ->reject(fn ($r) => $r['hidden'] || $r['type'] === 'section_catalog' || str_starts_with($r['type'], 'static_section/'))
            ->map(fn ($r) => ['value' => $r['type'], 'label' => $r['group_display'] . ' › ' . $r['display']])
            ->values()
            ->all();
    }
}
