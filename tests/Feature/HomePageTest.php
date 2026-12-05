<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Tests\TestCase;

/**
 * The home page opens in every language. The test database starts empty, so the home page is made here as on the
 * site: a page with the home template at the top of each language's page tree, Lao and English copies following it.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_opens_in_every_language(): void
    {
        // Weather, prices and the like are fetched from elsewhere: answer them here, never over the internet.
        Http::preventStrayRequests();
        Http::fake();

        $home = Entry::make()->collection('pages')->locale('hm')->slug('home')->data(['title' => 'Daim Av Hlub', 'template' => 'home']);
        $home->save();
        $pages = Collection::findByHandle('pages')->structure();
        foreach (['hm', 'lo', 'en'] as $site) {
            $page = $site === 'hm' ? $home : $home->in($site);
            $this->assertNotNull($page, "The home page has no copy in {$site}.");
            $pages->in($site)->tree([['entry' => $page->id()]])->save();
        }

        foreach (['/' => 'hmn', '/lo' => 'lo', '/en' => 'en'] as $url => $lang) {
            Blink::flush();
            $this->get($url)->assertOk()->assertSee('<html lang="'.$lang, false)->assertSee(__('site.brand'));
        }
    }
}
