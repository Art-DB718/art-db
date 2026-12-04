{{-- PWA + push JS injected into Filament admin's <head>. Filament uses its
     own asset pipeline and does not pick up @vite from resources/views/layouts,
     so this partial carries the manifest tags and loads our app.js (SW
     registration + window.ArtDbPush helper used by the profile toggle).
     Only JS is loaded; Filament has its own Tailwind build. --}}
<x-pwa-head />
@vite(['resources/js/app.js'])
{{-- Hard mobile override: on phones (<640 px) collapse every form grid to a
     single column, regardless of what breakpoints the resource schema set.
     Filament's Grid uses CSS variables (--cols-default, --cols-md, --cols-lg)
     resolved via grid-template-columns. On narrow viewports we override that
     template directly, and reset per-item column spans so a field that was
     set to columnSpan(2) doesn't stretch past the grid. --}}
<style>
    @media (max-width: 639px) {
        .fi-fo-component-ctn,
        .fi-section-content-ctn .fi-fo-component-ctn {
            grid-template-columns: minmax(0, 1fr) !important;
        }
        .fi-fo-component-ctn > * {
            grid-column: 1 / -1 !important;
        }
    }
</style>
