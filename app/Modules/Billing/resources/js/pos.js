import { calculateInvoice, calculateItem } from './price-calculator.js';

/** Item fields posted to the server, in the shape CheckoutRequest expects. */
export const ITEM_FIELDS = [
    'inventory_item_id', 'product_name', 'metal_type', 'purity',
    'gross_weight', 'stone_weight', 'net_weight', 'metal_rate',
    'making_charge_type', 'making_charge_rate', 'wastage_pct',
    'stone_charge', 'diamond_charge', 'hallmark_charge', 'other_charge',
    'discount', 'gst_rate',
];

const VERIFY_DELAY_MS = 300;

export const inr = (value) => Number(value || 0).toLocaleString('en-IN', { style: 'currency', currency: 'INR' });

/**
 * POS cart. Totals are calculated locally on every keystroke (price-calculator.js mirrors the
 * server), then confirmed by /pos/calculate. The server figure is shown whenever it is
 * available because it is the one that gets invoiced.
 *
 * Stock pieces are priced by the server (approved rate, product making charge and GST), so their
 * priced fields are read-only here; only the line discount is the cashier's. An old-gold receipt
 * is picked from the approved, unused receipts of the bill's customer and deducts its valuation.
 */
export default function jewelleryPos({ catalog, oldGoldReceipts = [], branchId, customItemRate, calculateUrl }) {
    // Kept outside Alpine's reactive proxy: AbortController breaks when proxied.
    let verifyTimer = null;
    let inFlight = null;
    let nextUid = 1;

    return {
        ITEM_FIELDS,
        catalog,
        oldGoldReceipts,
        branchId: String(branchId ?? ''),
        customerId: '',
        search: '',
        cart: [],
        gstType: 'intra',
        invoiceType: 'sale',
        paymentMethod: 'upi',
        discountAmount: 0,
        oldGoldPurchaseId: '',
        advanceAdjusted: 0,
        schemeAdjusted: 0,
        paidAmount: 0,
        paidTouched: false,
        server: { state: 'idle', totals: null, message: '' },

        init() {
            this.$watch('fingerprint', () => {
                this.scheduleVerify(); // drops the stale server figure first
                this.syncPaid();
            });
            // A piece can only be billed at its own branch.
            this.$watch('branchId', () => {
                this.cart = this.cart.filter((row) => row.inventory_item_id === null || String(row.branch_id) === this.branchId);
            });
            // A receipt belongs to one customer (or to walk-ins only).
            this.$watch('customerId', () => {
                if (this.oldGoldPurchaseId && !this.eligibleReceipts().some((receipt) => String(receipt.id) === this.oldGoldPurchaseId)) {
                    this.oldGoldPurchaseId = '';
                }
            });
        },

        get fingerprint() {
            return JSON.stringify([this.cart, this.serverOptions()]);
        },

        get selectedReceipt() {
            return this.oldGoldReceipts.find((receipt) => String(receipt.id) === this.oldGoldPurchaseId) ?? null;
        },

        get oldGoldDeduction() {
            return this.selectedReceipt?.valuation_amount ?? 0;
        },

        eligibleReceipts() {
            return this.oldGoldReceipts.filter((receipt) => String(receipt.customer_id ?? '') === this.customerId);
        },

        /** Options as the local calculator takes them. */
        options() {
            return {
                gst_type: this.gstType,
                discount_amount: this.discountAmount,
                old_gold_deduction: this.oldGoldDeduction,
                advance_adjusted: this.advanceAdjusted,
                scheme_adjusted: this.schemeAdjusted,
            };
        },

        /** Options as /pos/calculate and checkout take them: the receipt id, not its amount. */
        serverOptions() {
            return {
                branch_id: this.branchId,
                customer_id: this.customerId || null,
                gst_type: this.gstType,
                discount_amount: this.discountAmount,
                old_gold_purchase_id: this.oldGoldPurchaseId || null,
                advance_adjusted: this.advanceAdjusted,
                scheme_adjusted: this.schemeAdjusted,
            };
        },

        get totals() {
            return this.server.totals ?? calculateInvoice(this.cart, this.options());
        },

        /** Cash handed over above the bill comes back as change; the invoice records the bill amount. */
        get change() {
            if (this.invoiceType === 'estimate' || this.paymentMethod !== 'cash') return 0;
            return Math.max(0, Number(this.paidAmount || 0) - this.totals.grand_total);
        },

        get overpaid() {
            return this.invoiceType !== 'estimate' && this.paymentMethod !== 'cash'
                && Number(this.paidAmount || 0) - this.totals.grand_total > 0.005;
        },

        get serverStatus() {
            return {
                idle: { message: '', tone: '' },
                pending: { message: 'Checking total with server…', tone: 'text-slate-400' },
                match: { message: 'Total confirmed by server.', tone: 'text-emerald-300' },
                differs: { message: 'Server total differs from the preview. The server figure above will be invoiced.', tone: 'text-amber-300' },
                invalid: { message: `The server can't bill this yet: ${this.server.message}`, tone: 'text-rose-300' },
                error: { message: "Couldn't reach the server to confirm. The total is recalculated when you save.", tone: 'text-rose-300' },
            }[this.server.state];
        },

        lineTotal(row) {
            return calculateItem(row).line_total;
        },

        /** Rate shown in tax labels, or null when lines carry different GST rates. */
        get uniformGstRate() {
            const rates = new Set(this.cart.map((row) => Number(row.gst_rate)));
            return rates.size === 1 ? [...rates][0] : null;
        },

        taxLabel(tax) {
            const rate = this.uniformGstRate;
            if (rate === null) return tax;
            return `${tax} (${tax === 'IGST' ? rate : rate / 2}%)`;
        },

        inr,

        filteredCatalog() {
            const query = this.search.toLowerCase().trim();
            const available = this.catalog.filter((item) => String(item.branch_id) === this.branchId && !this.inCart(item));
            if (!query) return available.slice(0, 12);
            return available.filter((item) =>
                item.name.toLowerCase().includes(query)
                || item.item_code.toLowerCase().includes(query)
                || (item.barcode ?? '').toLowerCase().includes(query)
                || (item.huid ?? '').toLowerCase().includes(query));
        },

        inCart(item) {
            return this.cart.some((row) => row.inventory_item_id === item.id);
        },

        addFirstMatch() {
            const [first] = this.filteredCatalog();
            if (first) {
                this.addItem(first);
                this.search = '';
            }
        },

        addItem(item) {
            if (this.inCart(item)) return;
            this.cart.push({
                uid: nextUid++,
                branch_id: item.branch_id,
                inventory_item_id: item.id,
                product_name: item.name,
                metal_type: item.metal_type,
                purity: item.purity,
                gross_weight: item.gross_weight,
                stone_weight: item.stone_weight,
                net_weight: item.net_weight,
                metal_rate: item.metal_rate,
                making_charge_type: item.making_charge_type,
                making_charge_rate: item.making_charge_rate,
                wastage_pct: item.wastage_pct,
                stone_charge: item.stone_charge,
                diamond_charge: item.diamond_charge,
                hallmark_charge: item.hallmark_charge,
                other_charge: item.other_charge,
                discount: 0,
                gst_rate: item.gst_rate,
            });
        },

        addCustomItem() {
            this.cart.push({
                uid: nextUid++,
                branch_id: null,
                inventory_item_id: null,
                product_name: 'Custom 22K Gold Jewellery',
                metal_type: 'Gold',
                purity: '22K',
                gross_weight: 10,
                stone_weight: 0,
                net_weight: 10,
                metal_rate: customItemRate || '', // blank, not a fake ₹0, when no 22K rate is approved
                making_charge_type: 'per_gram',
                making_charge_rate: 600,
                wastage_pct: 0,
                stone_charge: 0,
                diamond_charge: 0,
                hallmark_charge: 45,
                other_charge: 0,
                discount: 0,
                gst_rate: 3,
            });
        },

        removeRow(uid) {
            this.cart = this.cart.filter((row) => row.uid !== uid);
            if (this.cart.length === 0) this.paidTouched = false;
        },

        syncNetWeight(row) {
            const net = Number(row.gross_weight || 0) - Number(row.stone_weight || 0);
            row.net_weight = Math.max(0, Math.round(net * 1000) / 1000);
        },

        /** Paid amount follows the bill until the cashier types their own figure. */
        syncPaid() {
            if (!this.paidTouched) this.paidAmount = this.totals.grand_total;
        },

        scheduleVerify() {
            clearTimeout(verifyTimer);
            inFlight?.abort();
            inFlight = null;
            if (this.cart.length === 0) {
                this.server = { state: 'idle', totals: null, message: '' };
                return;
            }
            this.server = { state: 'pending', totals: null, message: '' };
            verifyTimer = setTimeout(() => this.verify(), VERIFY_DELAY_MS);
        },

        async verify() {
            const controller = new AbortController();
            inFlight = controller;
            const local = calculateInvoice(this.cart, this.options());

            try {
                const response = await fetch(calculateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify({ items: this.cart.map(this.payloadItem), ...this.serverOptions() }),
                    signal: controller.signal,
                });
                if (response.status === 422) {
                    const body = await response.json();
                    if (inFlight !== controller) return;
                    const [first] = Object.values(body.errors ?? {}).flat();
                    this.server = { state: 'invalid', totals: null, message: first ?? body.message ?? '' };
                    return;
                }
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const totals = await response.json();
                if (inFlight !== controller) return;

                const matches = Math.abs(totals.grand_total - local.grand_total) < 0.005;
                this.server = { state: matches ? 'match' : 'differs', totals, message: '' };
                this.syncPaid();
            } catch (error) {
                if (error.name === 'AbortError' || inFlight !== controller) return;
                this.server = { state: 'error', totals: null, message: '' };
            }
        },

        payloadItem(row) {
            return Object.fromEntries(ITEM_FIELDS.map((field) => [field, row[field] ?? '']));
        },
    };
}
