@props(['mobile' => false, 'header' => false])

<x-italic-button @click="$dispatch('toggle-italic')" />
<button type="button" class="pp-btn pp-btn-ghost" :disabled="submitting"
    @click="$dispatch('save-draft')">
    {{ __('Save draft') }}
</button>
<button type="button" @click="$dispatch('request-send')"
    @class(['pp-btn pp-btn-solid', 'flex-1' => $mobile])
    @if ($header) style="padding: 11px 28px; font-size: 15px;" @endif
    :disabled="submitting">
    <span x-text="toSelf ? 'Save to journal' : 'Seal &amp; send'">Seal &amp; send</span>
</button>
