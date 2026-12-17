{{--
    Écran de chargement avec le logo, affiché à l'ouverture de l'application (chargement complet).
    Il n'apparaît pas lors des navigations internes (wire:navigate) et disparaît dès que le HTML est prêt (1,5 s max).
    Placé juste après <body> : visible avant même le chargement du CSS/JS principal (styles en ligne).
--}}
<div id="app-loader" aria-hidden="true"
    style="position:fixed;inset:0;z-index:2147483000;display:none;flex-direction:column;align-items:center;justify-content:center;gap:28px;background:#FFFFFF;transition:opacity .35s ease,visibility .35s ease">
    <img src="/icons/logo.png" alt="" width="930" height="300" decoding="sync"
        style="width:min(62vw,280px);height:auto" class="app-loader__logo">
    <div style="width:min(40vw,160px);height:4px;border-radius:9999px;background:#E8EFFF;overflow:hidden">
        <div class="app-loader__bar" style="width:40%;height:100%;border-radius:9999px;background:#1E5EFF"></div>
    </div>
</div>

<style>
    .app-loader__logo { animation: app-loader-in .6s cubic-bezier(.22, 1, .36, 1) both, app-loader-pulse 1.6s ease-in-out .6s infinite; }
    .app-loader__bar { animation: app-loader-bar 1.1s ease-in-out infinite; }
    @keyframes app-loader-in { from { opacity: 0; transform: scale(.92); } to { opacity: 1; transform: none; } }
    @keyframes app-loader-pulse { 50% { transform: scale(1.03); } }
    @keyframes app-loader-bar { from { transform: translateX(-110%); } to { transform: translateX(260%); } }
    @media (prefers-reduced-motion: reduce) {
        .app-loader__logo, .app-loader__bar { animation: none; }
    }
</style>

<script>
    (function () {
        var loader = document.getElementById('app-loader');
        if (!loader) return;

        // Déjà chargé (navigation interne wire:navigate) : on retire l'écran sans l'afficher
        if (window.__enpixLoaded) { loader.remove(); return; }
        window.__enpixLoaded = true;

        loader.style.display = 'flex';

        var hidden = false;
        function hide() {
            if (hidden) return;
            hidden = true;
            loader.style.opacity = '0';
            loader.style.visibility = 'hidden';
            setTimeout(function () { loader.remove(); }, 400);
        }

        // Masqué dès que le document est prêt : on n'attend PAS le chargement de toutes les images
        if (document.readyState !== 'loading') { setTimeout(hide, 80); }
        else { document.addEventListener('DOMContentLoaded', function () { setTimeout(hide, 80); }); }

        // Filet de sécurité : script bloqué ou connexion très lente
        setTimeout(hide, 1500);
    })();
</script>
