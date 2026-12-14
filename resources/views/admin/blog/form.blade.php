@extends('admin.layout', ['title' => $post->exists ? 'Edit article' : 'Write an article'])

@section('actions')<a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('admin.blog.index') }}">All articles</a>@endsection

@section('content')
<form class="gk-card" method="post" enctype="multipart/form-data" action="{{ $post->exists ? route('admin.blog.update', $post) : route('admin.blog.store') }}">@csrf
  <div class="gk-field"><label>Title</label><input type="text" name="title" value="{{ old('title', $post->title) }}" required maxlength="190"></div>
  <div class="gk-row">
    <div class="gk-field"><label>Web address (empty = made from the title)</label><input type="text" name="slug" value="{{ old('slug', $post->slug) }}" placeholder="how-to-cut-stock-losses" maxlength="160"></div>
    <div class="gk-field"><label>Topic (for example Stock, Staff, Money, News)</label><input type="text" name="tag" value="{{ old('tag', $post->tag) }}" maxlength="60"></div>
  </div>
  <div class="gk-field"><label>Short summary (shows in the list and in Google)</label><textarea name="excerpt" rows="2" maxlength="400">{{ old('excerpt', $post->excerpt) }}</textarea></div>
  <div class="gk-field"><label>Article</label>
    <textarea name="body" rows="22" required style="font-family:Consolas,monospace;font-size:14px">{{ old('body', $post->body) }}</textarea>
    <small class="gk-help">Write normally. ## Heading, **bold**, - list item, [link text](https://...) and blank lines between paragraphs.</small></div>
  <div class="gk-row">
    <div class="gk-field"><label>Cover picture (JPG, PNG or WebP, up to 3 MB; best 1200 x 630)</label><input type="file" name="cover" accept="image/jpeg,image/png,image/webp">
      @if ($post->cover)<small class="gk-help">Now: <a href="{{ $post->coverUrl() }}" target="_blank">picture</a> &middot; <label style="display:inline"><input type="checkbox" name="remove_cover" value="1"> remove</label></small>@endif</div>
    <div class="gk-field"><label>Author</label><input type="text" name="author" value="{{ old('author', $post->author) }}" maxlength="80"></div>
    <div class="gk-field"><label>Publish date</label><input type="datetime-local" name="published_at" value="{{ old('published_at', $post->published_at?->format('Y-m-d\TH:i')) }}"></div>
  </div>
  <label class="gk-check" style="margin:8px 0 16px"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $post->is_published))> Show on the website</label>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="gk-btn gk-btn-primary">Save</button>
    @if ($post->exists && $post->is_published)<a class="gk-btn gk-btn-ghost" href="{{ route('blog.show', $post->slug) }}" target="_blank">View on the website</a>@endif
  </div>
</form>
@if ($post->exists)
<form method="post" action="{{ route('admin.blog.destroy', $post) }}" onsubmit="return confirm('Delete this article for good?')" style="margin-top:14px">@csrf @method('DELETE')
  <button class="gk-btn gk-btn-danger gk-btn-sm">Delete article</button></form>
@endif
@endsection
