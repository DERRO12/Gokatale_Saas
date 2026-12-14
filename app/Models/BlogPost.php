<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A blog article on the website, written in Super admin > Blog. The body is Markdown. */
class BlogPost extends Model
{
    protected $table = 'gk_blog_posts';

    protected $guarded = ['id'];

    protected $casts = ['is_published' => 'boolean', 'published_at' => 'datetime'];

    public function scopeLive($q)
    {
        return $q->where('is_published', 1)->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** Safe HTML: raw HTML in the text is removed and only http(s), mailto and site links are kept. */
    public function html(): string
    {
        return Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? asset('storage/'.$this->cover) : null;
    }

    public function readingMinutes(): int
    {
        return max(1, (int) round(str_word_count(strip_tags($this->body)) / 200));
    }
}
