import { Pipe, type PipeTransform } from '@angular/core';

const formatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

/**
 * An amount the API sends as an exact decimal string ("1234.50") as money ("$1,234.50"). Display
 * only: the API does the arithmetic, so a float never decides a cent.
 */
export function formatMoney(amount: string | null | undefined): string {
  if (amount === null || amount === undefined || amount === '') {
    return '';
  }
  const value = Number(amount);
  return Number.isFinite(value) ? formatter.format(value) : amount;
}

/** `{{ product.unit_price | money }}`: see formatMoney. */
@Pipe({ name: 'money' })
export class MoneyPipe implements PipeTransform {
  transform(amount: string | null | undefined): string {
    return formatMoney(amount);
  }
}
