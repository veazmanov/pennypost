<button type="button" {{ $attributes->merge(['class' => 'pp-btn pp-btn-solid']) }} :disabled="submitting" @click="requestSend()">
    <span x-text="toSelf ? 'To journal' : 'Send'">{{ __('Send') }}</span>
</button>
