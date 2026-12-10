<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A slide in the home page hero, managed in Super admin, Website. */
class SiteSlide extends Model
{
    protected $table = 'gk_site_slides';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }

    /** A button link: full https links stay as they are; "signup" or "/download" become links on this site. */
    public static function link(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^(https?:|mailto:|tel:|\#)#i', $url)) {
            return $url;
        }

        return url(ltrim($url, '/'));
    }
}
