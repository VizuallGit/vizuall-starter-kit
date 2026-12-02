<?php

/**
 * Runs once, after `php please starter-kit:install` has copied the kit's files
 * and installed the modules the user said yes to.
 *
 * It only writes what the chosen modules did not. A site installed without
 * the `sections` module still needs a page_sections registry — with the
 * global-section set — for the pages blueprint to load, plus a home entry
 * that is in the pages tree. Nothing here overwrites a file the kit installed:
 * with the module, page_sections.yaml is the full registry and stays.
 */
class StarterKitPostInstall
{
    public function handle($console)
    {
        $this->writeIfMissing(
            base_path('resources/fieldsets/page_sections.yaml'),
            <<<'YAML'
title: 'Page sections'
fields:
  -
    handle: page_sections
    field:
      type: replicator
      display: 'Page sections'
      collapse: accordion
      sets:
        items:
          display: Items
          sets:
            global_section:
              display: 'Global section'
              hide: true
              fields:
                -
                  handle: global_section
                  field:
                    collections:
                      - saved_sections
                    max_items: 1
                    type: entries
                    display: 'Global section'

YAML,
            $console,
            'Created page_sections.yaml with the global_section set (sections module not installed)'
        );

        $this->writeIfMissing(
            base_path('content/collections/pages/home.md'),
            <<<'MD'
---
id: home
blueprint: home
title: Home
page_sections: []
---

MD,
            $console,
            'Created content/collections/pages/home.md'
        );

        $this->writeIfMissing(
            base_path('content/trees/collections/pages.yaml'),
            "tree:\n  - entry: home\n",
            $console,
            'Created the pages tree with home in it'
        );

        $this->policyPageInTree($console);

        $console->info('Visual Editor stores (Global sections + Compositions) are included from the starter kit.');

        $this->removeLaravelRobots($console);
        $this->requireStaticPublish($console);
        $this->danishLocale($console);
    }

    /**
     * Laravel ships a two-line public/robots.txt. This site answers /robots.txt
     * with a route instead, so the Sitemap line carries whatever domain the
     * request came in on — right on the live site, the staging copy and
     * locally, with nothing to keep in step.
     *
     * The web server hands out a real file in public/ long before PHP sees the
     * request, so Laravel's copy would silently win and the site would never
     * tell a crawler where its sitemap is. A file anybody has edited is left
     * alone: then somebody meant it.
     */
    protected function removeLaravelRobots($console): void
    {
        $path = public_path('robots.txt');

        if (! file_exists($path)) {
            return;
        }

        $contents = trim((string) file_get_contents($path));

        if ($contents !== "User-agent: *\nDisallow:" && $contents !== "User-agent: *\r\nDisallow:") {
            $console->line('Kept public/robots.txt — it has been edited, so /robots.txt stays a file.');

            return;
        }

        @unlink($path);

        $console->info('Removed Laravel\'s public/robots.txt so the site answers /robots.txt itself.');
    }

    /**
     * Static Publish (statamic-addon/static-publish) is part of every site, but
     * it is not on Packagist, so it cannot sit in the kit's `dependencies`
     * (the installer resolves those with plain `composer require`). Instead the
     * hook registers the GitHub repository on the site and requires it from
     * there. Runs after the modules, so a failure here never costs the site its
     * files; it prints the manual command and moves on.
     */
    protected function requireStaticPublish($console): void
    {
        $package = 'statamic-addon/static-publish';
        $repository = 'https://github.com/VizuallGit/statamic-addon-static-publish.git';

        if (\Facades\Statamic\Console\Processes\Composer::isInstalled($package)) {
            $console->line('Static Publish is already installed.');

            return;
        }

        try {
            \Facades\Statamic\Console\Processes\Composer::withoutQueue()->throwOnFailure()
                ->runComposerCommand('config', 'repositories.static-publish', 'vcs', $repository);

            $console->info('Installing Static Publish from GitHub (not on Packagist yet)…');

            // --no-audit: an advisory on an unrelated package must not stop an
            // unattended install; the site's own audit still runs on deploy.
            \Facades\Statamic\Console\Processes\Composer::withoutQueue()->throwOnFailure()
                ->require($package, '^1.0', '--no-audit', '--no-interaction');

            $console->info('Static Publish installed.');
        } catch (\Throwable $e) {
            $console->error('Static Publish could not be installed: '.$e->getMessage());
            $console->error('Run by hand in the site: composer config repositories.static-publish vcs '.$repository
                .' && composer require '.$package.':^1.0 --no-audit');
        }
    }

    /**
     * Dansk som standardsprog: kontrolpanelet, Laravels tekster og Visual
     * Editors AI-tekstforslag (som skriver på brugerens sprog, og ellers
     * APP_LOCALE). Kun hvor der stadig står Laravels engelske standard, så et
     * bevidst valg i .env ikke overskrives. Den enkelte bruger kan selv vælge
     * engelsk under Preferences.
     */
    protected function danishLocale($console): void
    {
        foreach (['.env', '.env.example'] as $file) {
            $path = base_path($file);

            if (! is_file($path)) {
                continue;
            }

            $env = file_get_contents($path);
            $new = preg_replace(
                ['/^APP_LOCALE=en$/m', '/^APP_FAKER_LOCALE=en_US$/m'],
                ['APP_LOCALE=da', 'APP_FAKER_LOCALE=da_DK'],
                $env
            );

            if ($new !== $env) {
                file_put_contents($path, $new);
                $console->line("Dansk som standardsprog i {$file} (APP_LOCALE=da).");
            }
        }
    }

    /**
     * Siden «Cookie- og privatlivspolitik» følger med sektionsbiblioteket og
     * linkes fra footeren. Den skal stå i sidetræet for at have en adresse.
     */
    protected function policyPageInTree($console): void
    {
        $page = base_path('content/collections/pages/cookie-og-privatlivspolitik.md');
        $tree = base_path('content/trees/collections/pages.yaml');

        if (! file_exists($page) || ! file_exists($tree)) {
            return;
        }

        $contents = (string) file_get_contents($tree);
        if (str_contains($contents, 'cookie-og-privatlivspolitik')) {
            return;
        }

        file_put_contents($tree, rtrim($contents, "\n")."\n  -\n    entry: cookie-og-privatlivspolitik\n");
        $console->info('Siden «Cookie- og privatlivspolitik» er lagt i sidetræet. Udfyld de markerede felter.');
    }

    protected function writeIfMissing(string $path, string $contents, $console, string $message): void
    {
        if (file_exists($path)) {
            $console->line('Kept existing '.str_replace(base_path().'/', '', $path));

            return;
        }

        @mkdir(dirname($path), 0755, true);
        file_put_contents($path, $contents);
        $console->info($message);
    }
}
