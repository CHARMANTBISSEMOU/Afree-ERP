(() => {
    const link = document.querySelector('[data-afree-back]');
    if (!link || !document.referrer) return;
    const previous = new URL(document.referrer);
    const authPage = /^\/(?:connexion|deconnexion|inscription|premier-demarrage)(?:\/|$)/;
    if (previous.origin !== location.origin || previous.href === location.href
        || previous.pathname === '/' || authPage.test(previous.pathname)) return;

    link.href = previous.href;
    link.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        // Use browser history when we can prove its previous entry is the page we expect.
        const navigation = window.navigation;
        const priorEntry = navigation?.entries().find((entry) => entry.index === navigation.currentEntry.index - 1);
        if (navigation?.canGoBack && priorEntry?.url === previous.href) {
            event.preventDefault();
            navigation.back().finished.catch(() => location.assign(previous.href));
        }
    });
})();
