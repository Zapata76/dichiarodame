/**
 * Purpose: Exercises browser decimal normalization, ordering, and bounded values.
 * Boundaries:
 * - Uses deterministic synthetic strings without binary floating-point financial arithmetic.
 */
import {
  compareDecimal,
  decimal,
  exchangeRate,
  money,
  percentage,
  quantity,
} from './value-objects';

describe('canonical value objects', () => {
  it.each([
    ['0', '0'],
    ['-000.000', '0'],
    ['+0012.3400', '12.34'],
    ['-000.0100', '-0.01'],
    ['999999999999999999.00000100', '999999999999999999.000001'],
  ])('normalizes %s idempotently', (input, expected) => {
    const normalized = decimal(input);
    expect(normalized).toBe(expected);
    expect(decimal(normalized)).toBe(expected);
  });

  it('obeys comparison antisymmetry over a deterministic value matrix', () => {
    const values = ['-100', '-1.25', '-0.01', '0', '0.01', '1.2', '1.21', '100'].map(
      decimal,
    );
    for (const left of values) {
      for (const right of values) {
        expect(compareDecimal(left, right) + compareDecimal(right, left)).toBe(0);
        expect(compareDecimal(left, left)).toBe(0);
      }
    }
  });

  it('serializes money and quantity as canonical strings', () => {
    expect(money('-0010.5000', 'USD')).toEqual({
      amount: '-10.5',
      currency: 'USD',
    });
    expect(quantity('+0004.2500')).toBe('4.25');
  });

  it('enforces exchange-rate and percentage boundaries', () => {
    expect(exchangeRate('0.00010')).toBe('0.0001');
    expect(percentage('100.000')).toBe('100');
    expect(() => exchangeRate('0')).toThrow();
    expect(() => percentage('100.01')).toThrow();
    expect(() => money('1', 'usd')).toThrow();
    expect(() => decimal('1e3')).toThrow();
  });
});
