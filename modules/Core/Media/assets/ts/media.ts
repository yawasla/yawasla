import '../scss/_media.scss';

const zones = document.querySelectorAll<HTMLElement>('[data-media-drop]');

for (const zone of zones) {
    const input = zone.querySelector<HTMLInputElement>('input[type="file"]');
    const name = zone.querySelector<HTMLElement>('[data-media-drop-name]');
    const form = input?.form;

    if (!input || !name || !form) {
        continue;
    }

    const highlight = (on: boolean) => zone.classList.toggle('is-dragover', on);

    input.addEventListener('dragenter', () => highlight(true));
    input.addEventListener('dragleave', () => highlight(false));
    input.addEventListener('drop', () => highlight(false));
    input.addEventListener('change', () => {
        const file = input.files?.[0];

        if (!file) {
            return;
        }

        input.blur();
        zone.classList.remove('is-invalid');
        zone.classList.add('is-sending');
        zone.setAttribute('aria-busy', 'true');
        name.textContent = (name.dataset.sending ?? '%name%').replace('%name%', file.name);
        name.hidden = false;
        form.requestSubmit();
    });
}

if (zones.length > 0) {
    for (const type of ['dragover', 'drop']) {
        window.addEventListener(type, (event) => {
            if (!(event.target instanceof HTMLInputElement && event.target.type === 'file')) {
                event.preventDefault();
            }
        });
    }
}

const status = document.querySelector<HTMLElement>('[data-copy-status]');

for (const button of document.querySelectorAll<HTMLButtonElement>('[data-copy]')) {
    const field = document.getElementById(button.dataset.copy ?? '');
    const icon = button.querySelector('i');

    if (!(field instanceof HTMLInputElement) || !navigator.clipboard) {
        continue;
    }

    let timer = 0;
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(field.value);
        } catch {
            field.select();
            return;
        }

        window.clearTimeout(timer);
        icon?.classList.replace('ph-copy', 'ph-check');
        button.classList.add('is-copied');

        if (status) {
            status.textContent = status.dataset.copied ?? '';
        }

        timer = window.setTimeout(() => {
            icon?.classList.replace('ph-check', 'ph-copy');
            button.classList.remove('is-copied');

            if (status) {
                status.textContent = '';
            }
        }, 2000);
    });
}
