import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import jewelleryPos, { inr } from '../../app/Modules/Billing/resources/js/pos.js';
import { calculateOldGold } from '../../app/Modules/Billing/resources/js/price-calculator.js';

window.Alpine = Alpine;
window.Chart = Chart;

Alpine.data('jewelleryPos', jewelleryPos);

// Page shell: the sidebar is a drawer below the lg breakpoint (1024px).
// inert is set imperatively so focus can move in the same tick as open/close.
Alpine.data('appShell', () => {
    const desktopQuery = window.matchMedia('(min-width: 1024px)');
    return {
        navOpen: false,
        init() {
            this.applyInert();
            desktopQuery.addEventListener('change', () => {
                this.navOpen = false;
                this.applyInert();
            });
        },
        applyInert() {
            const drawer = !desktopQuery.matches;
            this.$refs.nav.inert = drawer && !this.navOpen;
            this.$refs.main.inert = drawer && this.navOpen;
        },
        openNav() {
            this.navOpen = true;
            this.applyInert();
            this.$refs.navClose.focus();
        },
        closeNav() {
            if (!this.navOpen) return;
            this.navOpen = false;
            this.applyInert();
            this.$refs.navToggle.focus();
        },
    };
});

// Old gold preview uses the same rules as JewelleryPriceCalculator::calculateOldGold.
Alpine.data('oldGoldValuation', (rate) => ({
    gross: 10,
    stone: 0,
    purityPct: 91.6,
    rate,
    deduction: 2,
    meltingLoss: 1,
    inr,
    get result() {
        return calculateOldGold({
            gross_weight: this.gross,
            stone_weight: this.stone,
            purity_pct: this.purityPct,
            deduction_pct: this.deduction,
            melting_loss_pct: this.meltingLoss,
            applied_rate: this.rate,
        });
    },
}));

// Behaviour is attached through data attributes instead of inline on* handlers:
// Blade escaping is undone inside on* attributes, so user data there would execute.

// Capture phase so a cancelled confirm stops the submit before Alpine @submit handlers run.
document.addEventListener('submit', (event) => {
    const form = event.target;
    // {amount} shows the typed figure, so a stray extra zero is caught before money moves.
    const message = form.dataset.confirm?.replace('{amount}', () => inr(form.elements.amount?.value));
    if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

// Double-submit guard. Deferred so the submitter is still enabled while the browser
// builds the form data.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    const form = event.target;
    if (form.getAttribute('aria-busy') === 'true') {
        event.preventDefault();
        return;
    }
    form.setAttribute('aria-busy', 'true');
    setTimeout(() => {
        form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]')
            .forEach((button) => { button.disabled = true; });
    });
});

// Pages restored from the back/forward cache keep the disabled state; undo it.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[aria-busy="true"]').forEach((form) => {
        form.removeAttribute('aria-busy');
        form.querySelectorAll('button, input[type="submit"]').forEach((button) => { button.disabled = false; });
    });
});

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-print]')) window.print();
});

document.addEventListener('change', (event) => {
    if (event.target.matches('[data-autosubmit]')) event.target.form?.requestSubmit();
});

Alpine.start();
