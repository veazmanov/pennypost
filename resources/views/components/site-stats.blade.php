@props(['stats'])

<details class="mt-7 border-t border-[var(--line)]">
    <summary class="cursor-pointer py-4 text-lg">Stats for nerds</summary>

    <dl class="divide-y divide-[var(--line)]">
        @foreach ([
            'JavaScript on this page' => '0 KB',
            'Stylesheet (gzip)' => number_format($stats['cssGzip'] / 1000, 2).' KB',
            'Fonts on this page' => number_format($stats['fonts'] / 1000, 1).' KB',
            'External requests' => '0',
            'Tracking scripts' => '0',
            'Advertising' => 'None',
        ] as $label => $value)
            <div class="flex items-baseline justify-between gap-3 py-2">
                <dt>{{ $label }}</dt>
                <dd class="pp-mono text-sm whitespace-nowrap">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <p class="mt-5">We keep a performance budget. Each build checks that the stylesheet stays within
        {{ $stats['cssBudget'] / 1000 }} KB and each page’s JavaScript within {{ $stats['jsBudget'] / 1000 }} KB, both gzipped.</p>
    <p class="mt-3">The painting on the homepage comes in several sizes. Your browser picks one,
        between {{ round($stats['paintingMin'] / 1000) }} and {{ round($stats['paintingMax'] / 1000) }} KB.</p>
    <p class="mt-4 pp-muted">Built with Laravel, Alpine.js, SQLite and a little patience.</p>
</details>
