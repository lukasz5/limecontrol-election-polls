/* SPDX-License-Identifier: GPL-2.0-or-later */
(() => {
    'use strict';
    const input = document.getElementById('ep-field-link');
    const tools = document.getElementById('ep-field-share-tools');
    if (!input || !tools) return;

    const status = document.getElementById('ep-field-share-status');
    const copy = document.getElementById('ep-field-copy');
    const share = document.getElementById('ep-field-native-share');
    const payload = {title: 'Trasa zespołu', url: input.value};

    function selectLink() {
        input.focus();
        input.select();
        input.setSelectionRange(0, input.value.length);
        status.textContent = 'Link zaznaczony. Użyj polecenia Kopiuj na swoim urządzeniu.';
    }

    copy.addEventListener('click', async () => {
        if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
            selectLink();
            return;
        }
        try {
            await navigator.clipboard.writeText(input.value);
            status.textContent = 'Skopiowano link.';
        } catch {
            selectLink();
        }
    });
    if (typeof navigator.share === 'function' && (!navigator.canShare || navigator.canShare(payload))) {
        share.hidden = false;
        share.addEventListener('click', async () => {
            try {
                await navigator.share(payload);
            } catch (error) {
                if (error.name !== 'AbortError') selectLink();
            }
        });
    }
    tools.hidden = false;
})();
