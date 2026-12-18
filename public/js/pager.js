/**
 * Paging for lists that are filtered and sorted in the browser.
 *
 * The list passes its filtered and sorted rows to {@link Pager#slice}; the pager returns the rows of the current page
 * and draws the navigation («Zurück», «Seite x von y», «Weiter») below the table.
 */

/** Page sizes offered to the user. */
const PAGE_SIZES = [10, 25, 50, 100];

/** Page size that is used first. */
const DEFAULT_SIZE = 10;

export class Pager {
    /** @type {number} Current page, starting at 1. */
    page = 1;

    /** @type {number} Rows per page. */
    pageSize;

    /** @type {Array<number>} Page sizes offered. */
    sizes;

    /** @type {HTMLElement} The navigation element. */
    nav;

    /**
     * @param {HTMLElement} after Element after which the navigation is placed (the table).
     * @param {() => void} onChange Called when the user changes the page or the page size.
     * @param {string} label Name of the list for screen readers, e.g. `Personen`.
     * @param {Array<number>} [sizes] Page sizes offered, ascending; 10 is the default when offered, else the first.
     */
    constructor(after, onChange, label, sizes = PAGE_SIZES) {
        this.onChange = onChange;
        this.sizes = sizes;
        this.pageSize = sizes.includes(DEFAULT_SIZE) ? DEFAULT_SIZE : sizes[0];
        this.nav = document.createElement('nav');
        this.nav.className = 'pager';
        this.nav.setAttribute('aria-label', `Seiten der Liste ${label}`);
        this.nav.hidden = true;
        after.insertAdjacentElement('afterend', this.nav);
        this.nav.addEventListener('click', (event) => {
            const button = event.target.closest('[data-page]');
            if (button !== null && !button.disabled) {
                this.page += Number(button.dataset.page);
                this.onChange();
            }
        });
        this.nav.addEventListener('change', (event) => {
            if (event.target.matches('[data-page-size]')) {
                this.pageSize = Number(event.target.value);
                this.page = 1;
                this.onChange();
            }
        });
    }

    /**
     * Goes back to the first page (after a filter or sort change).
     */
    reset() {
        this.page = 1;
    }

    /**
     * Returns the rows of the current page and updates the navigation.
     *
     * @template T
     * @param {Array<T>} rows All rows (filtered and sorted).
     * @returns {Array<T>} The rows of the current page.
     */
    slice(rows) {
        const pages = Math.max(1, Math.ceil(rows.length / this.pageSize));
        this.page = Math.min(Math.max(this.page, 1), pages);
        const start = (this.page - 1) * this.pageSize;
        this.draw(pages, rows.length);

        return rows.slice(start, start + this.pageSize);
    }

    /**
     * Draws the navigation; it is hidden as long as everything fits on one page of the smallest size.
     *
     * @param {number} pages Number of pages.
     * @param {number} total Number of rows.
     */
    draw(pages, total) {
        const focused = this.nav.contains(document.activeElement) ? document.activeElement.dataset.page : undefined;
        this.nav.hidden = total <= this.sizes[0];
        this.nav.innerHTML = `
            <button type="button" class="button button--small" data-page="-1"${this.page <= 1 ? ' disabled' : ''}>‹ Zurück</button>
            <span class="pager__info" aria-live="polite">Seite ${this.page} von ${pages}</span>
            <button type="button" class="button button--small" data-page="1"${this.page >= pages ? ' disabled' : ''}>Weiter ›</button>
            <label class="pager__size">pro Seite
                <select data-page-size>${this.sizes.map((size) => `<option value="${size}"${size === this.pageSize ? ' selected' : ''}>${size}</option>`).join('')}</select>
            </label>`;
        if (focused !== undefined) {
            this.nav.querySelector(`[data-page="${focused}"]:not([disabled])`)?.focus();
        }
    }
}
