document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-toggle-pwd]');
    if (!btn) return;
    const input = btn.previousElementSibling;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    btn.classList.toggle('on', show);
});
