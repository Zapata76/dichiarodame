/**
 * Purpose: Defines browser-side canonical financial string value objects.
 * Responsibilities:
 * - Normalize and compare decimal strings without binary floating-point arithmetic.
 * Boundaries:
 * - Does not round, convert currencies, parse locale numbers, or persist values.
 */
import { DomainError } from './errors/domain-error';

declare const decimalBrand: unique symbol;
declare const currencyBrand: unique symbol;
declare const quantityBrand: unique symbol;
declare const exchangeRateBrand: unique symbol;
declare const percentageBrand: unique symbol;

export type DecimalString = string & { readonly [decimalBrand]: true };
export type CurrencyCode = string & { readonly [currencyBrand]: true };
export type QuantityString = DecimalString & {
  readonly [quantityBrand]: true;
};
export type ExchangeRateString = DecimalString & {
  readonly [exchangeRateBrand]: true;
};
export type PercentageString = DecimalString & {
  readonly [percentageBrand]: true;
};

export interface Money {
  readonly amount: DecimalString;
  readonly currency: CurrencyCode;
}

export function decimal(value: string): DecimalString {
  if (!/^[+-]?\d+(?:\.\d+)?$/.test(value)) {
    throw invalid('decimal', 'plain decimal string');
  }
  const negative = value.startsWith('-');
  const unsigned = value.replace(/^[+-]/, '');
  const [rawInteger, rawFraction = ''] = unsigned.split('.');
  const integer = rawInteger.replace(/^0+(?=\d)/, '');
  const fraction = rawFraction.replace(/0+$/, '');
  const normalized = `${integer}${fraction === '' ? '' : `.${fraction}`}`;
  return `${negative && normalized !== '0' ? '-' : ''}${normalized}` as DecimalString;
}

export function currency(value: string): CurrencyCode {
  if (!/^[A-Z]{3}$/.test(value)) {
    throw invalid('currency', 'three uppercase letters');
  }
  return value as CurrencyCode;
}

export function quantity(value: string): QuantityString {
  return decimal(value) as QuantityString;
}

export function exchangeRate(value: string): ExchangeRateString {
  const normalized = decimal(value);
  if (compareDecimal(normalized, decimal('0')) <= 0) {
    throw invalid('exchangeRate', 'strictly positive');
  }
  return normalized as ExchangeRateString;
}

export function percentage(value: string): PercentageString {
  const normalized = decimal(value);
  if (
    compareDecimal(normalized, decimal('0')) < 0 ||
    compareDecimal(normalized, decimal('100')) > 0
  ) {
    throw invalid('percentage', 'between zero and one hundred');
  }
  return normalized as PercentageString;
}

export function money(amount: string, code: string): Money {
  return { amount: decimal(amount), currency: currency(code) };
}

export function compareDecimal(
  left: DecimalString,
  right: DecimalString,
): -1 | 0 | 1 {
  const leftSign = sign(left);
  const rightSign = sign(right);
  if (leftSign !== rightSign) {
    return leftSign < rightSign ? -1 : 1;
  }
  if (leftSign === 0) {
    return 0;
  }
  const absolute = compareAbsolute(left.replace(/^-/, ''), right.replace(/^-/, ''));
  return leftSign < 0 ? invert(absolute) : absolute;
}

function compareAbsolute(left: string, right: string): -1 | 0 | 1 {
  const [leftInteger, leftFraction = ''] = left.split('.');
  const [rightInteger, rightFraction = ''] = right.split('.');
  if (leftInteger.length !== rightInteger.length) {
    return leftInteger.length < rightInteger.length ? -1 : 1;
  }
  if (leftInteger !== rightInteger) {
    return leftInteger < rightInteger ? -1 : 1;
  }
  const scale = Math.max(leftFraction.length, rightFraction.length);
  const paddedLeft = leftFraction.padEnd(scale, '0');
  const paddedRight = rightFraction.padEnd(scale, '0');
  return paddedLeft === paddedRight ? 0 : paddedLeft < paddedRight ? -1 : 1;
}

function sign(value: DecimalString): -1 | 0 | 1 {
  if (value === '0') {
    return 0;
  }
  return value.startsWith('-') ? -1 : 1;
}

function invert(value: -1 | 0 | 1): -1 | 0 | 1 {
  return value === 0 ? 0 : value === 1 ? -1 : 1;
}

function invalid(field: string, invariant: string): DomainError {
  return new DomainError(
    'INVALID_DOMAIN_VALUE',
    'A canonical domain invariant was violated.',
    { field, invariant },
  );
}
