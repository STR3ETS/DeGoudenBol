<?php

namespace Tests\Feature;

use App\Support\Site\Steden;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Eén pagina per breed zoekwoord en links tussen de stadspagina's. Zonder dat koos Google bij
 * "oliebollen kopen" en "beste oliebollen" steeds een andere stadspagina (december 2026).
 */
class StedenTest extends TestCase
{
    use RefreshDatabase;

    private const string API = 'https://eazy.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.eazyonline' => ['url' => self::API, 'token' => 'leestoken']]);
    }

    /** @return array<string, mixed> */
    private function stuk(string $slug, string $titel): array
    {
        return [
            'id' => 1, 'external_id' => null, 'type' => 'service', 'title' => $titel, 'slug' => $slug, 'excerpt' => 'Kort.',
            'featured_image' => null, 'featured_image_alt' => null, 'meta_title' => $titel.' | De Gouden Bol', 'meta_description' => 'Kort.',
            'published_at' => '2026-11-20T10:00:00+01:00', 'updated_at' => '2026-12-16T17:25:00+01:00', 'author' => null,
        ];
    }

    private function nepApi(): void
    {
        $stukken = [
            $this->stuk('oliebollen-kopen-rotterdam', 'Oliebollen kopen in Rotterdam'),
            $this->stuk('oliebollen-kopen-den-haag', 'Oliebollen kopen in Den Haag: zo kies je'),
            $this->stuk('oliebollen-kopen-arnhem', 'oliebollen kopen arnhem'),
            $this->stuk('beste-oliebollen-rotterdam', 'De beste oliebollen in Rotterdam'),
            $this->stuk('beste-oliebollen-utrecht', 'Beste oliebollen Utrecht'),
            $this->stuk('oliebollen-den-haag', 'Oliebollen in Den Haag, vers van de kraam'),
            $this->stuk('bakkerscursus-oliebollen', 'Bakkerscursus oliebollen'),
        ];

        $fake = [];
        foreach ($stukken as $stuk) {
            $fake[self::API.'/content/'.$stuk['slug']] = Http::response(['data' => $stuk + ['content' => '<section class="lp-hero"><h1>'.$stuk['title'].'</h1></section><section data-sectie="cta" class="lp-cta">Doe mee</section>']]);
        }
        $fake[self::API.'/content*'] = Http::response(['data' => $stukken, 'meta' => ['last_page' => 1]]);

        Http::fake($fake);
    }

    #[Test]
    public function het_overzicht_oliebollen_kopen_toont_alle_steden_op_alfabet(): void
    {
        $this->nepApi();

        $this->get('/oliebollen-kopen')->assertOk()
            ->assertSee('<title>Oliebollen kopen in jouw stad | De Gouden Bol</title>', false)
            ->assertSeeInOrder(['Oliebollen kopen in Arnhem', 'Oliebollen kopen in Den Haag', 'Oliebollen kopen in Rotterdam'])
            ->assertSee('href="'.url('/oliebollen-kopen-den-haag').'"', false)
            ->assertDontSee('Oliebollen kopen in Utrecht')
            ->assertSee('Waar let je op bij');
    }

    #[Test]
    public function een_stadspagina_linkt_naar_dezelfde_stad_en_naar_de_andere_steden(): void
    {
        $this->nepApi();

        $this->get('/oliebollen-kopen-rotterdam')->assertOk()
            ->assertSee('Ook in <em>Rotterdam</em>', false)
            ->assertSee('href="'.url('/beste-oliebollen-rotterdam').'">De beste oliebollen in Rotterdam</a>', false)
            ->assertSee('Oliebollen kopen <em>in andere steden</em>', false)
            ->assertSee('href="'.url('/oliebollen-kopen-den-haag').'">Den Haag</a>', false)
            ->assertSee('href="'.url('/oliebollen-kopen-arnhem').'">Arnhem</a>', false)
            ->assertDontSee('href="'.url('/oliebollen-kopen-rotterdam').'">Rotterdam</a>', false)
            ->assertSee('href="/oliebollen-kopen"', false)
            ->assertSeeInOrder(['<h1>Oliebollen kopen in Rotterdam</h1>', 'id="meer-steden"', 'data-sectie="cta"'], false);
    }

    #[Test]
    public function een_pagina_over_de_beste_oliebollen_linkt_naar_de_homepage(): void
    {
        $this->nepApi();

        $this->get('/beste-oliebollen-utrecht')->assertOk()
            ->assertDontSee('Ook in <em>', false)
            ->assertSee('href="'.url('/beste-oliebollen-rotterdam').'">Rotterdam</a>', false)
            ->assertSee('De beste oliebollen van Nederland &rarr;', false);
    }

    #[Test]
    public function een_losse_pagina_over_een_stad_linkt_naar_de_stadspaginas(): void
    {
        $this->nepApi();

        $this->get('/oliebollen-den-haag')->assertOk()
            ->assertSee('Ook in <em>Den Haag</em>', false)
            ->assertSee('Oliebollen kopen in Den Haag</a>', false)
            ->assertDontSee('in andere steden');

        $this->get('/bakkerscursus-oliebollen')->assertOk()->assertDontSee('id="meer-steden"', false);
    }

    #[Test]
    public function de_homepage_is_de_pagina_voor_beste_oliebollen(): void
    {
        $this->nepApi();

        $this->get('/')->assertOk()
            ->assertSee('<title>De beste oliebollen van Nederland, blind getest | De Gouden Bol</title>', false)
            ->assertSee('De beste oliebollen <em>per stad</em>', false)
            ->assertSeeInOrder(['De beste oliebollen in Rotterdam', 'De beste oliebollen in Utrecht'])
            ->assertSee('href="'.url('/oliebollen-kopen').'"', false);

        $this->get('/beste-oliebollen')->assertRedirect('/')->assertStatus(301);
    }

    #[Test]
    public function het_overzicht_staat_in_de_sitemap(): void
    {
        $this->nepApi();

        $this->get('/sitemap.xml')->assertOk()->assertSee(url('/oliebollen-kopen').'</loc>', false);
    }

    #[Test]
    public function zonder_token_staan_er_geen_steden_maar_werkt_alles(): void
    {
        config(['services.eazyonline.token' => null]);
        Http::fake();

        $this->get('/oliebollen-kopen')->assertOk()->assertDontSee('id="steden"', false)->assertSee('Waar let je op bij');
        $this->get('/')->assertOk()->assertDontSee('per stad</em>', false);

        Http::assertNothingSent();
    }

    #[Test]
    public function de_plaatsnaam_komt_uit_de_slug_met_de_nederlandse_schrijfwijze(): void
    {
        $this->assertSame('Den Haag', Steden::naam('den-haag'));
        $this->assertSame("'s-Hertogenbosch", Steden::naam('s-hertogenbosch'));
        $this->assertSame('Alphen aan den Rijn', Steden::naam('alphen-aan-den-rijn'));
        $this->assertSame('Capelle aan den IJssel', Steden::naam('capelle-aan-den-ijssel'));
        $this->assertSame('Etten-Leur', Steden::naam('etten-leur'));
        $this->assertSame('IJmuiden', Steden::naam('ijmuiden'));
    }
}
