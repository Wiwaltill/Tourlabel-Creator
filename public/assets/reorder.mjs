// Delegate to the list so replacing its rows never requires rebinding events.
export function enableReorder(container, onReorder) {
    let drag;

    function grip(target) {
        const handle = target.closest('button[data-move]:enabled');
        if (!handle || !container.contains(handle)) return;
        let row = handle;
        while (row.parentElement !== container) row = row.parentElement;
        return { row, handle };
    }

    container.addEventListener('keydown', event => {
        if (drag || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        const item = grip(event.target);
        if (!item) return;
        event.preventDefault();
        const { row, handle } = item;
        const up = event.key === 'ArrowUp';
        const neighbor = up ? row.previousElementSibling : row.nextElementSibling;
        if (!neighbor) return;
        container.insertBefore(row, up ? neighbor : neighbor.nextElementSibling);
        handle.focus();
        onReorder(row);
    });

    function finish(commit) {
        if (!drag) return;
        const { row, handle, next, id, frame } = drag;
        drag = null;
        cancelAnimationFrame(frame);
        document.removeEventListener('keydown', escape);
        window.removeEventListener('blur', cancel);
        if (container.hasPointerCapture(id)) container.releasePointerCapture(id);
        container.classList.remove('is-reordering');
        row.classList.remove('is-moving');
        row.style.removeProperty('transform');
        if (row.parentElement !== container || (next && next.parentElement !== container)) return;
        const changed = row.nextElementSibling !== next;
        const accept = commit && handle.matches(':enabled');
        if (!accept && changed) container.insertBefore(row, next);
        handle.focus({ preventScroll: true });
        if (accept && changed) onReorder(row);
    }

    function cancel() { finish(false); }
    function escape(event) {
        if (event.key === 'Escape') cancel();
    }

    function position() {
        const { row, handle, y, offset, height } = drag;
        if (row.parentElement !== container || handle.matches(':disabled')) return cancel();
        const center = y - offset + height / 2;
        // Cross into the adjacent row before swapping. The gap between the
        // thresholds prevents jitter when the pointer rests near a boundary.
        let before = null;
        let above = true;
        for (const other of container.children) {
            if (other === row) {
                above = false;
                continue;
            }
            const box = other.getBoundingClientRect();
            if (center < box.top + box.height * (above ? .75 : .25)) {
                before = other;
                break;
            }
        }
        if (before !== row.nextElementSibling) container.insertBefore(row, before);
        const bounds = container.getBoundingClientRect();
        const top = Math.max(bounds.top, Math.min(y - offset, bounds.bottom - height));
        row.style.removeProperty('transform');
        row.style.transform = 'translateY(' + (top - row.getBoundingClientRect().top) + 'px)';

        // A touch on the handle can't scroll the page natively during a drag.
        const step = y < 64 ? -10 : y > window.innerHeight - 48 ? 10 : 0;
        if (step && (step < 0 ? bounds.top < 0 : bounds.bottom > window.innerHeight)) {
            const previous = window.scrollY;
            window.scrollBy({ top: step, behavior: 'instant' });
            if (window.scrollY !== previous) drag.frame = requestAnimationFrame(position);
        }
    }

    container.addEventListener('pointerdown', event => {
        if (drag || !event.isPrimary || event.button !== 0 || container.childElementCount < 2) return;
        const item = grip(event.target);
        if (!item) return;
        event.preventDefault();
        // Capture on the stable parent. Moving the handle itself loses capture.
        container.setPointerCapture(event.pointerId);
        const box = item.row.getBoundingClientRect();
        drag = {
            ...item, id: event.pointerId, next: item.row.nextElementSibling,
            offset: event.clientY - box.top, height: box.height, start: event.clientY,
        };
        document.addEventListener('keydown', escape);
        window.addEventListener('blur', cancel);
    });

    container.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.id) return;
        if (drag.y === undefined && Math.abs(event.clientY - drag.start) < 4) return;
        drag.y = event.clientY;
        container.classList.add('is-reordering');
        drag.row.classList.add('is-moving');
        cancelAnimationFrame(drag.frame);
        position();
    });
    container.addEventListener('pointerup', event => {
        if (event.pointerId === drag?.id) finish(true);
    });
    for (const type of ['pointercancel', 'lostpointercapture']) {
        container.addEventListener(type, event => {
            if (event.pointerId === drag?.id && (type === 'pointercancel' || event.target === container)) cancel();
        });
    }
}
