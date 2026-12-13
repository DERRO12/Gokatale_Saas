@extends('admin.layout', ['title' => 'Website'])

@section('content')
<style>
.gkw-sec{margin-bottom:28px}
.gkw-sec>h2{font-size:18px;margin:0 0 4px}.gkw-sec>p.gk-help{margin:0 0 14px}
.gkw-brand{display:grid;gap:10px;margin-bottom:8px}
.gkw-logo{display:grid;grid-template-columns:1fr auto;gap:8px 14px;align-items:center;padding:12px 14px;border:1px dashed var(--gk-line);border-radius:12px;background:#fafcfb}
.gkw-logo.dark{background:#13201c;color:#fff}.gkw-logo small{display:block;font-size:12px;opacity:.75;font-weight:400}
.gkw-logo img{max-height:48px;max-width:200px}.gkw-logo input[type=file]{grid-column:1/-1}.gkw-logo label{grid-column:1/-1;font-weight:500;font-size:13px}
.gkw-banner-preview{border-radius:10px;padding:10px 14px;font-size:14px;text-align:center;margin:8px 0 14px}
.gkw-banner-preview.brand{background:#0b7a4b;color:#fff}.gkw-banner-preview.accent{background:#f2a516;color:#2a1b00}.gkw-banner-preview.dark{background:#13201c;color:#fff}
.gkw-slides{display:grid;gap:14px}
.gkw-slide{display:grid;grid-template-columns:240px 1fr;gap:16px;border:1px solid var(--gk-line);border-radius:14px;background:#fff;padding:14px}
.gkw-slide.off{opacity:.6}
.gkw-thumb{position:relative;border-radius:10px;overflow:hidden;aspect-ratio:16/9;background:linear-gradient(135deg,#053b2a,#0b7a4b);color:#fff;display:flex;flex-direction:column;justify-content:flex-end;padding:12px;background-size:cover;background-position:center}
.gkw-thumb::before{content:"";position:absolute;inset:0;background:linear-gradient(0deg,rgba(0,0,0,.65),rgba(0,0,0,.05))}
.gkw-thumb>*{position:relative}.gkw-thumb b{font-size:14px;line-height:1.25}.gkw-thumb small{font-size:11px;opacity:.85}
.gkw-thumb .btns{display:flex;gap:5px;margin-top:6px}.gkw-thumb .btns span{font-size:10px;padding:3px 8px;border-radius:6px;background:#10b981}.gkw-thumb .btns span+span{background:rgba(255,255,255,.2)}
.gkw-slide details summary{cursor:pointer;font-weight:600;color:var(--gk-brand)}
.gkw-tools{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:8px}
.gkw-tools form{display:inline}
.gkw-two{display:grid;grid-template-columns:1fr 1fr;gap:10px}
@media (max-width:900px){.gkw-slide,.gkw-two{grid-template-columns:1fr}}
</style>

<div class="gk-grid-2" style="align-items:start">
  <form class="gk-card gkw-sec" method="post" action="{{ route('admin.website.brand') }}" enctype="multipart/form-data">@csrf
    <h2>Logo and icon</h2>
    <p class="gk-help">Whatever you upload here replaces the Gokatale logo everywhere: the website menu, sign-up, the login pages, Super admin, browser tabs, phone home screens and Google. Empty boxes keep the built-in Gokatale logo.</p>
    <div class="gkw-brand">
      <div class="gkw-logo"><div><b>Main logo</b><small>For white backgrounds: website menu, small screens. Wide PNG, about 360 × 90.</small></div>
        @if ($logo)<img src="{{ asset('storage/'.$logo) }}" alt="Current logo"><label><input type="checkbox" name="remove_logo" value="1"> Remove</label>@else<span class="gk-help">Built-in logo</span>@endif
        <input type="file" name="logo" accept=".jpg,.jpeg,.png,.webp"></div>
      <div class="gkw-logo dark"><div><b>Logo for dark backgrounds</b><small>Usually a white version: login pages, sign-up, Super admin menu.</small></div>
        @if ($logoWhite)<img src="{{ asset('storage/'.$logoWhite) }}" alt="Current white logo"><label><input type="checkbox" name="remove_logo_white" value="1"> Remove</label>@else<span class="gk-help" style="color:#cbd6d1">Built-in logo</span>@endif
        <input type="file" name="logo_white" accept=".jpg,.jpeg,.png,.webp"></div>
      <div class="gkw-logo"><div><b>Icon (square)</b><small>Browser tab, phone home screen, small marks. A square PNG, at least 512 × 512; the middle square is used.</small></div>
        <img src="{{ $icons['192'] }}" alt="Current icon" style="width:48px;height:48px;border-radius:12px">
        @if ($icons['custom'])<label><input type="checkbox" name="remove_icon" value="1"> Back to the built-in icon</label>@endif
        <input type="file" name="icon" accept=".jpg,.jpeg,.png,.webp"></div>
    </div>
    <h2 style="margin-top:22px">Banner strip</h2>
    <p class="gk-help">A thin strip above the website menu, for offers and news. For example: "December offer: 2 months free on yearly plans".</p>
    <label style="display:flex;gap:8px;align-items:center;font-weight:600;margin-bottom:10px"><input type="checkbox" name="banner_on" value="1" @checked($banner['on'])> Show the banner</label>
    <div class="gk-field"><label>Text</label><input type="text" name="banner_text" maxlength="200" value="{{ old('banner_text', $banner['text']) }}" data-preview="text"></div>
    <div class="gkw-two">
      <div class="gk-field"><label>Button text (optional)</label><input type="text" name="banner_label" maxlength="40" value="{{ old('banner_label', $banner['label']) }}" placeholder="Claim offer" data-preview="label"></div>
      <div class="gk-field"><label>Button link</label><input type="text" name="banner_url" value="{{ old('banner_url', $banner['url']) }}" placeholder="signup or https://..."></div>
    </div>
    <div class="gk-field"><label>Colour</label>
      <select name="banner_style" data-preview="style">
        @foreach (['brand' => 'Green', 'accent' => 'Gold', 'dark' => 'Dark'] as $v => $l)<option value="{{ $v }}" @selected($banner['style'] === $v)>{{ $l }}</option>@endforeach
      </select>
    </div>
    <div class="gkw-banner-preview {{ $banner['style'] }}" id="gkw-bp"><span>{{ $banner['text'] ?: 'Your banner text' }}</span> <b>{{ $banner['label'] ? '→ '.$banner['label'] : '' }}</b></div>
    <button class="gk-btn gk-btn-primary">Save logo, icon and banner</button>
  </form>

  <form class="gk-card gkw-sec" method="post" action="{{ route('admin.website.video') }}" enctype="multipart/form-data">@csrf
    <h2>How it works video</h2>
    <p class="gk-help">Plays under "How it works" on the home page. MP4 is best (up to {{ $uploadLimit }}). Upload a new file to replace it.</p>
    @if ($video['path'])
      <video src="{{ asset('storage/'.$video['path']) }}" @if ($video['poster']) poster="{{ asset('storage/'.$video['poster']) }}" @endif controls preload="metadata" style="width:100%;border-radius:10px;background:#000;margin-bottom:10px"></video>
    @endif
    <div class="gk-field"><label>Heading above the video (optional)</label><input name="title" maxlength="120" value="{{ $video['title'] }}" placeholder="See Gokatale in 2 minutes"></div>
    <div class="gkw-two">
      <div class="gk-field"><label>{{ $video['path'] ? 'Replace video' : 'Video file' }}</label><input type="file" name="video" accept="video/mp4,video/webm"></div>
      <div class="gk-field"><label>Cover picture (optional)</label><input type="file" name="poster" accept="image/*"></div>
    </div>
    <div class="gkw-tools"><button class="gk-btn gk-btn-primary gk-btn-sm">Save video</button>
      @if ($video['path'])<button class="gk-btn gk-btn-ghost gk-btn-sm" name="remove" value="1" style="color:#b42318!important" onclick="return confirm('Remove the video from the home page?')">Remove video</button>@endif</div>
  </form>

  <form class="gk-card gkw-sec" method="post" action="{{ route('admin.website.slides.store') }}" enctype="multipart/form-data">@csrf
    <h2>Add a hero slide</h2>
    <p class="gk-help">Slides rotate at the top of the home page. With no slides, the standard hero shows. Links can be a page here (<code>signup</code>, <code>download</code>, <code>bar-pos</code>, <code>#pricing</code>) or a full https link.</p>
    <div class="gk-field"><label>Heading</label><input type="text" name="title" maxlength="160" required value="{{ old('title') }}" placeholder="Run your restaurant from one place"></div>
    <div class="gk-field"><label>Text under the heading</label><textarea name="subtitle" rows="2" maxlength="400">{{ old('subtitle') }}</textarea></div>
    <div class="gk-field"><label>Background picture (wide, about 1920 × 900; JPG, PNG or WebP up to 5 MB)</label><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></div>
    <div class="gkw-two">
      <div class="gk-field"><label>Main button text</label><input type="text" name="btn1_label" maxlength="40" value="{{ old('btn1_label', 'Start free trial') }}"></div>
      <div class="gk-field"><label>Main button link</label><input type="text" name="btn1_url" value="{{ old('btn1_url', 'signup') }}"></div>
      <div class="gk-field"><label>Second button text (optional)</label><input type="text" name="btn2_label" maxlength="40" value="{{ old('btn2_label') }}" placeholder="See pricing"></div>
      <div class="gk-field"><label>Second button link</label><input type="text" name="btn2_url" value="{{ old('btn2_url') }}" placeholder="#pricing"></div>
    </div>
    <button class="gk-btn gk-btn-primary gk-btn-block">Add slide</button>
  </form>
</div>

<div class="gkw-sec">
  <h2>Hero slides ({{ $slides->count() }})</h2>
  <p class="gk-help">The first shown slide's heading is the page's main title for Google. Use the arrows to change the order.</p>
  <div class="gkw-slides">
  @forelse ($slides as $n => $s)
    <div class="gkw-slide {{ $s->is_active ? '' : 'off' }}">
      <div class="gkw-thumb" @if ($s->imageUrl()) style="background-image:url('{{ $s->imageUrl() }}')" @endif>
        <b>{{ $s->title }}</b>@if ($s->subtitle)<small>{{ Str::limit($s->subtitle, 70) }}</small>@endif
        <div class="btns">@if ($s->btn1_label)<span>{{ $s->btn1_label }}</span>@endif @if ($s->btn2_label)<span>{{ $s->btn2_label }}</span>@endif</div>
      </div>
      <div>
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center">
          <b>{{ $n + 1 }}. {{ $s->title }}</b>
          @if ($s->is_active)<span class="gk-badge active">Showing</span>@else<span class="gk-badge">Hidden</span>@endif
        </div>
        <div class="gkw-tools">
          <form method="post" action="{{ route('admin.website.slides.move', [$s, 'up']) }}">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm" @disabled($n === 0) title="Move up">&uarr;</button></form>
          <form method="post" action="{{ route('admin.website.slides.move', [$s, 'down']) }}">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm" @disabled($n === $slides->count() - 1) title="Move down">&darr;</button></form>
          <form method="post" action="{{ route('admin.website.slides.destroy', $s) }}" onsubmit="return confirm('Delete this slide?')">@csrf @method('DELETE')<button class="gk-btn gk-btn-ghost gk-btn-sm" style="color:#b42318!important">Delete</button></form>
        </div>
        <details style="margin-top:10px"><summary>Edit</summary>
          <form method="post" action="{{ route('admin.website.slides.update', $s) }}" enctype="multipart/form-data" style="margin-top:10px">@csrf
            <div class="gk-field"><label>Heading</label><input type="text" name="title" maxlength="160" required value="{{ $s->title }}"></div>
            <div class="gk-field"><label>Text</label><textarea name="subtitle" rows="2" maxlength="400">{{ $s->subtitle }}</textarea></div>
            <div class="gkw-two">
              <div class="gk-field"><label>Main button text</label><input type="text" name="btn1_label" maxlength="40" value="{{ $s->btn1_label }}"></div>
              <div class="gk-field"><label>Main button link</label><input type="text" name="btn1_url" value="{{ $s->btn1_url }}"></div>
              <div class="gk-field"><label>Second button text</label><input type="text" name="btn2_label" maxlength="40" value="{{ $s->btn2_label }}"></div>
              <div class="gk-field"><label>Second button link</label><input type="text" name="btn2_url" value="{{ $s->btn2_url }}"></div>
            </div>
            <div class="gk-field"><label>Replace the picture</label><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></div>
            @if ($s->image_path)<label style="display:block;margin-bottom:8px"><input type="checkbox" name="remove_image" value="1"> Remove the picture (use the green background)</label>@endif
            <label style="display:block;margin-bottom:12px"><input type="checkbox" name="is_active" value="1" @checked($s->is_active)> Show on the website</label>
            <button class="gk-btn gk-btn-primary gk-btn-sm">Save slide</button>
          </form>
        </details>
      </div>
    </div>
  @empty
    <div class="gk-card gk-help">No slides yet, so the home page shows the standard hero. Add your first slide above.</div>
  @endforelse
  </div>
</div>

<script>
(function () {
  var bp = document.getElementById('gkw-bp');
  document.querySelectorAll('[data-preview]').forEach(function (el) {
    el.addEventListener('input', function () {
      var k = el.getAttribute('data-preview');
      if (k === 'text') bp.querySelector('span').textContent = el.value || 'Your banner text';
      if (k === 'label') bp.querySelector('b').textContent = el.value ? '→ ' + el.value : '';
      if (k === 'style') bp.className = 'gkw-banner-preview ' + el.value;
    });
    el.addEventListener('change', function () { el.dispatchEvent(new Event('input')); });
  });
})();
</script>
@endsection
