// Browser copy of app/Modules/Billing/Support/JewelleryPriceCalculator.php (calculateItem / calculateInvoice / calculateOldGold).
// Keep the two in step: the fixtures in tests/fixtures/ are asserted against both.

/** PHP (float) cast: '' / null / NaN / garbage become 0, '12abc' becomes 12. */
const num = (value) => {
    const n = typeof value === 'number' ? value : parseFloat(value);
    return Number.isFinite(n) ? n : 0;
};

/** PHP `(float) ($value ?? $default)`. */
const numOr = (value, fallback) => (value === undefined || value === null ? fallback : num(value));

const positive = (value) => Math.max(0, num(value));

/**
 * PHP round(): half away from zero, on the decimal value rather than its binary
 * approximation, so round(1.005, 2) is 1.01 (Math.round(1.005 * 100) / 100 gives 1).
 */
export function round(value, decimals = 0) {
    const sign = value < 0 ? -1 : 1;
    const [mantissa, exponent = 0] = String(Math.abs(value)).split('e');
    const shifted = Math.round(Number(`${mantissa}e${Number(exponent) + decimals}`));
    const [shiftedMantissa, shiftedExponent = 0] = String(shifted).split('e');
    return sign * Number(`${shiftedMantissa}e${Number(shiftedExponent) - decimals}`) || 0;
}

export function calculateItem(input) {
    const grossWeight = positive(input.gross_weight);
    const stoneWeight = positive(input.stone_weight);
    const netWeight = num(input.net_weight) > 0 ? num(input.net_weight) : Math.max(0, grossWeight - stoneWeight);

    const metalRate = positive(input.metal_rate);
    const metalValue = round(netWeight * metalRate, 2);

    const wastagePct = positive(input.wastage_pct);
    const wastageWeight = num(input.wastage_weight) > 0 ? num(input.wastage_weight) : round(netWeight * (wastagePct / 100), 3);
    const wastageValue = round(wastageWeight * metalRate, 2);

    const makingType = input.making_charge_type ?? 'per_gram';
    const makingRate = positive(input.making_charge_rate);
    const makingAmount = makingType === 'percentage'
        ? round(metalValue * (makingRate / 100), 2)
        : makingType === 'fixed'
            ? round(makingRate, 2)
            : round(netWeight * makingRate, 2);

    const stoneCharge = positive(input.stone_charge);
    const diamondCharge = positive(input.diamond_charge);
    const hallmarkCharge = positive(input.hallmark_charge);
    const otherCharge = positive(input.other_charge);
    const discount = positive(input.discount);

    const subtotalBeforeDiscount = metalValue + wastageValue + makingAmount + stoneCharge + diamondCharge + hallmarkCharge + otherCharge;
    const taxableValue = Math.max(0, round(subtotalBeforeDiscount - discount, 2));

    const gstRate = Math.max(0, numOr(input.gst_rate, 3));
    const gstAmount = round(taxableValue * (gstRate / 100), 2);
    const lineTotal = round(taxableValue + gstAmount, 2);

    return {
        gross_weight: round(grossWeight, 3),
        stone_weight: round(stoneWeight, 3),
        net_weight: round(netWeight, 3),
        metal_rate: round(metalRate, 2),
        metal_value: metalValue,
        wastage_pct: wastagePct,
        wastage_weight: wastageWeight,
        wastage_value: wastageValue,
        making_charge_type: makingType,
        making_charge_rate: makingRate,
        making_charge_amount: makingAmount,
        stone_charge: round(stoneCharge, 2),
        diamond_charge: round(diamondCharge, 2),
        hallmark_charge: round(hallmarkCharge, 2),
        other_charge: round(otherCharge, 2),
        discount: round(discount, 2),
        taxable_value: taxableValue,
        gst_rate: gstRate,
        gst_amount: gstAmount,
        line_total: lineTotal,
    };
}

export function calculateInvoice(items, options = {}) {
    const calculatedItems = items.map(calculateItem);

    let subtotal = 0;
    let makingTotal = 0;
    let stoneTotal = 0;
    let totalGst = 0;
    for (const item of calculatedItems) {
        subtotal += item.taxable_value;
        makingTotal += item.making_charge_amount;
        stoneTotal += item.stone_charge + item.diamond_charge;
        totalGst += item.gst_amount;
    }

    const invoiceDiscount = positive(options.discount_amount);
    const netTaxable = Math.max(0, subtotal - invoiceDiscount);

    if (subtotal > 0 && invoiceDiscount > 0) {
        totalGst = round(totalGst * (netTaxable / subtotal), 2);
    }

    const gstType = options.gst_type ?? 'intra';
    const cgst = gstType === 'intra' ? round(totalGst / 2, 2) : 0;
    const sgst = gstType === 'intra' ? round(totalGst - cgst, 2) : 0;
    const igst = gstType === 'inter' ? round(totalGst, 2) : 0;

    const grossTotal = netTaxable + cgst + sgst + igst;
    let roundedTotal;
    switch (options.rounding_mode) {
        case 'nearest_5': roundedTotal = round(grossTotal / 5) * 5; break;
        case 'nearest_10': roundedTotal = round(grossTotal / 10) * 10; break;
        case 'none': roundedTotal = round(grossTotal, 2); break;
        default: roundedTotal = round(grossTotal);
    }
    const roundOff = round(roundedTotal - grossTotal, 2);

    const oldGoldDeduction = positive(options.old_gold_deduction);
    const advanceAdjusted = positive(options.advance_adjusted);
    const schemeAdjusted = positive(options.scheme_adjusted);

    return {
        items: calculatedItems,
        subtotal: round(subtotal, 2),
        making_total: round(makingTotal, 2),
        stone_total: round(stoneTotal, 2),
        discount_amount: round(invoiceDiscount, 2),
        cgst_amount: cgst,
        sgst_amount: sgst,
        igst_amount: igst,
        round_off: roundOff,
        old_gold_deduction: round(oldGoldDeduction, 2),
        advance_adjusted: round(advanceAdjusted, 2),
        scheme_adjusted: round(schemeAdjusted, 2),
        grand_total: Math.max(0, round(roundedTotal - oldGoldDeduction - advanceAdjusted - schemeAdjusted, 2)),
    };
}

export function calculateOldGold(input) {
    const grossWeight = positive(input.gross_weight);
    const stoneWeight = positive(input.stone_weight);
    const netWeight = Math.max(0, grossWeight - stoneWeight);

    const purityPct = Math.min(100, Math.max(0, numOr(input.purity_pct, 91.6)));
    const deductionPct = Math.min(50, Math.max(0, numOr(input.deduction_pct, 2)));
    const meltingLossPct = Math.min(25, Math.max(0, numOr(input.melting_loss_pct, 1)));

    const fineGoldWeight = round(netWeight * (purityPct / 100), 3);
    const effectiveWeight = round(fineGoldWeight * (1 - (deductionPct + meltingLossPct) / 100), 3);
    const appliedRate = positive(input.applied_rate);

    return {
        gross_weight: round(grossWeight, 3),
        stone_weight: round(stoneWeight, 3),
        net_weight: round(netWeight, 3),
        purity_pct: purityPct,
        fine_gold_weight: fineGoldWeight,
        deduction_pct: deductionPct,
        melting_loss_pct: meltingLossPct,
        effective_weight: effectiveWeight,
        applied_rate: round(appliedRate, 2),
        valuation_amount: round(effectiveWeight * appliedRate, 2),
    };
}
