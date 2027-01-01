{{-- The label of a Menu Manager item: its icon, its name and its tag image --}}
@if ($item['icon'] !== '')
    <img src="{{ $item['icon'] }}" alt="" class="inline-block h-4 w-auto">
@elseif (preg_match('/^[\w\s-]+$/', $item['iconCss']))
    <i class="{{ $item['iconCss'] }}" aria-hidden="true"></i>
@endif
<span>{{ $item['name'] }}</span>
@if ($item['linkTagImage'] !== '')
    <img src="{{ $item['linkTagImage'] }}" alt="" class="inline-block h-4 w-auto">
@endif
