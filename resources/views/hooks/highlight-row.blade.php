{{-- Admin-only. When ArtworkResource\Pages\CreateArtwork redirects back
     to the index with ?highlight={id}, ArtworkResource::table() paints
     the matching <tr> with the class "artdb-just-created". This hook
     injects the companion CSS (a brief amber glow that fades out) plus
     a tiny script that scrolls that row into view on first load and
     strips the highlight query param so a reload doesn't re-flash. --}}
<style>
    @keyframes artdbFlashRow {
        0%   { background-color: rgba(251, 191, 36, 0.35); }
        70%  { background-color: rgba(251, 191, 36, 0.20); }
        100% { background-color: transparent; }
    }
    .artdb-just-created,
    .artdb-just-created td,
    .artdb-just-created th {
        animation: artdbFlashRow 3.5s ease-out 1 forwards;
    }
    .artdb-just-created {
        outline: 2px solid rgba(217, 119, 6, 0.55);
        outline-offset: -2px;
    }
    @media (prefers-color-scheme: dark) {
        @keyframes artdbFlashRow {
            0%   { background-color: rgba(251, 191, 36, 0.25); }
            70%  { background-color: rgba(251, 191, 36, 0.12); }
            100% { background-color: transparent; }
        }
    }
</style>
<script>
    (function () {
        function scrollToHighlight() {
            var row = document.querySelector('.artdb-just-created');
            if (!row) return false;
            try {
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } catch (_) {
                row.scrollIntoView();
            }
            // Clean the URL so a page refresh doesn't re-flash the same row.
            try {
                var u = new URL(window.location.href);
                if (u.searchParams.has('highlight')) {
                    u.searchParams.delete('highlight');
                    window.history.replaceState({}, '', u.toString());
                }
            } catch (_) { /* noop */ }
            return true;
        }

        // Filament renders the table through Livewire, so the row can
        // appear after this script runs. Try on DOMContentLoaded, then
        // retry a few times through the first second before giving up.
        document.addEventListener('DOMContentLoaded', function () {
            if (scrollToHighlight()) return;
            var tries = 0;
            var timer = setInterval(function () {
                if (scrollToHighlight() || ++tries >= 10) clearInterval(timer);
            }, 100);
        });
    })();
</script>
