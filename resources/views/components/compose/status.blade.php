<p {{ $attributes->merge(['class' => 'text-xs leading-snug text-center']) }} role="status" x-text="saveStatus()"
    :style="{ color: saveState === 'failed' ? 'var(--error-red)' : 'var(--ink-soft)' }"></p>
