<?php

namespace App\Http\Controllers\Public;

use App\Domain\Edition\Models\Edition;
use App\Domain\Edition\Models\Province;
use App\Domain\Marketing\Models\NewsPost;
use App\Domain\Participants\Models\Entry;
use App\Http\Controllers\Controller;
use App\Support\Site\MachineContent;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), function (): string {
            $urls = [
                ['loc' => route('home'), 'priority' => '1.0', 'changefreq' => 'daily'],
                ['loc' => route('provincies.index'), 'priority' => '0.9', 'changefreq' => 'daily'],
                ['loc' => route('bakkers.index'), 'priority' => '0.8', 'changefreq' => 'daily'],
                ['loc' => route('hoe-werkt-de-test'), 'priority' => '0.7', 'changefreq' => 'monthly'],
                ['loc' => route('deelnemen'), 'priority' => '0.8', 'changefreq' => 'weekly'],
                ['loc' => route('ondernemers'), 'priority' => '0.7', 'changefreq' => 'monthly'],
                ['loc' => route('finale'), 'priority' => '0.7', 'changefreq' => 'weekly'],
                ['loc' => route('sponsoren'), 'priority' => '0.5', 'changefreq' => 'monthly'],
                ['loc' => route('cadeaubonnen'), 'priority' => '0.6', 'changefreq' => 'monthly'],
                ['loc' => route('goede-doelen'), 'priority' => '0.5', 'changefreq' => 'monthly'],
                ['loc' => route('bakkers-academie'), 'priority' => '0.5', 'changefreq' => 'monthly'],
                ['loc' => route('pers'), 'priority' => '0.6', 'changefreq' => 'weekly'],
                ['loc' => route('blog'), 'priority' => '0.7', 'changefreq' => 'daily'],
                ['loc' => route('oliebollen-kopen'), 'priority' => '0.8', 'changefreq' => 'weekly'],
                ['loc' => route('faq'), 'priority' => '0.5', 'changefreq' => 'monthly'],
                ['loc' => route('over'), 'priority' => '0.5', 'changefreq' => 'yearly'],
                ['loc' => route('aanmelden'), 'priority' => '0.7', 'changefreq' => 'weekly'],
                ['loc' => route('voorwaarden'), 'priority' => '0.3', 'changefreq' => 'yearly'],
                ['loc' => route('voorwaarden.deelname'), 'priority' => '0.3', 'changefreq' => 'yearly'],
                ['loc' => route('actievoorwaarden'), 'priority' => '0.3', 'changefreq' => 'yearly'],
                ['loc' => route('privacy'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ];

            foreach (Province::query()->orderBy('sort')->get() as $province) {
                $urls[] = ['loc' => route('provincies.show', $province), 'priority' => '0.9', 'changefreq' => 'daily'];
            }

            $edition = Edition::query()->current()->first();

            if ($edition) {
                Entry::query()->where('edition_id', $edition->getKey())->confirmed()->with('company')->each(function (Entry $entry) use (&$urls): void {
                    $urls[] = ['loc' => route('bakkers.toon', $entry->company), 'priority' => '0.7', 'changefreq' => 'weekly', 'lastmod' => $entry->company->updated_at?->toAtomString()];
                });
            }

            NewsPost::query()->published()->each(function (NewsPost $post) use (&$urls): void {
                $urls[] = ['loc' => route('nieuws.toon', $post), 'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => $post->published_at?->toAtomString()];
            });

            $content = app(MachineContent::class);

            foreach ($content->artikelen() as $artikel) {
                $urls[] = ['loc' => route('blog.toon', $artikel['slug']), 'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => $artikel['updated_at'] ?? null];
            }

            foreach ($content->landingspaginas() as $pagina) {
                $urls[] = ['loc' => route('landingspagina', $pagina['slug']), 'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => $pagina['updated_at'] ?? null];
            }

            $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

            foreach ($urls as $url) {
                $lines[] = '  <url><loc>'.e($url['loc']).'</loc>'
                    .(isset($url['lastmod']) ? '<lastmod>'.e($url['lastmod']).'</lastmod>' : '')
                    .'<changefreq>'.$url['changefreq'].'</changefreq><priority>'.$url['priority'].'</priority></url>';
            }

            $lines[] = '</urlset>';

            return implode("\n", $lines);
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
