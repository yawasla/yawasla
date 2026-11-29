import Sortable from 'sortablejs';

const grid = document.querySelector<HTMLElement>('[data-dashboard]');
const form = document.querySelector<HTMLFormElement>('#dashboard-order');

const showError = (message: string, close: string) => {
    let stack = document.querySelector('.flash-stack');

    if (!stack) {
        stack = document.createElement('div');
        stack.className = 'flash-stack';
        document.body.append(stack);
    }

    const toast = document.createElement('div');
    toast.className = 'toast show flash-toast text-bg-danger';
    toast.setAttribute('role', 'alert');
    toast.setAttribute('aria-live', 'assertive');
    toast.setAttribute('aria-atomic', 'true');

    const row = document.createElement('div');
    row.className = 'd-flex align-items-center gap-2';

    const text = document.createElement('div');
    text.className = 'flash-text';
    text.textContent = message;

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn-close btn-close-white flex-shrink-0';
    button.setAttribute('data-bs-dismiss', 'toast');
    button.setAttribute('aria-label', close);

    row.append(text, button);
    toast.append(row);
    stack.append(toast);
};

if (grid && form) {
    for (const handle of grid.querySelectorAll<HTMLElement>('.dashboard-handle')) {
        handle.hidden = false;
    }

    let saved: string[] = [];

    const sortable = Sortable.create(grid, {
        handle: '.dashboard-handle',
        draggable: '.dashboard-item',
        dataIdAttr: 'data-card',
        ghostClass: 'dashboard-ghost',
        animation: 150,
        onStart: () => {
            saved = sortable.toArray();
        },
        onEnd: async (event) => {
            if (event.oldIndex === event.newIndex) {
                return;
            }

            const body = new FormData(form);
            body.set('order', sortable.toArray().join(','));

            try {
                const response = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
                const result: unknown = await response.json();

                if (!response.ok || typeof result !== 'object' || result === null || !('saved' in result) || result.saved !== true) {
                    throw new Error('Not saved');
                }
            } catch {
                sortable.sort(saved, true);
                showError(form.dataset.error ?? '', form.dataset.close ?? '');
            }
        },
    });
}
