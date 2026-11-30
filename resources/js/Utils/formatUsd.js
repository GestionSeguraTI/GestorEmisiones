// Formato "USD 4.000" / "USD 366,57" (separador de miles con punto, decimales con coma).
const integer = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
const decimal = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export const formatUsd = (value) => `USD ${integer.format(value)}`;
export const formatUsdDecimal = (value) => `USD ${decimal.format(value)}`;
