import 'bootstrap';

document.querySelector('[data-sidebar-toggle]')?.addEventListener('click', () => {
    document.querySelector('[data-sidebar]')?.classList.toggle('show');
});

document.querySelectorAll('[data-copy-value]').forEach((button) => {
    button.addEventListener('click', async () => {
        const target = document.getElementById(button.dataset.copyValue);
        if (target) await navigator.clipboard.writeText(target.value);
        button.textContent = 'Copied';
    });
});
