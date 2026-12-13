<?php

namespace App\Http\Controllers\Admin;

require_once resource_path('gk/brand.php');

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\SiteSlide;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** The public website's look: logo, the banner strip above the menu, and the home page hero slides. */
class WebsiteController extends Controller
{
    private const IMAGE = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
    private const LINK = ['nullable', 'string', 'max:255', 'regex:#^(https?://|/|\#|mailto:|tel:|[A-Za-z0-9])#'];

    public function index(): View
    {
        return view('admin.website', [
            'slides' => SiteSlide::orderBy('sort_order')->orderBy('id')->get(),
            'logo' => PlatformSetting::read('site_logo'),
            'logoWhite' => PlatformSetting::read('site_logo_white'),
            'icons' => gk_brand_icons(url('/').'/', PlatformSetting::read('site_icon_v')),
            'banner' => [
                'on' => PlatformSetting::read('banner_on') === '1',
                'text' => PlatformSetting::read('banner_text'),
                'label' => PlatformSetting::read('banner_label'),
                'url' => PlatformSetting::read('banner_url'),
                'style' => PlatformSetting::read('banner_style') ?: 'brand',
            ],
            'uploadLimit' => ini_get('upload_max_filesize'),
            'video' => [
                'path' => PlatformSetting::read('howto_video'),
                'poster' => PlatformSetting::read('howto_poster'),
                'title' => PlatformSetting::read('howto_title'),
            ],
        ]);
    }

    /** The "How it works" video on the home page: upload, replace or remove. */
    public function video(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:300000'],
            'poster' => ['nullable', ...self::IMAGE],
            'title' => ['nullable', 'string', 'max:120'],
            'remove' => ['nullable', 'boolean'],
        ], ['video.mimetypes' => 'Upload an MP4 or WebM video.', 'video.max' => 'The video can be up to 300 MB.']);
        if ($request->boolean('remove')) {
            $this->deleteFile(PlatformSetting::read('howto_video'));
            $this->deleteFile(PlatformSetting::read('howto_poster'));
            PlatformSetting::write('howto_video', '');
            PlatformSetting::write('howto_poster', '');
            Cache::forget('gk.settings');

            return back()->with('ok', 'Video removed. The home page shows the three steps without it.');
        }
        if ($request->hasFile('video')) {
            $this->deleteFile(PlatformSetting::read('howto_video'));
            PlatformSetting::write('howto_video', $request->file('video')->store('site/video', 'public'));
        }
        if ($request->hasFile('poster')) {
            $this->deleteFile(PlatformSetting::read('howto_poster'));
            PlatformSetting::write('howto_poster', $request->file('poster')->store('site/video', 'public'));
        }
        PlatformSetting::write('howto_title', trim((string) ($d['title'] ?? '')));
        Cache::forget('gk.settings');

        return back()->with('ok', PlatformSetting::read('howto_video') ? 'Video saved. It plays under "How it works" on the home page.' : 'Saved. Upload a video to show it on the home page.');
    }

    public function brand(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'logo' => ['nullable', ...self::IMAGE],
            'remove_logo' => ['nullable', 'boolean'],
            'logo_white' => ['nullable', ...self::IMAGE],
            'remove_logo_white' => ['nullable', 'boolean'],
            'icon' => ['nullable', ...self::IMAGE],
            'remove_icon' => ['nullable', 'boolean'],
            'banner_text' => ['nullable', 'string', 'max:200'],
            'banner_label' => ['nullable', 'string', 'max:40'],
            'banner_url' => self::LINK,
            'banner_style' => ['required', 'in:brand,accent,dark'],
        ]);
        if ($request->hasFile('logo')) {
            $this->deleteFile(PlatformSetting::read('site_logo'));
            PlatformSetting::write('site_logo', $request->file('logo')->store('site', 'public'));
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteFile(PlatformSetting::read('site_logo'));
            PlatformSetting::write('site_logo', '');
        }
        if ($request->hasFile('logo_white')) {
            $this->deleteFile(PlatformSetting::read('site_logo_white'));
            PlatformSetting::write('site_logo_white', $request->file('logo_white')->store('site', 'public'));
        } elseif ($request->boolean('remove_logo_white')) {
            $this->deleteFile(PlatformSetting::read('site_logo_white'));
            PlatformSetting::write('site_logo_white', '');
        }
        $iconDir = storage_path('app/public/site/brand');
        if ($request->hasFile('icon')) {
            try {
                gk_brand_make_icons($request->file('icon')->getRealPath(), $iconDir);
            } catch (\RuntimeException $e) {
                return back()->withErrors(['icon' => $e->getMessage()]);
            }
            PlatformSetting::write('site_icon_v', (string) time());
        } elseif ($request->boolean('remove_icon')) {
            \Illuminate\Support\Facades\File::deleteDirectory($iconDir);
            PlatformSetting::write('site_icon_v', '');
        }
        PlatformSetting::write('banner_on', $request->boolean('banner_on') && trim((string) ($d['banner_text'] ?? '')) !== '' ? '1' : '0');
        foreach (['banner_text', 'banner_label', 'banner_url', 'banner_style'] as $k) {
            PlatformSetting::write($k, trim((string) ($d[$k] ?? '')));
        }
        Cache::forget('gk.settings');

        return back()->with('ok', 'Logo, icon and banner saved. Every page uses them now (browsers may keep the old tab icon for a few minutes).');
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validated($request, true);
        $d['sort_order'] = (int) SiteSlide::max('sort_order') + 1;
        $d['image_path'] = $request->file('image')?->store('site/slides', 'public');
        SiteSlide::create($d + ['is_active' => true]);

        return back()->with('ok', 'Slide added to the home page.');
    }

    public function update(Request $request, SiteSlide $slide): RedirectResponse
    {
        $d = $this->validated($request, false);
        if ($request->hasFile('image')) {
            $this->deleteFile($slide->image_path);
            $d['image_path'] = $request->file('image')->store('site/slides', 'public');
        } elseif ($request->boolean('remove_image')) {
            $this->deleteFile($slide->image_path);
            $d['image_path'] = null;
        }
        $slide->update($d + ['is_active' => $request->boolean('is_active')]);

        return back()->with('ok', 'Slide saved.');
    }

    public function move(SiteSlide $slide, string $dir): RedirectResponse
    {
        $list = SiteSlide::orderBy('sort_order')->orderBy('id')->get()->values();
        $i = $list->search(fn ($s) => $s->id === $slide->id);
        $j = $dir === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($list[$j])) {
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }
        foreach ($list as $n => $s) {
            $s->forceFill(['sort_order' => $n + 1])->save();
        }

        return back();
    }

    public function destroy(SiteSlide $slide): RedirectResponse
    {
        $this->deleteFile($slide->image_path);
        $slide->delete();

        return back()->with('ok', 'Slide deleted.');
    }

    private function validated(Request $request, bool $new): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:400'],
            'image' => ['nullable', ...self::IMAGE],
            'btn1_label' => ['nullable', 'string', 'max:40', 'required_with:btn1_url'],
            'btn1_url' => [...self::LINK, 'required_with:btn1_label'],
            'btn2_label' => ['nullable', 'string', 'max:40', 'required_with:btn2_url'],
            'btn2_url' => [...self::LINK, 'required_with:btn2_label'],
        ], ['btn1_url.required_with' => 'Add where the first button goes.', 'btn2_url.required_with' => 'Add where the second button goes.']);
        unset($d['image']);

        return $d;
    }

    private function deleteFile(?string $path): void
    {
        if ($path && str_starts_with($path, 'site/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
