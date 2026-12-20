@once
  @push('head')
    <link rel="stylesheet" href="{{ asset('css/responsive-performance-filters.css') }}?v=1">
    <script defer src="{{ asset('js/responsive-performance-filters.js') }}?v=1"></script>
  @endpush
@endonce
<button type="button" class="performance-filter-toggle" data-performance-filter-toggle
  aria-label="Filters" title="Filters" aria-expanded="false" aria-controls="{{ $filterId }}" hidden>
  <x-icon name="sliders-horizontal" size="20"/>
</button>
