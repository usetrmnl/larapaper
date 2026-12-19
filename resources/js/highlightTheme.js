// Adapted from kauffinger/livewire-chat-kit (MIT License, Copyright 2025 Konstantin Auffinger).
// The theme URLs come from the <link> in partials/head, built with asset() so they keep
// a path prefix (X-Forwarded-Prefix) like the other assets.
export default function loadHighlightTheme(isDark) {
    const link = document.head.querySelector('link[data-highlight-theme]');

    if (!link) {
        return;
    }

    const themeUrl = isDark ? link.dataset.darkHref : link.dataset.lightHref;

    if (themeUrl && link.getAttribute('href') !== themeUrl) {
        link.href = themeUrl;
    }
}
