(() => {
    'use strict';
    const root = document.getElementById('exje-order-mail');
    const toggle = document.getElementById('exje-order-mail-toggle');
    if (!root || !toggle) return;
    const q = key => root.querySelector('[data-exje-' + key + ']');
    const select = q('template');
    const fields = q('fields');
    const subject = q('subject');
    const body = q('body');
    const recipient = q('to');
    const message = q('message');
    const preview = q('preview');
    const send = q('send');
    const status = q('status');
    const templates = JSON.parse(root.dataset.templates);
    let version = 0;
    let token = '';
    let busy = false;

    toggle.addEventListener('click', () => {
        const opening = root.hidden;
        root.hidden = !opening;
        toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
        toggle.textContent = opening ? 'Свернуть письмо' : 'Написать покупателю';
    });
    toggle.disabled = false;

    function clearDraft() {
        version++;
        token = '';
        message.hidden = true;
        preview.disabled = !select.value;
        send.disabled = true;
        status.textContent = '';
        recipient.textContent = '';
        subject.value = '';
        body.value = '';
    }

    select.addEventListener('change', () => {
        clearDraft();
        fields.replaceChildren();
        const item = templates[select.value];
        if (!item) return;
        for (const [key, title] of Object.entries(item.fields)) {
            const row = document.createElement('p');
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'text';
            input.dataset.field = key;
            input.autocomplete = 'off';
            if (key === 'tracking_number') input.value = item.track;
            label.append(title + ' ', input);
            row.append(label);
            fields.append(row);
        }
    });
    fields.addEventListener('input', clearDraft);
    root.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) event.preventDefault();
    });

    async function request(kind, extra) {
        const params = new URLSearchParams({
            action: 'exje_order_mail_' + kind,
            nonce: root.dataset.nonce,
            order_id: root.dataset.order
        });
        for (const [key, value] of Object.entries(extra)) params.set(key, value);
        const result = await fetch(root.dataset.url, {method: 'POST', credentials: 'same-origin', body: params});
        let data;
        try {
            data = await result.json();
        } catch {
            throw new Error('WordPress не ответил. Обновите страницу или проверьте заметки заказа.');
        }
        if (!result.ok || !data.success) {
            throw new Error(typeof data.data === 'string' ? data.data : 'Запрос не выполнен.');
        }
        return data.data;
    }

    preview.addEventListener('click', async () => {
        clearDraft();
        const requestVersion = version;
        const values = {template: select.value};
        fields.querySelectorAll('input[data-field]').forEach(input => {
            values['fields[' + input.dataset.field + ']'] = input.value;
        });
        preview.disabled = true;
        status.textContent = 'Готовлю предпросмотр…';
        try {
            const data = await request('preview', values);
            if (requestVersion !== version) return;
            token = data.token;
            recipient.textContent = data.recipient;
            subject.value = data.subject;
            body.value = data.body;
            message.hidden = false;
            send.disabled = root.dataset.sending !== '1';
            status.textContent = 'Проверьте получателя, тему и текст. Письмо ещё не отправлено.';
        } catch (e) {
            if (requestVersion === version) status.textContent = e.message;
        } finally {
            if (requestVersion === version) preview.disabled = !select.value;
        }
    });

    send.addEventListener('click', async () => {
        if (busy || !token || !window.confirm('Отправить это письмо на ' + recipient.textContent + '?')) return;
        busy = true;
        const values = {token, subject: subject.value, body: body.value};
        token = '';
        send.disabled = true;
        preview.disabled = true;
        select.disabled = true;
        fields.querySelectorAll('input').forEach(input => { input.disabled = true; });
        subject.readOnly = true;
        body.readOnly = true;
        status.textContent = 'Отправка…';
        try {
            status.textContent = await request('send', values);
        } catch (e) {
            status.textContent = e.message + ' Если результат неизвестен, перед повтором проверьте заметки заказа.';
        } finally {
            preview.disabled = !select.value;
            select.disabled = false;
            fields.querySelectorAll('input').forEach(input => { input.disabled = false; });
            subject.readOnly = false;
            body.readOnly = false;
            busy = false;
        }
    });
})();
