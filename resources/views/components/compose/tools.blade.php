{{-- mousedown is stopped so the cursor stays in the letter. --}}
<button type="button" class="pp-tool" :disabled="submitting" @click="saveNow()" @mousedown.prevent
    title="{{ __('Save draft') }}" aria-label="{{ __('Save draft') }}">
    <x-icons.save />
</button>
<x-italic-button @click="toggleItalic()" />
