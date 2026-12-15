(() => {
    'use strict';
    const box = document.getElementById('woocommerce-order-notes');
    if (!box) return;

    const live = document.createElement('span');
    live.className = 'screen-reader-text';
    live.setAttribute('role', 'status');
    box.append(live);

    const messages = {
        ready: 'Скопировать значение',
        copied: 'Скопировано',
        failed: 'Копирование недоступно. Значение выделено для ручного копирования.'
    };
    const labels = /(?:Трек-номер|Адрес самовывоза|Часы самовывоза):\s*$/u;

    function icon(kind, paths) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        svg.classList.add('exje-note-' + kind);
        for (const shape of paths) {
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', shape);
            svg.append(path);
        }
        return svg;
    }

    function decorateNotes() {
        for (const note of box.querySelectorAll('.order_notes .note_content')) {
            const ownNote = note.querySelector('.exje-mail-note-template')
                || note.textContent.trimStart().startsWith('Ручное письмо EXJE: ');
            if (note.closest('.customer-note') || !ownNote) continue;
            for (const value of note.querySelectorAll('strong')) {
                const before = value.previousSibling;
                if (value.closest('button') || !before || before.nodeType !== Node.TEXT_NODE
                    || !labels.test(before.textContent) || !value.textContent.trim()) continue;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'exje-note-copy';
                button.title = messages.ready;
                button.setAttribute('aria-label', messages.ready + ': ' + value.textContent.trim());
                value.before(button);
                button.append(value,
                    icon('copy-icon', ['M8 7V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2',
                        'M5 8h10a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2z']),
                    icon('check-icon', ['m5 12 4 4L19 6'])
                );

                let reset;
                let busy = false;
                button.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    clearTimeout(reset);
                    delete button.dataset.copied;
                    live.textContent = '';
                    try {
                        await navigator.clipboard.writeText(value.textContent.trim());
                        button.dataset.copied = 'true';
                        button.title = live.textContent = messages.copied;
                    } catch {
                        const selection = window.getSelection();
                        if (selection) {
                            const range = document.createRange();
                            range.selectNodeContents(value);
                            selection.removeAllRanges();
                            selection.addRange(range);
                        }
                        button.title = live.textContent = messages.failed;
                    } finally {
                        busy = false;
                        reset = setTimeout(() => {
                            delete button.dataset.copied;
                            button.title = messages.ready;
                        }, 1800);
                    }
                });
            }
        }
    }

    decorateNotes();
    new MutationObserver(records => {
        if (records.some(record => Array.from(record.addedNodes).some(node => node.nodeType === Node.ELEMENT_NODE))) {
            decorateNotes();
        }
    }).observe(box, {childList: true, subtree: true});
})();
