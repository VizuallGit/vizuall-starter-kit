<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Serveren er der, hvor sektioner redigeres, og sitet deployes fra git (Ploi).
 * Alt editoren skriver på serveren — indhold, skabeloner, bagt CSS — skal
 * derfor committes og pushes fra serveren, ellers fejler næste deploy på de
 * lokale ændringer eller overskriver dem. Statamics git-automatik gør det, når
 * STATAMIC_GIT_ENABLED=true: med STATAMIC_GIT_AUTOMATIC=true ved hvert gem
 * (kræver kø-arbejder for ikke at gøre hvert gem langsomt), ellers her, samlet,
 * hvert femte minut. Kræver at Ploi's scheduler er slået til. Se
 * docs/server-checklist.md.
 */
Schedule::command('statamic:git:commit')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('statamic.git.enabled') && ! config('statamic.git.automatic'));
