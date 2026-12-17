<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Site\MachineContent;
use App\Support\Site\Steden;
use Illuminate\Contracts\View\View;

/**
 * Blogs en landingspagina's van de contentmachine (zie MachineContent). De pagina's hebben hun
 * eigen kopblok en secties in de opmaak van de site, dus hier komt alleen de omlijsting omheen,
 * met onder een stadspagina de links naar de andere steden (zie Steden).
 */
class ContentController extends Controller
{
    public function __construct(private readonly MachineContent $content) {}

    public function index(): View
    {
        return view('site.blog', ['artikelen' => $this->content->artikelen()]);
    }

    public function artikel(string $slug): View
    {
        $pagina = $this->content->artikel($slug);

        abort_unless($pagina !== null, 404);

        return view('site.content', ['pagina' => $pagina, 'schema' => 'Article', 'rond' => null]);
    }

    public function landingspagina(string $slug, Steden $steden): View
    {
        $pagina = $this->content->landingspagina($slug);

        abort_unless($pagina !== null, 404);

        return view('site.content', ['pagina' => $pagina, 'schema' => 'WebPage', 'rond' => $steden->rond($slug)]);
    }

    /** Het overzicht voor "oliebollen kopen": alle steden met een eigen pagina. */
    public function kopen(Steden $steden): View
    {
        return view('site.oliebollen-kopen', ['steden' => $steden->vanSoort('oliebollen-kopen')]);
    }
}
