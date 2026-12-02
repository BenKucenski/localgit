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

    // Dashboard: times in the reader's own time zone, and sorting repositories into folders.
    document.querySelectorAll('time.repo-when[data-ts]').forEach(function (time) {
        var then = new Date(Number(time.getAttribute('data-ts')) * 1000);
        var seconds = Math.max(0, (Date.now() - then.getTime()) / 1000);
        var units = [['year', 31536000], ['month', 2592000], ['day', 86400], ['hour', 3600], ['minute', 60]];
        var text = 'just now';
        for (var i = 0; i < units.length; i++) {
            if (seconds >= units[i][1]) {
                var count = Math.floor(seconds / units[i][1]);
                text = count + ' ' + units[i][0] + (count === 1 ? '' : 's') + ' ago';
                break;
            }
        }
        time.textContent = 'Changed ' + text;
        time.title = then.toLocaleString();
    });

    document.querySelectorAll('select[data-submit-on-change]').forEach(function (select) {
        select.addEventListener('change', function () { select.form.submit(); });
    });

    var dragged = null;
    function dropTarget(event) { return event.target.closest ? event.target.closest('.drop-zone') : null; }
    function clearDropMarks() {
        document.querySelectorAll('.drop-over').forEach(function (zone) { zone.classList.remove('drop-over'); });
    }
    document.addEventListener('dragstart', function (event) {
        var row = event.target.closest ? event.target.closest('.repo-row') : null;
        if (!row) { return; }
        dragged = row;
        row.classList.add('dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', row.getAttribute('data-repo'));
    });
    document.addEventListener('dragend', function () {
        if (dragged) { dragged.classList.remove('dragging'); }
        dragged = null;
        clearDropMarks();
    });
    document.addEventListener('dragover', function (event) {
        var zone = dropTarget(event);
        if (!dragged || !zone) { return; }
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        if (!zone.classList.contains('drop-over')) {
            clearDropMarks();
            zone.classList.add('drop-over');
        }
    });
    document.addEventListener('drop', function (event) {
        var zone = dropTarget(event);
        if (!dragged || !zone) { return; }
        event.preventDefault();
        var repository = dragged.getAttribute('data-repo');
        var folder = zone.getAttribute('data-folder') || '';
        clearDropMarks();
        var tokenField = document.querySelector('input[name="csrf_token"]');
        var body = new URLSearchParams({
            action: 'move', repository: repository, folder: folder, json: '1',
            csrf_token: tokenField ? tokenField.value : ''
        });
        fetch('/dashboard', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': tokenField ? tokenField.value : '' },
            body: body
        }).then(function (response) {
            return response.json().catch(function () { return { ok: false, error: 'The server sent an unexpected answer.' }; });
        }).then(function (answer) {
            if (answer.ok) { window.location.reload(); } else { window.alert(answer.error || 'Could not move the repository.'); }
        }).catch(function () {
            window.alert('Could not reach the server.');
        });
    });
}());
