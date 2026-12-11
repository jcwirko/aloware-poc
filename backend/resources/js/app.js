if (document.querySelector('#voice-demo')) {
    import('./voice.js').catch(() => {
        const error = document.querySelector('#voice-error');
        error.textContent = 'Could not load the voice client. Refresh the page and try again.';
        error.hidden = false;
    });
}
