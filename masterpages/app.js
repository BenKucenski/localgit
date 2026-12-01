/* Small behaviours for every page. Nothing here is needed to read or use a page. */
(function () {
    'use strict';

    // Show / hide what's typed into a password box. The buttons start hidden, so without
    // JavaScript there's no button that does nothing.
    document.querySelectorAll('.toggle-password').forEach(function (button) { button.hidden = false; });

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.toggle-password');
        if (!button) {
            return;
        }
        var input = document.getElementById(button.getAttribute('data-target'));
        if (!input) {
            return;
        }
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', show ? 'true' : 'false');
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.title = show ? 'Hide password' : 'Show password';
        input.focus();
    });

    // Never leave a password showing in a page the browser may keep to come back to.
    function hideAllPasswords() {
        document.querySelectorAll('.toggle-password[aria-pressed="true"]').forEach(function (button) { button.click(); });
    }
    window.addEventListener('pagehide', hideAllPasswords);
    document.addEventListener('submit', hideAllPasswords);

    // The side menu: a narrow icon strip on wide screens, a drawer on narrow ones.
    var toggle = document.getElementById('sidebarToggle');
    if (toggle) {
        toggle.addEventListener('click', function () {
            if (window.matchMedia('(min-width: 992px)').matches) {
                // on <html>, where _head.php puts the remembered state before the page paints
                var collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
                try { localStorage.setItem('sidebar', collapsed ? 'collapsed' : 'open'); } catch (e) { /* private window */ }
            } else {
                document.body.classList.toggle('sidebar-open');
            }
        });
        var shade = document.getElementById('sidebarShade');
        if (shade) {
            shade.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });
        }
    }

    // The account menu closes when you click elsewhere or press Escape.
    document.addEventListener('click', function (event) {
        document.querySelectorAll('details.app-menu[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) { menu.removeAttribute('open'); }
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('details.app-menu[open]').forEach(function (menu) { menu.removeAttribute('open'); });
        }
    });
}());
/* The contribution calendar starts at its most recent weeks, with older ones scrolled off to the left */
(function () {
    'use strict';
    document.querySelectorAll('.contrib-scroll').forEach(function (box) { box.scrollLeft = box.scrollWidth; });
}());
