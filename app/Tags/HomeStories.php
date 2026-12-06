<?php

namespace App\Tags;

use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Tags\Concerns\OutputsItems;
use Statamic\Tags\Tags;

/**
 * {{ home_stories as="stories" }}…{{ /home_stories }}: the Inspire stories on the home page, three unless limit="…":
 * the ones the team featured ("Feature on Inspire page"), newest first, then the newest of the rest. Published ones
 * in the current language, as the collection tag gives them. (Two lists, since one query can't sort by a yes/no field
 * the same way in every database.)
 */
class HomeStories extends Tags
{
    use OutputsItems;

    public function index()
    {
        $limit = max(1, (int) $this->params->get('limit', 3));

        $featured = $this->stories()->where('featured', true)->limit($limit)->get();
        $rest = $featured->count() < $limit
            ? $this->stories()->whereNotIn('id', $featured->map->id()->all())->limit($limit - $featured->count())->get()
            : collect();

        return $this->output($featured->concat($rest)->values());
    }

    private function stories()
    {
        return Entry::query()->where('collection', 'interviews')->where('site', Site::current()->handle())
            ->whereStatus('published')->orderBy('date', 'desc');
    }
}
