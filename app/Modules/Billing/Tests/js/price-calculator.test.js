import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { calculateInvoice, calculateItem, calculateOldGold, round } from '../../resources/js/price-calculator.js';

// Same fixtures as tests/Unit/PosCalcParityTest.php, so browser and server agree.
const cases = JSON.parse(readFileSync(new URL('../fixtures/pos-calc-cases.json', import.meta.url)));
const oldGoldCases = JSON.parse(readFileSync(new URL('../fixtures/old-gold-cases.json', import.meta.url)));

for (const { name, items, options, expected } of cases) {
    test(name, () => {
        const actual = calculateInvoice(items, options);
        const { items: expectedItems = [], ...totals } = expected;

        expectedItems.forEach((expectedItem, index) => {
            for (const [key, value] of Object.entries(expectedItem)) {
                assert.equal(actual.items[index][key], value, `items[${index}].${key}`);
            }
        });
        for (const [key, value] of Object.entries(totals)) {
            assert.equal(actual[key], value, key);
        }
    });
}

test('NaN and garbage inputs count as zero', () => {
    const item = calculateItem({ gross_weight: NaN, metal_rate: 'abc', making_charge_rate: undefined, gst_rate: 3 });
    assert.equal(item.line_total, 0);
});

test('missing or null gst_rate defaults to 3%, like the server', () => {
    assert.equal(calculateItem({ gross_weight: 1, metal_rate: 100 }).gst_amount, 3);
    assert.equal(calculateItem({ gross_weight: 1, metal_rate: 100, gst_rate: null }).gst_amount, 3);
});

test('negative inputs are clamped to zero', () => {
    const item = calculateItem({ gross_weight: -5, metal_rate: 1000, stone_charge: -200, gst_rate: 3 });
    assert.equal(item.line_total, 0);
});

test('round rounds half away from zero on decimal values', () => {
    assert.equal(round(1.005, 2), 1.01);
    assert.equal(round(1192.275, 2), 1192.28);
    assert.equal(round(-2.5, 0), -3);
    assert.equal(round(0.1 + 0.2, 2), 0.3);
    assert.equal(round(1e-7, 2), 0);
});

for (const { name, input, expected } of oldGoldCases) {
    test(`old gold: ${name}`, () => {
        const actual = calculateOldGold(input);
        for (const [key, value] of Object.entries(expected)) {
            assert.equal(actual[key], value, key);
        }
    });
}
