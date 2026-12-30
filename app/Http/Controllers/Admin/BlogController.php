<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Write, edit, hide and delete blog articles. */
class BlogController extends Controller
{
    public function index(): View
    {
        return view('admin.blog.index', ['rows' => BlogPost::orderByDesc('published_at')->orderByDesc('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.blog.form', ['post' => new BlogPost(['is_published' => true, 'published_at' => now(), 'author' => 'Gokatale team'])]);
    }

    public function edit(BlogPost $post): View
    {
        return view('admin.blog.form', ['post' => $post]);
    }

    public function store(Request $request): RedirectResponse
    {
        $post = new BlogPost;
        $this->fill($request, $post);

        return redirect()->route('admin.blog.edit', $post)->with('ok', 'Article saved.'.$this->announce($post));
    }

    public function update(Request $request, BlogPost $post): RedirectResponse
    {
        $this->fill($request, $post);

        return back()->with('ok', 'Article saved.'.$this->announce($post));
    }

    public function destroy(BlogPost $post): RedirectResponse
    {
        if ($post->cover) Storage::disk('public')->delete($post->cover);
        $post->delete();

        return redirect()->route('admin.blog.index')->with('ok', 'Article deleted.');
    }

    /** A published article is sent to Bing and the other IndexNow search engines right away. */
    private function announce(BlogPost $post): string
    {
        if (! BlogPost::live()->whereKey($post->id)->exists()) return '';
        $err = \App\Services\IndexNow::ping([route('blog.show', $post->slug), route('blog.index'), url('sitemap.xml')]);

        return $err === null ? ' Search engines were told about it.' : '';
    }

    /** Super admin: send every public page to the IndexNow search engines (after big changes to the site). */
    public function pingAll(): RedirectResponse
    {
        $urls = [url('/'), route('download'), route('signup'), route('blog.index')];
        foreach (array_keys(config('gokatale_seo.pages')) as $s) $urls[] = url($s);
        foreach (BlogPost::live()->pluck('slug') as $s) $urls[] = route('blog.show', $s);
        foreach (array_keys(\App\Http\Controllers\Site\SeoController::shopPages()) as $s) $urls[] = url($s);
        array_push($urls, route('tutorials.index'), ...array_column(\App\Services\Tutorials::live(), 'url'));
        $err = \App\Services\IndexNow::ping($urls);

        return back()->with($err === null ? 'ok' : 'error', $err ?? 'Sent '.count($urls).' pages to Bing and the other IndexNow search engines.');
    }

    private function fill(Request $request, BlogPost $post): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:160', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('gk_blog_posts', 'slug')->ignore($post->id)],
            'excerpt' => ['nullable', 'string', 'max:400'],
            'body' => ['required', 'string', 'max:100000'],
            'tag' => ['nullable', 'string', 'max:60'],
            'author' => ['nullable', 'string', 'max:80'],
            'published_at' => ['nullable', 'date'],
            'is_published' => ['nullable', 'in:1'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_cover' => ['nullable', 'in:1'],
        ], ['slug.regex' => 'The web address may only have small letters, numbers and dashes.']);
        $slug = $d['slug'] ?? '' ?: Str::slug($d['title']);
        $base = $slug; $n = 2;
        while (BlogPost::where('slug', $slug)->whereKeyNot($post->id ?? 0)->exists()) $slug = $base.'-'.$n++;
        $post->fill([
            'title' => $d['title'], 'slug' => $slug, 'excerpt' => $d['excerpt'] ?? '', 'body' => $d['body'],
            'tag' => trim($d['tag'] ?? ''), 'author' => $d['author'] ?? '', 'is_published' => ! empty($d['is_published']),
            'published_at' => $d['published_at'] ?? now(),
        ]);
        if (! empty($d['remove_cover']) && $post->cover) {
            Storage::disk('public')->delete($post->cover);
            $post->cover = null;
        }
        if ($request->hasFile('cover')) {
            if ($post->cover) Storage::disk('public')->delete($post->cover);
            $post->cover = $request->file('cover')->store('blog', 'public');
        }
        $post->save();
    }
}
