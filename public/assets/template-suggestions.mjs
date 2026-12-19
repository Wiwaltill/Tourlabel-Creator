import { findTemplates } from './template-search.mjs';

// Keep focus in the text field. Typing alone never commits a suggestion.
export function enableSuggestions(list, getSuggestions, onChange, { category = false } = {}) {
    const selector = category ? '[name="category"]:enabled' : '[data-description]:enabled';
    let field, menu, matches, selected;

    function close() {
        if (!field) return;
        field.setAttribute('aria-expanded', 'false');
        field.removeAttribute('aria-activedescendant');
        menu.hidden = true;
        menu.replaceChildren();
        field = menu = null;
    }

    function choose(index) {
        const item = matches[index];
        const quantity = field.closest('.position-grid')?.querySelector('[data-quantity][data-use-default]');
        if (quantity && item.quantity != null) quantity.value = item.quantity;
        field.value = item.description;
        field.setCustomValidity('');
        field.focus({ preventScroll: true });
        close();
        onChange();
    }

    function show(input, query = input.value) {
        close();
        matches = findTemplates(getSuggestions(), query).slice(0, 50);
        if (!matches.length) return;
        field = input;
        menu = field.nextElementSibling;
        selected = -1;
        const useDefault = field.closest('.position-grid')?.querySelector('[data-use-default]');
        for (const [index, item] of matches.entries()) {
            const option = document.createElement('div');
            option.id = menu.id + '-' + index;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.className = 'dropdown-item';
            const template = item.quantity != null;
            option.title = category ? 'Gespeicherte Kategorie' : template ? 'Vorlage' : 'Aus gespeicherten Cases';
            option.setAttribute('aria-description', option.title);
            const icon = document.createElement('i');
            icon.className = category ? 'bi bi-tag' : template ? 'bi bi-bookmark-star' : 'bi bi-box-seam';
            icon.setAttribute('aria-hidden', 'true');
            option.append(icon, (template && useDefault ? item.quantity + '× ' : '') + item.description);
            option.addEventListener('click', () => choose(index));
            menu.append(option);
        }
        menu.hidden = false;
        menu.scrollTop = 0;
        const bounds = field.getBoundingClientRect();
        const viewport = window.visualViewport;
        const below = (viewport?.height ?? window.innerHeight) + (viewport?.offsetTop ?? 0) - bounds.bottom;
        const above = bounds.top - (viewport?.offsetTop ?? 0) - 64;
        menu.classList.toggle('above', below < menu.offsetHeight + 4 && above > below);
        field.setAttribute('aria-expanded', 'true');
    }

    if (category) {
        // Show alternatives even when the case already has a category.
        const open = ({ target }) => {
            if (target !== field && target.matches(selector)) show(target, '');
        };
        list.addEventListener('focusin', open);
        list.addEventListener('click', open);
    }

    list.addEventListener('input', event => {
        const input = event.target;
        if (!input.matches(selector)) return;
        if (event.isComposing || (!category && !input.value.trim())) close();
        else show(input);
    });

    list.addEventListener('keydown', event => {
        const input = event.target;
        if (event.isComposing || !input.matches(selector)) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (input !== field) show(input);
            if (!field) return;
            event.preventDefault();
            const down = event.key === 'ArrowDown';
            if (selected !== -1) {
                menu.children[selected].classList.remove('active');
                menu.children[selected].setAttribute('aria-selected', 'false');
            }
            if (selected === -1) selected = down ? 0 : matches.length - 1;
            else selected = (selected + (down ? 1 : -1) + matches.length) % matches.length;
            const active = menu.children[selected];
            active.classList.add('active');
            active.setAttribute('aria-selected', 'true');
            field.setAttribute('aria-activedescendant', active.id);
            active.scrollIntoView({ block: 'nearest' });
        } else if (input === field && event.key === 'Enter' && selected !== -1) {
            event.preventDefault();
            choose(selected);
        } else if (input === field && (event.key === 'Escape' || (category && event.key === 'Enter'))) {
            event.preventDefault();
            close();
        }
    });

    list.addEventListener('focusout', event => {
        if (event.target === field) close();
    });
    list.addEventListener('pointerdown', event => {
        if (menu?.contains(event.target)) event.preventDefault();
        else if (event.target !== field) close();
    });
}
