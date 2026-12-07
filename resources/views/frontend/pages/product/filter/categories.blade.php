<ul class="pf-list">
    @foreach ($categories as $category)
        @php
            $on = $filters->hasCategory($category->cate_slug);
            $count = $categoryCounts[$category->cate_id] ?? 0;
        @endphp
        <li>
            @if ($count === 0 && ! $on)
                <span class="pf-list__item is-off" aria-disabled="true">
                    <span class="pf-check" aria-hidden="true"></span>{{ $category->cate_name }}<span class="pf-count">0</span>
                </span>
            @else
                <a class="pf-list__item {{ $on ? 'is-active' : '' }}" href="{{ $filters->categoryUrl($category->cate_slug) }}"
                    data-filter-link role="checkbox" aria-checked="{{ $on ? 'true' : 'false' }}">
                    <span class="pf-check" aria-hidden="true"></span>{{ $category->cate_name }}<span class="pf-count">{{ $count }}</span>
                </a>
            @endif
        </li>
    @endforeach
</ul>
