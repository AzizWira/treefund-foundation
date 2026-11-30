import test from 'node:test';
import assert from 'node:assert/strict';
import { formatRupiahInput } from '../../resources/js/rupiah-input.js';

function input(value, caret = value.length) {
    const field = {value, selectionStart: caret, dataset: {moneyMin: '1000', moneyMax: '100000000'},
        setSelectionRange(start) { this.selectionStart = start; },
        setCustomValidity(message) { this.validationMessage = message; }};
    globalThis.document = { activeElement: field };
    return field;
}

test('typing or pasting rupiah formats thousands, preserves caret, and leaves an empty input empty', () => {
    for (const [raw, expected] of [['1000', '1.000'], ['10000', '10.000'], ['100000', '100.000'], ['Rp 1.234.567', '1.234.567'], ['', '']]) {
        const field = input(raw);
        formatRupiahInput(field);
        assert.equal(field.value, expected);
        assert.equal(field.selectionStart, expected.length);
    }
    const edited = input('12345', 2);
    formatRupiahInput(edited);
    assert.equal(edited.value, '12.345');
    assert.equal(edited.selectionStart, 2);
});

test('currency inputs retain minimum and maximum validation after switching from number to text', () => {
    const field = input('999');
    formatRupiahInput(field);
    assert.ok(field.validationMessage);
    field.value = '100000001';
    formatRupiahInput(field);
    assert.ok(field.validationMessage);
    field.value = '10000';
    formatRupiahInput(field);
    assert.equal(field.validationMessage, '');
});
