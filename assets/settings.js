(() => {
    'use strict';
    const button = document.getElementById('exje-placeholder-insert');
    if (!button) return;
    const select = document.getElementById('exje-placeholder-choice');
    const subject = document.getElementById('exje-template-subject');
    const body = document.getElementById('exje-template-body');
    let target = body;
    for (const field of [subject, body]) {
        field.addEventListener('focus', () => { target = field; });
    }
    button.addEventListener('click', () => {
        target.setRangeText(select.value, target.selectionStart, target.selectionEnd, 'end');
        target.focus();
    });
})();
