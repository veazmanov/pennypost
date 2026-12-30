{{-- Goes straight after @vite. Shows the page once, with its fonts already in place, so nothing shifts.
     "interactive" comes before the deferred scripts, and fonts.ready then covers just the fonts this page uses.
     After two seconds, or without JavaScript, the page shows anyway. --}}
@foreach (['roman-line', 'bold-line', 'display-italic-old-style'] as $style)
    <link rel="preload" href="{{ Vite::asset("resources/fonts/et-book/et-book-$style-figures.woff2") }}" as="font"
        type="font/woff2" crossorigin>
@endforeach
<style>.pp-fonts-pending { background: var(--paper); } .pp-fonts-pending body { opacity: 0; }</style>
<script>
    (function (root) {
        var show = function () { root.classList.remove('pp-fonts-pending'); };
        if (!document.fonts) return;
        root.classList.add('pp-fonts-pending');
        setTimeout(show, 2000);
        document.addEventListener('readystatechange', function () {
            if (document.readyState !== 'interactive') return;
            document.body.offsetHeight; // lay the page out, so the browser asks for its fonts
            document.fonts.ready.then(show, show);
        });
    })(document.documentElement);
</script>
