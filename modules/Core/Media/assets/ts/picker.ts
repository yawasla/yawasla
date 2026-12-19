import '../scss/_media.scss';
import { Modal } from 'bootstrap';

type Item = { id: number; name: string; thumb: string };
type Result = { items?: Item[]; page?: number; pages?: number; item?: Item; error?: string };

const modal = document.querySelector<HTMLElement>('[data-media-picker]');
const field = document.querySelector<HTMLElement>('[data-media-field]');

if (modal && field) {
    const find = <T extends HTMLElement>(root: HTMLElement, selector: string) => root.querySelector<T>(selector)!;
    const value = find<HTMLInputElement>(field, '[data-media-value]');
    const preview = find(field, '[data-media-preview]');
    const thumb = find<HTMLImageElement>(field, '[data-media-thumb]');
    const name = find(field, '[data-media-name]');
    const remove = find<HTMLButtonElement>(field, '[data-media-remove]');
    const grid = find(modal, '[data-picker-grid]');
    const empty = find(modal, '[data-picker-empty]');
    const error = find(modal, '[data-picker-error]');
    const template = find<HTMLTemplateElement>(modal, '[data-picker-item]');
    const search = find<HTMLFormElement>(modal, '[data-picker-search]');
    const query = find<HTMLInputElement>(search, 'input');
    const pagination = find(modal, '[data-picker-pages]');
    const position = find(modal, '[data-picker-page]');
    const previous = find<HTMLButtonElement>(modal, '[data-picker-previous]');
    const next = find<HTMLButtonElement>(modal, '[data-picker-next]');
    const upload = find<HTMLFormElement>(modal, '[data-picker-upload]');
    const drop = find(modal, '[data-picker-drop]');
    const file = find<HTMLInputElement>(upload, 'input[type="file"]');
    const sending = find(modal, '[data-picker-sending]');
    const url = modal.dataset.url!;
    let page = 1;
    let controller: AbortController | null = null;

    const fail = (message: string) => {
        error.textContent = message;
        error.hidden = message === '';
    };

    const select = (item: Item | null) => {
        value.value = item ? String(item.id) : '';
        thumb.src = item ? item.thumb : 'data:,';
        name.textContent = item ? item.name : '';
        preview.hidden = item === null;
        remove.hidden = item === null;
        field.querySelector('[data-media-unpublished]')?.remove();
    };

    const choose = (item: Item) => {
        select(item);
        Modal.getOrCreateInstance(modal).hide();
    };

    const card = (item: Item) => {
        const node = template.content.cloneNode(true) as DocumentFragment;
        node.querySelector('img')!.src = item.thumb;
        node.querySelector('span')!.textContent = item.name;
        node.querySelector('button')!.addEventListener('click', () => choose(item));

        return node;
    };

    const load = async (target: number) => {
        controller?.abort();
        const current = new AbortController();
        controller = current;
        fail('');

        try {
            const params = new URLSearchParams({ q: query.value.trim(), page: String(target) });
            const response = await fetch(`${url}?${params}`, { headers: { Accept: 'application/json' }, signal: current.signal });
            const result = (await response.json()) as Result;

            if (!response.ok || !result.items) {
                throw new Error('Invalid response');
            }

            page = result.page ?? 1;
            const pages = result.pages ?? 1;
            grid.replaceChildren(...result.items.map(card));
            empty.hidden = result.items.length > 0;
            pagination.hidden = pages < 2;
            previous.disabled = page <= 1;
            next.disabled = page >= pages;
            position.textContent = (position.dataset.pickerPage ?? '').replace('%page%', String(page)).replace('%pages%', String(pages));
        } catch {
            if (!current.signal.aborted) {
                fail(modal.dataset.failed ?? '');
            }
        }
    };

    const send = async () => {
        const chosen = file.files?.[0];

        if (!chosen) {
            return;
        }

        const body = new FormData(upload);
        fail('');
        sending.textContent = (sending.dataset.pickerSending ?? '%name%').replace('%name%', chosen.name);
        sending.hidden = false;
        drop.classList.add('is-sending');
        file.disabled = true;

        try {
            const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body });
            const result = (await response.json()) as Result;

            if (result.item) {
                choose(result.item);
            } else {
                fail(result.error ?? modal.dataset.failed ?? '');
            }
        } catch {
            fail(modal.dataset.failed ?? '');
        } finally {
            sending.hidden = true;
            drop.classList.remove('is-sending');
            file.disabled = false;
            upload.reset();
        }
    };

    modal.addEventListener('show.bs.modal', () => {
        query.value = '';
        load(1);
    });
    remove.addEventListener('click', () => select(null));
    previous.addEventListener('click', () => load(page - 1));
    next.addEventListener('click', () => load(page + 1));
    search.addEventListener('submit', (event) => {
        event.preventDefault();
        load(1);
    });
    upload.addEventListener('submit', (event) => event.preventDefault());
    file.addEventListener('change', send);
    file.addEventListener('dragenter', () => drop.classList.add('is-dragover'));
    file.addEventListener('dragleave', () => drop.classList.remove('is-dragover'));
    file.addEventListener('drop', () => drop.classList.remove('is-dragover'));

    for (const type of ['dragover', 'drop']) {
        modal.addEventListener(type, (event) => {
            if (event.target !== file) {
                event.preventDefault();
            }
        });
    }
}
