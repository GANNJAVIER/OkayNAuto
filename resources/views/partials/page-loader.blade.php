{{--
    Loading screen (resources/js/components/page-loader.js).
    Shown while a page's stylesheet, scripts and fonts load, and again when a link or form opens another page,
    until that page arrives. Its style is inline so it shows before the stylesheet has loaded.
    A link or form with data-no-loader (or a download / export / new tab) does not show it.
--}}
<style>
    .ona-loader {
        position: fixed; inset: 0; z-index: 2000;
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1rem;
        background: rgba(255, 255, 255, .92);
        font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #041432;
        opacity: 1; visibility: visible; transition: opacity .2s ease, visibility .2s ease;
    }
    .ona-loader.is-hidden { opacity: 0; visibility: hidden; pointer-events: none; }
    .ona-loader__logo { width: 72px; height: 72px; object-fit: contain; }
    .ona-loader__spinner {
        width: 2.25rem; height: 2.25rem; border-radius: 50%;
        border: .25rem solid #dbe3ef; border-top-color: #00a8f3;
        animation: ona-loader-spin .8s linear infinite;
    }
    .ona-loader__text { font-size: .875rem; color: #5b6b82; }
    @keyframes ona-loader-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .ona-loader__spinner { animation-duration: 2.4s; } .ona-loader { transition: none; } }
    @media print { .ona-loader { display: none !important; } }
</style>
<div class="ona-loader" id="ona-loader" role="status" aria-live="polite">
    <img class="ona-loader__logo" src="{{ asset('images/logo.png') }}" alt="">
    <div class="ona-loader__spinner" aria-hidden="true"></div>
    <div class="ona-loader__text">Loading {{ config('app.name') }}…</div>
</div>
<script>
    // Hide once everything has loaded, even if the app's script failed; at most 10 s for a slow asset.
    (function () {
        var slow = setTimeout(function () { hide(); }, 10000);
        var hide = function () { clearTimeout(slow); document.getElementById('ona-loader').classList.add('is-hidden'); };
        if (document.readyState === 'complete') hide(); else window.addEventListener('load', hide);
    })();
</script>
