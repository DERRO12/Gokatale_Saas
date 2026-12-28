<form method="post" enctype="multipart/form-data" action="{{ route('hotel.types.save') }}" class="gkh-f" style="align-items:end">@csrf @if ($x)<input type="hidden" name="id" value="{{ $x->id }}">@endif
  <div><label>Name<input name="name" value="{{ $x->name ?? '' }}" required maxlength="60" placeholder="Double room"></label></div>
  <div><label>Price a night ({{ $cur }})<input name="price" type="number" min="0" step="any" value="{{ $x ? 0 + $x->price : '' }}" required></label></div>
  <div><label>Sleeps<input name="sleeps" type="number" min="1" max="50" value="{{ $x->sleeps ?? 2 }}" required></label></div>
  <div><label>What is in it<input name="about" value="{{ $x->about ?? '' }}" maxlength="255" placeholder="Hot water, Wi-Fi, TV, breakfast"></label></div>
  <div><label>Photo<input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label></div>
  <div><button class="gk-btn {{ $x ? 'gk-btn-ghost' : 'gk-btn-primary' }}">{{ $x ? 'Save' : 'Add type' }}</button></div>
</form>
