{{-- Needs `italic` in scope. mousedown is stopped so the letter keeps its selection. --}}
<button type="button" {{ $attributes->merge(['class' => 'pp-btn pp-btn-ghost']) }} aria-label="{{ __('Italic') }}"
    title="{{ __('Italic (⌘I or Ctrl+I)') }}" aria-pressed="false" :aria-pressed="italic.toString()" @mousedown.prevent>
    <i class="pp-serif">I</i>
</button>
