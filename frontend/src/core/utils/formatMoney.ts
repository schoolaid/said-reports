/** Moneda de los montos: el símbolo manda; sin él se saca del código. */
export interface ReportCurrency {
  code?: string | null
  symbol?: string | null
}

const symbolFromCode = (code: string): string => {
  try {
    const parts = new Intl.NumberFormat('en-US', { style: 'currency', currency: code, currencyDisplay: 'narrowSymbol' }).formatToParts(0)
    return parts.find((part) => part.type === 'currency')?.value ?? code
  } catch {
    return code
  }
}

export const resolveCurrencySymbol = (currency?: ReportCurrency | null): string =>
  currency?.symbol || (currency?.code ? symbolFromCode(currency.code) : '$')

/** «Q 1,234.50»: símbolo, espacio y el monto con miles y dos decimales. */
export const formatMoney = (amount: number, currency?: ReportCurrency | null): string =>
  `${resolveCurrencySymbol(currency)} ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
