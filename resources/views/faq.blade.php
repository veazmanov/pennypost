<x-info-page title="Frequently asked questions">
    <div class="space-y-7">
        <section>
            <h2 class="pp-stamp-title">What time do I get my mail?</h2>
            <p class="pp-stamp-body text-base">{{ \App\Models\Message::scheduleDescription() }}
                See the <a href="{{ route('schedule') }}" class="pp-link">delivery schedule</a> for examples.</p>
        </section>
        <section>
            <h2 class="pp-stamp-title">Can I take back a sealed letter?</h2>
            <p class="pp-stamp-body text-base">No. You can edit a draft as often as you like. Once sealed, a letter can’t be changed or recalled, even while it’s in the post.</p>
        </section>
        <section>
            <h2 class="pp-stamp-title">Can I write to myself?</h2>
            <p class="pp-stamp-body text-base">Yes, if you enable the private journal in <a class="pp-link" href="{{ route('profile.edit') }}">Preferences</a>. Writing to yourself adds to today’s journal page immediately. Turning the journal off hides those pages and keeps them for later.</p>
        </section>
        <section>
            <h2 class="pp-stamp-title">Is Penny Post end-to-end encrypted?</h2>
            <p class="pp-stamp-body text-base">No. Penny Post can technically access the contents of letters. Read the <a class="pp-link" href="{{ route('privacy') }}">privacy policy</a> before sharing sensitive information.</p>
        </section>
        <section>
            <h2 class="pp-stamp-title">Is Penny Post open source?</h2>
            <p class="pp-stamp-body text-base">Yes. The source code is on <a class="pp-link" href="{{ config('pennypost.repository_url') }}">GitHub</a>.</p>
        </section>
        <section>
            <h2 class="pp-stamp-title">Who created Penny Post?</h2>
            <p class="pp-stamp-body text-base">Two friends started Penny Post. <a class="pp-link" href="https://vjbe.net">Victor Azmanov</a> maintains it. His co-founder prefers to stay anonymous.</p>
        </section>
        <section>
            <h2 class="pp-stamp-title">How can I get in touch?</h2>
            <p class="pp-stamp-body text-base">Email <a class="pp-link" href="mailto:{{ config('pennypost.contact_email') }}">{{ config('pennypost.contact_email') }}</a> or <a class="pp-link" href="{{ config('pennypost.repository_url') }}/issues">report a bug on GitHub</a>.</p>
        </section>
    </div>
</x-info-page>
