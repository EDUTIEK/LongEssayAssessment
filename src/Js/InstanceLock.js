/**
 * Prevent opening the writer or corrector web app in multiple browser windows/tabs
 * using the Web Locks API.
 */
export default class InstanceLock {

    /**
     * Check whether a Web Lock is currently held by another browser window/tab.
     * Resolves to true if available (no other instance open), false if locked.
     *
     * @param {string} lockName
     * @returns {Promise<boolean>}
     */
    isLockAvailable(lockName) {
        if (!navigator.locks) {
            return Promise.resolve(true);
        }

        return new Promise((resolve) => {
            navigator.locks.request(lockName, { ifAvailable: true }, (lock) => {
                resolve(Boolean(lock));
            });
        });
    }

    /**
     * Display an ILIAS failure alert message on the current page.
     *
     * @param {string} message
     * @returns {void}
     */
    showErrorMessage(message) {
        const existing = document.querySelectorAll('[data-xlas-lock-alert="1"]');
        existing.forEach((el) => el.remove());

        const alertEl = document.createElement('div');
        alertEl.className = 'alert alert-danger';
        alertEl.setAttribute('role', 'alert');
        alertEl.setAttribute('data-xlas-lock-alert', '1');
        alertEl.textContent = message;

        const container = document.getElementById('ilContentContainer')
            || document.querySelector('main .il-layout-page-content')
            || document.querySelector('main')
            || document.body;

        container.insertBefore(alertEl, container.firstChild);
        alertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    /**
     * Guard a specific button or link element by its DOM id.
     *
     * @param {string} id
     * @param {string} lockName
     * @param {string} message
     * @returns {void}
     */
    guardElement(id, lockName, message) {
        const el = document.getElementById(id);
        if (!el) {
            return;
        }

        el.addEventListener('click', (event) => {
            if (el.dataset.xlasLockBypass === '1') {
                delete el.dataset.xlasLockBypass;
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            this.isLockAvailable(lockName).then((available) => {
                if (!available) {
                    this.showErrorMessage(message);
                    return;
                }
                el.dataset.xlasLockBypass = '1';
                el.click();
            });
        }, true);
    }

    /**
     * Navigate to a URL only if the Web Lock is not held by another window/tab.
     * Intended for use in link actions (e.g. table links).
     *
     * @param {string} lockName
     * @param {string} url
     * @param {string} message
     * @returns {void}
     */
    openUrl(lockName, url, message) {
        this.isLockAvailable(lockName).then((available) => {
            if (!available) {
                this.showErrorMessage(message);
                return;
            }
            window.location.href = url;
        });
    }
}
