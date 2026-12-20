// Shared password visibility control for portal tools. Bootstrap Icons (MIT).
(() => {
    const enhanced = new WeakSet();
    const controls = new WeakMap();
    const english = document.documentElement.lang.startsWith('en');
    const show = english ? 'Show password' : 'Passwort anzeigen';
    const hide = english ? 'Hide password' : 'Passwort verbergen';
    const paths = {
        show: '<path d="M10.5 8a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0"/><path d="M0 8s3-5.5 8-5.5S16 8 16 8s-3 5.5-8 5.5S0 8 0 8m8 3.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7"/>',
        hide: '<path d="m10.79 12.912-1.614-1.615a3.5 3.5 0 0 1-4.474-4.474L2.64 4.762C.939 6.28 0 8 0 8s3 5.5 8 5.5a7 7 0 0 0 2.79-.588M5.21 3.088A7 7 0 0 1 8 2.5C13 2.5 16 8 16 8s-.939 1.721-2.639 3.238l-2.062-2.062a3.5 3.5 0 0 0-4.474-4.474z"/><path d="M5.525 7.646a2.5 2.5 0 0 0 2.829 2.829zm4.95.708a2.5 2.5 0 0 0-2.829-2.829z"/><path d="M13.646 14.354a.5.5 0 0 0 .708-.708l-12-12a.5.5 0 0 0-.708.708z"/>'
    };
    function update(input, button, visible) {
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', visible ? hide : show);
        button.title = visible ? hide : show;
        button.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">' + paths[visible ? 'hide' : 'show'] + '</svg>';
    }
    function init() {
        document.querySelectorAll('input[type="password"]').forEach(input => {
            if (enhanced.has(input)) return;
            enhanced.add(input);
            input.dataset.passwordField = '';
            const wrapper = document.createElement('span');
            wrapper.className = 'portal-password-field';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'portal-password-toggle';
            button.disabled = input.disabled;
            input.before(wrapper);
            wrapper.append(input, button);
            controls.set(input, button);
            update(input, button, false);
            button.addEventListener('click', event => {
                event.preventDefault();
                update(input, button, input.type === 'password');
            });
        });
    }
    function conceal(root) {
        root.querySelectorAll('input[data-password-field]').forEach(input => {
            const button = controls.get(input);
            if (button) update(input, button, false);
        });
    }
    function start() {
        const style = document.createElement('style');
        style.textContent = '.portal-password-field{display:block;position:relative;width:100%}.portal-password-field>input.form-control{padding-right:3rem}.portal-password-toggle{position:absolute;right:1px;top:1px;display:flex;align-items:center;justify-content:center;width:2.75rem;height:calc(100% - 2px);max-height:3rem;border:0;border-radius:var(--bs-border-radius,.375rem);background:transparent;color:var(--bs-secondary-color,#6c757d);cursor:pointer}.portal-password-toggle:hover{color:var(--bs-body-color,#212529);background:rgba(127,127,127,.1)}.portal-password-toggle:focus-visible{outline:2px solid currentColor;outline-offset:-3px}.portal-password-toggle:disabled{opacity:.5;cursor:default}';
        document.head.append(style);
        init();
        new MutationObserver(init).observe(document.body, {childList:true, subtree:true});
        document.addEventListener('submit', event => conceal(event.target), true);
        document.addEventListener('reset', event => conceal(event.target), true);
        window.addEventListener('pagehide', () => conceal(document));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
    else start();
})();
