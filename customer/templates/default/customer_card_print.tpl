<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{gettext('Customer card')}</title>
    <link rel="stylesheet" href="templates/{$SKIN_NAME|escape:'html'}/css/signup-card.css">
</head>
<body{if !$auto_print} class="signup-card-embedded"{/if}>
    <main class="signup_main card-preview">
        <button type="button" class="signup-print" title="{gettext('Print customer card')|escape:'html'}" onclick="window.print()">
            <img src="templates/{$SKIN_NAME|escape:'html'}/images/printer.png" width="16" height="16" alt="{gettext('Print customer card')|escape:'html'}">
        </button>
        {include file='customer_card.tpl'}
    </main>
    {if $auto_print}
    <script>
        window.addEventListener('afterprint', function () {
            window.parent.postMessage({ action: 'closeAlert' }, window.location.origin);
        });
        window.addEventListener('load', function () { window.print(); });
    </script>
    {else}
    <script>
        window.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.key === 'Esc') {
                event.preventDefault();
                window.parent.postMessage({ action: 'closeAlert' }, window.location.origin);
            }
        });
        new ResizeObserver(function () {
            var height = Math.ceil(document.documentElement.getBoundingClientRect().height);
            window.parent.postMessage({ action: 'customerCardHeight', height: height }, window.location.origin);
        }).observe(document.body);
    </script>
    {/if}
</body>
</html>
