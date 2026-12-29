<div class="gk-q-row" data-id="{{ $row->id }}">
  @foreach ($fields as $col => [$label, $type])
    @php $val = $row->{$col} ?? ''; @endphp
    <span class="c-{{ $col === $first ? 'main' : 'sub' }}" data-col="{{ $col }}">
      <span class="gk-q-val">{{ in_array($type, ['area', 'select']) ? ($options[$col][$val] ?? '') : (is_numeric($val) && in_array($type, ['number', 'money']) ? ($type === 'money' ? number_format(0 + $val) : 0 + $val) : $val) }}</span>
      @if ($can['update'] && $type !== 'info')
        @if ($type === 'area' || $type === 'select')
          <select class="gk-q-edit" name="{{ $col }}" hidden>@if($type === 'select' && empty($fields[$col][2]))<option value="">None</option>@endif @foreach ($options[$col] ?? [] as $aid => $aname)<option value="{{ $aid }}" @selected($aid == $val)>{{ $aname }}</option>@endforeach</select>
        @else
          <input class="gk-q-edit" name="{{ $col }}" type="{{ in_array($type, ['number', 'money']) ? 'number' : ($type === 'date' ? 'date' : 'text') }}" step="any" value="{{ in_array($type, ['number', 'money']) && is_numeric($val) ? 0 + $val : $val }}" data-type="{{ $type }}" maxlength="50" hidden>
        @endif
      @endif
    </span>
  @endforeach
  <span class="c-act">
    @if ($can['update'])<button type="button" class="gk-q-ico" data-act="edit" title="Edit" aria-label="Edit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/></svg></button>
    <button type="button" class="gk-q-btn primary sm" data-act="save" hidden>Save</button><button type="button" class="gk-q-btn sm" data-act="cancel" hidden>Cancel</button>@endif
    @if ($can['delete'])<button type="button" class="gk-q-ico danger" data-act="delete" title="Delete" aria-label="Delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg></button>
    <span class="gk-q-confirm" hidden>Delete? <button type="button" class="gk-q-btn danger sm" data-act="yes">Yes</button><button type="button" class="gk-q-btn sm" data-act="no">No</button></span>@endif
  </span>
</div>
