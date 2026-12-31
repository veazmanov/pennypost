{{-- Needs `italic` in scope. mousedown is stopped so the letter keeps its selection. --}}
<button type="button" {{ $attributes->merge(['class' => 'pp-btn pp-btn-ghost']) }}
    title="{{ __('Italics (⌘I or Ctrl+I)') }}" aria-pressed="false" :aria-pressed="italic.toString()" @mousedown.prevent>
    <i class="pp-serif">{{ __('emphasis') }}</i>
</button>
