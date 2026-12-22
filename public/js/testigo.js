// Everything here is an extra: the forms and links also work without JavaScript.

const copy = async (button, text) => {
    const label = button.dataset.label ??= button.textContent;
    await navigator.clipboard.writeText(text);
    button.textContent = button.dataset.done;
    clearTimeout(button.timer);
    button.timer = setTimeout(() => { button.textContent = label; }, 2000);
};

document.querySelectorAll('[data-copy]').forEach((button) => {
    button.addEventListener('click', () => copy(button, button.dataset.copy));
});

document.querySelectorAll('[data-copy-visible]').forEach((button) => {
    button.hidden = false;
    button.addEventListener('click', () => {
        const shown = [...document.querySelectorAll(button.dataset.copyVisible)].find((el) => el.offsetParent !== null);
        copy(button, shown.textContent);
    });
});

// Whoever reads as a developer once will want that tab again.
const audiences = document.querySelectorAll('input[name=audience]');
audiences.forEach((input) => {
    if (input.value === localStorage.getItem('audience')) input.checked = true;
    input.addEventListener('change', () => localStorage.setItem('audience', input.value));
});

// One click, one send. The browser restores the page as it was on Back, so undo it there.
document.querySelectorAll('form[method=post]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.sent) return event.preventDefault();
        form.dataset.sent = '1';
        const button = event.submitter;
        if (!button) return;
        button.setAttribute('aria-busy', 'true');
        if (button.dataset.busy) {
            button.dataset.label = button.textContent;
            button.textContent = button.dataset.busy;
        }
    });
});
addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[data-sent]').forEach((form) => delete form.dataset.sent);
    document.querySelectorAll('[aria-busy]').forEach((button) => {
        button.removeAttribute('aria-busy');
        if (button.dataset.label) button.textContent = button.dataset.label;
    });
});

const editor = document.querySelector('textarea[data-original]');
if (editor) {
    const state = document.getElementById('json-state');
    const restore = document.querySelector('[data-restore]');
    const check = () => {
        let ok = true;
        try { JSON.parse(editor.value); } catch { ok = false; }
        const text = ok ? editor.dataset.ok : editor.dataset.bad;
        if (state.textContent !== text) state.textContent = text;
        state.className = ok ? 'ok' : 'bad';
        restore.hidden = editor.value === editor.dataset.original.replaceAll('\r\n', '\n');
    };
    editor.addEventListener('input', check);
    restore.addEventListener('click', () => {
        editor.value = editor.dataset.original;
        check();
        editor.focus();
    });
    check();
}

document.querySelector('[aria-invalid]')?.focus();

const fresh = document.querySelector('[data-pulse]');
if (fresh) {
    const timer = setInterval(async () => {
        if (document.hidden) return;
        try {
            // The header marks this as a background call, so Laravel doesn't take it for the page to go back to.
            const { latest } = await (await fetch(fresh.dataset.pulse, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
            if (latest > Number(fresh.dataset.latest)) {
                fresh.hidden = false;
                clearInterval(timer);
            }
        } catch { /* The server is away. Try again on the next beat. */ }
    }, 6000);
}

// The AI works in the background. Reload when it is done, unless the person is busy typing.
const wait = document.querySelector('[data-wait]');
if (wait) {
    let typed = false;
    addEventListener('input', () => { typed = true; });
    const timer = setInterval(async () => {
        if (document.hidden) return;
        try {
            const { running, stuck } = await (await fetch(wait.dataset.wait, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
            const hint = document.querySelector('[data-stuck]');
            if (hint) hint.hidden = !stuck;
            if (running) return;
            clearInterval(timer);
            if (!typed) return location.reload();
            document.querySelector('.working').innerHTML = document.querySelector('.agent noscript')?.textContent ?? '';
        } catch { /* Try again on the next beat. */ }
    }, 2000);
}
