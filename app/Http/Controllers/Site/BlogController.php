<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public blog: tips for restaurants, bars and shops, and Gokatale news. */
class BlogController extends Controller
{
    public function index(Request $request): View
    {
        $tag = (string) $request->query('tag', '');
        $q = BlogPost::live()->orderByDesc('published_at');
        if ($tag !== '') $q->where('tag', $tag);

        return view('site.blog.index', [
            'posts' => $q->paginate(12)->withQueryString(),
            'tags' => BlogPost::live()->where('tag', '!=', '')->distinct()->orderBy('tag')->pluck('tag'),
            'tag' => $tag,
        ]);
    }

    public function show(string $slug): View
    {
        $post = BlogPost::live()->where('slug', $slug)->firstOrFail();
        BlogPost::whereKey($post->id)->increment('views');

        return view('site.blog.show', [
            'post' => $post,
            'more' => BlogPost::live()->whereKeyNot($post->id)->orderByDesc('published_at')->limit(3)->get(),
        ]);
    }
}
