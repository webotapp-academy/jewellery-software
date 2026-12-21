@extends('core::layouts.app')

@section('header', 'Jewellery POS & Price Calculation')

@section('content')
<div x-data="jewelleryPos(@js([
        'catalog' => $availableItems,
        'oldGoldReceipts' => $oldGoldAvailable,
        'branchId' => $branchId,
        'customItemRate' => $customItemRate,
        'calculateUrl' => route('pos.calculate'),
    ]))" class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <!-- Left 2 Columns: Barcode / Item Picker & Cart -->
    <div class="xl:col-span-2 space-y-5 min-w-0">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex-1 min-w-[min(100%,240px)]">
                    <label for="pos-search" class="block text-xs font-semibold text-slate-600 mb-1">Scan barcode or search (item code, HUID, name)</label>
                    <input id="pos-search" type="search" x-model="search" @keydown.enter.prevent="addFirstMatch()" autocomplete="off" placeholder="e.g. 890100000001 or Ring" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="w-full sm:w-48">
                    <label for="pos-branch" class="block text-xs font-semibold text-slate-600 mb-1">Branch</label>
                    <select id="pos-branch" x-model="branchId" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Quick Pick Grid -->
            <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 max-h-52 overflow-y-auto">
                <template x-for="item in filteredCatalog()" :key="item.id">
                    <button type="button" @click="addItem(item)" class="text-left p-2.5 rounded-lg border border-slate-200 hover:border-amber-400 hover:bg-amber-50/50 transition">
                        <span class="flex justify-between items-start gap-1">
                            <span class="text-xs font-semibold text-slate-800 truncate" x-text="item.name"></span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold" x-text="item.purity"></span>
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-1">
                            <span x-text="item.item_code"></span> · Net <span x-text="item.net_weight.toFixed(3)"></span>g · <span x-text="item.metal_rate > 0 ? inr(item.metal_rate) + '/g' : 'Rate not set'"></span>
                        </span>
                    </button>
                </template>
                <p x-show="filteredCatalog().length === 0" class="col-span-full py-4 text-center text-xs text-slate-500">
                    <span x-show="search">No available piece matches “<span x-text="search"></span>”.</span>
                    <span x-show="!search">No more available pieces at this branch.</span>
                </p>
            </div>
        </div>

        <!-- Cart -->
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold text-slate-800">Billing items (<span x-text="cart.length"></span>)</h2>
                <button type="button" @click="addCustomItem()" class="text-xs text-amber-700 font-semibold hover:underline">+ Add manual item</button>
            </div>

            <div class="space-y-3" x-show="cart.length > 0">
                <template x-for="row in cart" :key="row.uid">
                    <fieldset class="border border-slate-200 rounded-lg p-3 bg-slate-50/50">
                        <legend class="sr-only" x-text="row.product_name"></legend>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <div>
                                <div class="font-semibold text-sm text-slate-900" x-text="row.product_name"></div>
                                <p x-show="row.inventory_item_id !== null" class="text-[11px] text-slate-500">Stock piece: rate, making and GST are set by the server. Only the discount can change.</p>
                            </div>
                            <button type="button" @click="removeRow(row.uid)" class="text-xs text-rose-600 hover:underline" :aria-label="'Remove ' + row.product_name">Remove</button>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-2 text-xs">
                            <div>
                                <label :for="'gross-' + row.uid" class="text-slate-600">Gross (g)</label>
                                <input :id="'gross-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.001" inputmode="decimal" x-model.number="row.gross_weight" @input="syncNetWeight(row)" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'stone-' + row.uid" class="text-slate-600">Stone (g)</label>
                                <input :id="'stone-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.001" inputmode="decimal" x-model.number="row.stone_weight" @input="syncNetWeight(row)" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'net-' + row.uid" class="text-slate-600">Net wt (g)</label>
                                <input :id="'net-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.001" inputmode="decimal" x-model.number="row.net_weight" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600 font-semibold">
                            </div>
                            <div>
                                <label :for="'rate-' + row.uid" class="text-slate-600">Rate (₹/g)</label>
                                <input :id="'rate-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.01" inputmode="decimal" x-model.number="row.metal_rate" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'making-type-' + row.uid" class="text-slate-600">Making type</label>
                                <select :id="'making-type-' + row.uid" x-model="row.making_charge_type" :disabled="row.inventory_item_id !== null" class="w-full border border-slate-300 rounded px-2 py-1 bg-white disabled:bg-slate-100 disabled:text-slate-600">
                                    <option value="per_gram">₹ per gram</option>
                                    <option value="percentage">% of metal</option>
                                    <option value="fixed">Fixed ₹</option>
                                </select>
                            </div>
                            <div>
                                <label :for="'making-' + row.uid" class="text-slate-600">Making value</label>
                                <input :id="'making-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.01" inputmode="decimal" x-model.number="row.making_charge_rate" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'wastage-' + row.uid" class="text-slate-600">Wastage %</label>
                                <input :id="'wastage-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.1" inputmode="decimal" x-model.number="row.wastage_pct" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'stone-charge-' + row.uid" class="text-slate-600">Stone ₹</label>
                                <input :id="'stone-charge-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.01" inputmode="decimal" x-model.number="row.stone_charge" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'diamond-' + row.uid" class="text-slate-600">Diamond ₹</label>
                                <input :id="'diamond-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.01" inputmode="decimal" x-model.number="row.diamond_charge" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'hallmark-' + row.uid" class="text-slate-600">Hallmark ₹</label>
                                <input :id="'hallmark-' + row.uid" :readonly="row.inventory_item_id !== null" type="number" min="0" step="0.01" inputmode="decimal" x-model.number="row.hallmark_charge" class="w-full border border-slate-300 rounded px-2 py-1 bg-white read-only:bg-slate-100 read-only:text-slate-600">
                            </div>
                            <div>
                                <label :for="'discount-' + row.uid" class="text-slate-600">Discount ₹</label>
                                <input :id="'discount-' + row.uid" type="number" min="0" step="0.01" inputmode="decimal" x-model.number="row.discount" class="w-full border border-slate-300 rounded px-2 py-1 bg-white">
                            </div>
                            <div class="flex flex-col justify-end">
                                <div class="text-[11px] text-slate-600">Line total (incl. GST)</div>
                                <div class="font-bold text-amber-700 text-sm tabular-nums" x-text="inr(lineTotal(row))"></div>
                            </div>
                        </div>
                    </fieldset>
                </template>
            </div>
            <div x-show="cart.length === 0" class="py-10 text-center text-sm text-slate-500">
                Scan a barcode or pick a piece above to start billing.
            </div>
        </div>
    </div>

    <!-- Right Column: Customer, Adjustments, Payment & Checkout -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4 h-fit">
        <h2 class="text-base font-semibold text-slate-800 border-b border-slate-100 pb-2">Checkout & settlement</h2>

        <form action="{{ route('pos.store') }}" method="POST">
            @csrf
            <input type="hidden" name="branch_id" :value="branchId">
            <template x-for="(row, index) in cart" :key="row.uid">
                <div>
                    <template x-for="field in ITEM_FIELDS" :key="field">
                        <input type="hidden" :name="`items[${index}][${field}]`" :value="row[field] ?? ''">
                    </template>
                </div>
            </template>

            <div class="space-y-3 text-sm">
                <div>
                    <label for="pos-customer" class="block text-xs font-medium text-slate-600 mb-1">Customer</label>
                    <select id="pos-customer" name="customer_id" x-model="customerId" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">Walk-in customer</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }}) — {{ strtoupper($c->group_tier) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <label for="pos-salesperson" class="block text-xs font-medium text-slate-600 mb-1">Salesperson</label>
                        <select id="pos-salesperson" name="salesperson_id" class="w-full border border-slate-300 rounded-lg px-2.5 py-2 text-xs">
                            @foreach($salespersons as $sp)
                                <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="pos-invoice-type" class="block text-xs font-medium text-slate-600 mb-1">Bill type</label>
                        <select id="pos-invoice-type" name="invoice_type" x-model="invoiceType" class="w-full border border-slate-300 rounded-lg px-2.5 py-2 text-xs">
                            <option value="sale">Tax invoice (sale)</option>
                            <option value="credit">Credit sale</option>
                            <option value="estimate">Estimate / quotation</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <label for="pos-gst-type" class="block text-xs font-medium text-slate-600 mb-1">GST mode</label>
                        <select id="pos-gst-type" name="gst_type" x-model="gstType" class="w-full border border-slate-300 rounded-lg px-2.5 py-2 text-xs">
                            <option value="intra">Intra-state (CGST + SGST)</option>
                            <option value="inter">Inter-state (IGST)</option>
                        </select>
                    </div>
                    <div>
                        <label for="pos-discount" class="block text-xs font-medium text-slate-600 mb-1">Invoice discount (₹)</label>
                        <input id="pos-discount" type="number" min="0" step="0.01" inputmode="decimal" name="discount_amount" x-model.number="discountAmount" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm">
                    </div>
                </div>

                <div>
                    <label for="pos-old-gold" class="block text-xs font-medium text-slate-600 mb-1">Old gold receipt</label>
                    <select id="pos-old-gold" name="old_gold_purchase_id" x-model="oldGoldPurchaseId" aria-describedby="pos-old-gold-hint" class="w-full border border-slate-300 rounded-lg px-2.5 py-2 text-xs">
                        <option value="">None</option>
                        <template x-for="receipt in eligibleReceipts()" :key="receipt.id">
                            <option :value="String(receipt.id)" x-text="receipt.receipt_no + ' — ' + receipt.customer_name + ' — ' + inr(receipt.valuation_amount)"></option>
                        </template>
                    </select>
                    <p id="pos-old-gold-hint" class="text-[11px] text-slate-500 mt-1">
                        <span x-show="eligibleReceipts().length === 0">No approved exchange receipts for this customer.</span>
                        <span x-show="selectedReceipt" x-text="'Deducts ' + inr(oldGoldDeduction) + '. The receipt is used up once the invoice is saved.'"></span>
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="pos-advance" class="block text-[11px] font-medium text-slate-600 mb-1">Advance ₹</label>
                        <input id="pos-advance" type="number" min="0" step="0.01" inputmode="decimal" name="advance_adjusted" x-model.number="advanceAdjusted" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                    </div>
                    <div>
                        <label for="pos-scheme" class="block text-[11px] font-medium text-slate-600 mb-1">Scheme ₹</label>
                        <input id="pos-scheme" type="number" min="0" step="0.01" inputmode="decimal" name="scheme_adjusted" x-model.number="schemeAdjusted" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                    </div>
                </div>

                <!-- Summary -->
                <div class="bg-slate-900 text-slate-100 rounded-xl p-4 space-y-1.5 text-xs tabular-nums">
                    <div class="flex justify-between"><span>Taxable subtotal</span><span x-text="inr(totals.subtotal)"></span></div>
                    <div class="flex justify-between text-slate-300"><span>incl. making charges</span><span x-text="inr(totals.making_total)"></span></div>
                    <div class="flex justify-between text-slate-300" x-show="totals.discount_amount > 0"><span>Invoice discount</span><span x-text="'− ' + inr(totals.discount_amount)"></span></div>
                    <div class="flex justify-between text-slate-300" x-show="gstType === 'intra'"><span x-text="taxLabel('CGST') + ' + ' + taxLabel('SGST')"></span><span x-text="inr(totals.cgst_amount + totals.sgst_amount)"></span></div>
                    <div class="flex justify-between text-slate-300" x-show="gstType === 'inter'"><span x-text="taxLabel('IGST')"></span><span x-text="inr(totals.igst_amount)"></span></div>
                    <div class="flex justify-between text-slate-300" x-show="totals.round_off !== 0"><span>Round off</span><span x-text="inr(totals.round_off)"></span></div>
                    <div class="flex justify-between text-amber-300" x-show="totals.old_gold_deduction > 0"><span>Old gold adjusted</span><span x-text="'− ' + inr(totals.old_gold_deduction)"></span></div>
                    <div class="flex justify-between text-amber-300" x-show="totals.advance_adjusted > 0"><span>Advance adjusted</span><span x-text="'− ' + inr(totals.advance_adjusted)"></span></div>
                    <div class="flex justify-between text-amber-300" x-show="totals.scheme_adjusted > 0"><span>Scheme adjusted</span><span x-text="'− ' + inr(totals.scheme_adjusted)"></span></div>
                    <div class="flex justify-between text-base font-bold text-amber-400 border-t border-slate-700 pt-2 mt-2">
                        <span>Net payable</span>
                        <span x-text="inr(totals.grand_total)"></span>
                    </div>
                    <p class="text-[11px] pt-1" :class="serverStatus.tone" role="status" x-text="serverStatus.message"></p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <label for="pos-payment-method" class="block text-xs font-medium text-slate-600 mb-1">Payment mode</label>
                        <select id="pos-payment-method" name="payment_method" x-model="paymentMethod" class="w-full border border-slate-300 rounded-lg px-2.5 py-2 text-xs">
                            <option value="upi">UPI</option>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="bank_transfer">Bank transfer</option>
                        </select>
                    </div>
                    <div>
                        <label for="pos-paid" class="block text-xs font-medium text-slate-600 mb-1">Paid amount (₹)</label>
                        <input id="pos-paid" type="number" min="0" step="0.01" inputmode="decimal" name="paid_amount" x-model.number="paidAmount" @input="paidTouched = true" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm font-semibold">
                    </div>
                </div>

                <p class="text-xs text-slate-600" x-show="invoiceType === 'estimate'">An estimate records no payment and keeps the pieces in stock.</p>
                <p class="text-xs font-semibold text-emerald-700" role="status" x-show="change > 0" x-text="'Change to return: ' + inr(change)"></p>
                <p class="text-xs font-semibold text-rose-700" role="alert" x-show="overpaid" x-text="'Paid amount is more than the bill (' + inr(totals.grand_total) + '). Only cash can be overpaid.'"></p>

                <div>
                    <label for="pos-payment-ref" class="block text-xs font-medium text-slate-600 mb-1">Payment reference <span class="font-normal text-slate-500">(optional)</span></label>
                    <input id="pos-payment-ref" type="text" name="payment_reference" placeholder="UPI / card / UTR reference" class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-xs">
                </div>

                <button type="submit" :disabled="cart.length === 0" class="btn w-full bg-amber-600 hover:bg-amber-700 disabled:opacity-40 disabled:cursor-not-allowed text-white font-semibold py-2.5 rounded-lg text-sm">
                    Generate invoice
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
