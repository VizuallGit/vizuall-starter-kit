<?php

namespace App\Dictionaries;

use App\Tags\SectionCatalog;
use Statamic\Dictionaries\BasicDictionary;

/** Grupperne i sektionsregistret (= kategorierne i Patterns). dictionary: section_groups */
class SectionGroups extends BasicDictionary
{
    protected function getItems(): array
    {
        return collect(SectionCatalog::registry())
            ->mapWithKeys(fn ($r) => [$r['group'] => ['value' => $r['group'], 'label' => $r['group_display']]])
            ->values()
            ->all();
    }
}
